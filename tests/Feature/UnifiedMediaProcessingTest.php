<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\ImageProcessingService;
use App\Services\TemporaryAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class UnifiedMediaProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_prepared_source_is_private_lossless_and_staging_is_final_webp(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $base = "/api/v1/pages/{$page->slug}";
        $source = $this->actingAs($owner)->postJson($base.'/temporary-assets/image-source', [
            'file' => UploadedFile::fake()->image('large.jpg', 2048, 1465),
        ])->assertOk()->assertJsonPath('data.mime_type', 'image/png')->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $source)->firstOrFail();
        $this->assertSame([2048, 1465], \array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
        $staged = $this->postJson($base.'/temporary-assets/background', ['source_key' => $source])
            ->assertOk()->assertJsonPath('data.mime_type', 'image/webp')->json('data.key');
        $final = TemporaryAsset::query()->where('key', $staged)->firstOrFail();
        $hash = hash_file('sha256', Storage::disk('local')->path($final->path));
        $path = app(TemporaryAssetService::class)->promoteMedia($page, $owner, $staged, 'background', $page->id);
        $this->assertSame($hash, hash_file('sha256', Storage::disk('local')->path($path)));
        $this->assertNull($page->refresh()->background_path);
        $this->assertNull(app(TemporaryAssetService::class)->promoteMedia($page, $owner, $source, 'background', $page->id));
    }

    public function test_large_images_are_reduced_and_small_images_are_unchanged(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        foreach ([[8000, 6000, 2560, 1920], [300, 201, 300, 201]] as [$width, $height, $expectedWidth, $expectedHeight]) {
            $source = Storage::disk('local')->path('fixture.jpg');
            (new Process(['vips', 'black', $source, (string) $width, (string) $height, '--bands', '3']))->mustRun();
            $key = $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => new UploadedFile($source, 'image.jpg', null, null, true),
            ])->assertOk()->json('data.key');
            $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
            $this->assertSame([$expectedWidth, $expectedHeight], \array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
            $this->assertSame(Storage::disk('local')->size($asset->path), $asset->reserved_bytes);
        }
    }

    public function test_exact_byte_limit_applies_to_images_gifs_and_videos(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $png = UploadedFile::fake()->image('image.png', 200, 200);
        $gif = imagecreatetruecolor(20, 20);
        ob_start();
        imagegif($gif);
        $gifBytes = ob_get_clean();
        imagedestroy($gif);
        foreach ([['image.png', file_get_contents($png->getPathname())], ['image.gif', $gifBytes], ['video.mp4', file_get_contents(base_path('tests/Fixtures/background.mp4'))]] as [$name, $bytes]) {
            DB::table('global_settings')->updateOrInsert(['key' => 'max_media_size'], ['value' => (string) \strlen($bytes)]);
            $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => UploadedFile::fake()->createWithContent($name, $bytes)->mimeType($name === 'video.mp4' ? 'video/mp4' : ($name === 'image.gif' ? 'image/gif' : 'image/png')),
            ])->assertOk();
            $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => UploadedFile::fake()->createWithContent($name, $bytes.'x')->mimeType($name === 'video.mp4' ? 'video/mp4' : ($name === 'image.gif' ? 'image/gif' : 'image/png')),
            ])->assertUnprocessable();
        }
    }

    /** @return array<string, array{string, string}> */
    public static function imagesBeyondThePixelLimit(): array
    {
        return [
            'png' => ['bomb.png', self::pngHeader(12_001, 10_000)],
            'gif' => ['bomb.gif', 'GIF89a'.pack('v2', 65_535, 65_535)."\0\0\0"],
        ];
    }

    #[DataProvider('imagesBeyondThePixelLimit')]
    public function test_an_image_with_too_many_pixels_is_refused_before_it_is_decoded(string $name, string $content): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $error = ['code' => 'image_too_large', 'params' => ['max_megapixels' => 120]];
        $this->actingAs($owner)->postJson($base.'/temporary-assets/background', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ])->assertUnprocessable()->assertJsonPath('errors.file', $error);
        $this->postJson($base.'/images/background', [
            'revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->createWithContent($name, $content),
        ])->assertUnprocessable()->assertJsonPath('errors.file', $error);
        $this->assertNothingStored();
    }

    public function test_an_image_at_the_pixel_limit_reaches_the_decoder(): void
    {
        [$owner, , $base] = $this->ownedPage();
        // Only a header, so the decoder refuses it with its own code.
        $this->actingAs($owner)->postJson($base.'/temporary-assets/background', [
            'file' => UploadedFile::fake()->createWithContent('limit.png', self::pngHeader(12_000, 10_000)),
        ])->assertUnprocessable()->assertJsonPath('errors.file.code', 'invalid_media_upload');
    }

    private static function pngHeader(int $width, int $height): string
    {
        $chunk = 'IHDR'.pack('N2C5', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$chunk.pack('N', crc32($chunk));
    }

    public function test_invalid_decoder_input_and_failed_process_release_files_and_reservations(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $file = UploadedFile::fake()->image('image.png', 300, 300);
        $broken = substr(file_get_contents($file->getPathname()), 0, 50);
        $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/image-source", [
            'file' => UploadedFile::fake()->createWithContent('broken.png', $broken),
        ])->assertUnprocessable()->assertJson(['message' => 'validation_failed', 'errors' => [
            'file' => ['code' => 'invalid_media_upload', 'params' => []],
        ]]);
        $this->assertSame(0, TemporaryAsset::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $output = Storage::disk('local')->path('failed.webp');
        try {
            app(ImageProcessingService::class)->resize('/missing/image.jpg', $output, 2560);
            $this->fail('Missing source should fail processing.');
        } catch (ValidationException) {
            $this->assertFileDoesNotExist($output);
        }
    }

    public function test_orientation_profiles_and_transparency_are_normalized(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $jpeg = UploadedFile::fake()->image('rotated.jpg', 300, 200);
        $bytes = file_get_contents($jpeg->getPathname());
        $exif = "Exif\0\0II".pack('vV', 42, 8).pack('v', 1).pack('vvVV', 0x112, 3, 1, 6).pack('V', 0);
        $bytes = substr($bytes, 0, 2)."\xff\xe1".pack('n', \strlen($exif) + 2).$exif.substr($bytes, 2);
        $key = $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/image-source", [
            'file' => UploadedFile::fake()->createWithContent('rotated.jpg', $bytes),
        ])->assertOk()->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $this->assertSame([200, 300], \array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
        $this->assertStringNotContainsString('Exif', Storage::disk('local')->get($asset->path));

        $image = imagecreatetruecolor(300, 200);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 127));
        ob_start();
        imagepng($image);
        $alpha = ob_get_clean();
        imagedestroy($image);
        $key = $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
            'file' => UploadedFile::fake()->createWithContent('alpha.png', $alpha),
        ])->assertOk()->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $decoded = imagecreatefromwebp(Storage::disk('local')->path($asset->path));
        $this->assertSame(127, imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha']);
        imagedestroy($decoded);

        $profiled = Storage::disk('local')->path('profiled.jpg');
        (new Process(['vips', 'icc_transform', $jpeg->getPathname(), $profiled, 'srgb', '--input-profile', 'srgb']))->mustRun();
        $this->assertStringContainsString('ICC_PROFILE', file_get_contents($profiled));
        $key = $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
            'file' => new UploadedFile($profiled, 'profiled.jpg', null, null, true),
        ])->assertOk()->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $this->assertStringNotContainsString('ICCP', Storage::disk('local')->get($asset->path));
    }

    public function test_sources_are_owned_expire_and_cannot_be_saved_without_target_staging(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $base = "/api/v1/pages/{$page->slug}";
        $source = $this->actingAs($owner)->postJson($base.'/temporary-assets/image-source', [
            'file' => UploadedFile::fake()->image('rectangle.jpg', 400, 300),
        ])->assertOk()->json('data');
        $this->postJson($base.'/temporary-assets/profile-image', ['source_key' => $source['key']])->assertUnprocessable();
        $this->postJson($base.'/temporary-assets/image-source', ['source_key' => $source['key']])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', (string) Str::ulid())->patchJson($base.'/content', [
            'revisions' => ['design' => 0], 'design' => ['background_asset_key' => $source['key']],
        ])->assertUnprocessable();
        $stranger = User::factory()->owner()->create();
        $this->actingAs($stranger)->get($source['url'])->assertNotFound();
        $asset = TemporaryAsset::query()->where('key', $source['key'])->firstOrFail();
        $asset->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($owner)->postJson($base.'/temporary-assets/background', ['source_key' => $source['key']])->assertUnprocessable();
        app(TemporaryAssetService::class)->sweepExpired();
        Storage::disk('local')->assertMissing($asset->path);
        $this->assertModelMissing($asset);
    }

    public function test_changed_limits_apply_to_next_upload_without_reprocessing_staged_media(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this->actingAs($owner);
        $assets = app(TemporaryAssetService::class);
        $first = $assets->stageMedia($page, $owner, 'background', UploadedFile::fake()->image('first.png', 800, 400));
        DB::table('global_settings')->insert(['key' => 'max_image_dimension', 'value' => '400']);
        $second = $assets->stageMedia($page, $owner, 'background', UploadedFile::fake()->image('second.png', 800, 400));
        foreach ([[$first['key'], [800, 400]], [$second['key'], [400, 200]]] as [$key, $dimensions]) {
            $path = $assets->promoteMedia($page, $owner, $key, 'background', $page->id);
            $this->assertSame($dimensions, \array_slice(getimagesize(Storage::disk('local')->path($path)), 0, 2));
        }
    }

    public function test_remote_staging_does_not_reserve_the_upload_limit_twice(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => 52428800]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $file = UploadedFile::fake()->image('remote.png', 300, 300);
        Http::fake(['https://8.8.8.8/image' => Http::response(file_get_contents($file->getPathname()), 200, ['Content-Type' => 'image/png'])]);
        $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image/remote", ['url' => 'https://8.8.8.8/image'])->assertOk();
        $this->assertSame(1, TemporaryAsset::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function slotsThatKeepAnSvg(): array
    {
        return ['link thumbnail' => ['link-thumbnail'], 'background' => ['background']];
    }

    #[DataProvider('slotsThatKeepAnSvg')]
    public function test_a_staged_svg_is_stored_sanitized(string $kind): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $staged = $this->actingAs($owner)->postJson($base."/temporary-assets/{$kind}", [
            'file' => $this->svg('script-onload.svg'),
        ])->assertOk()->assertJsonPath('data.mime_type', 'image/svg+xml')->json('data');
        $asset = TemporaryAsset::query()->where('key', $staged['key'])->firstOrFail();
        $this->assertSame('image/svg+xml', $asset->mime_type);
        $this->assertSanitizedSvg($asset->path);
        $this->assertSame(Storage::disk('local')->size($asset->path), $asset->reserved_bytes);
        $this->get($staged['url'])->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertSame([$asset->path], Storage::disk('local')->allFiles());
    }

    public function test_the_direct_endpoints_store_a_sanitized_svg_as_background_and_link_thumbnail(): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $link = Link::factory()->for($page)->create();
        $this->actingAs($owner)->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg('script-onload.svg')])
            ->assertOk()->assertJsonPath('data.revisions.design', 1);
        $this->postJson($base.'/images/link-thumbnail', ['revisions' => $page->fresh()?->revisions(), 'link_id' => $link->id, 'file' => $this->svg('script-onload.svg')])->assertOk();
        $this->assertSvgMedium($page->refresh()->background_path);
        $this->assertSvgMedium($link->refresh()->thumbnail_path);
        $this->assertCount(2, Storage::disk('local')->allFiles());
        $this->assertSame(0, TemporaryAsset::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function editorExports(): array
    {
        return [
            'leading comment and SVG 1.1 DOCTYPE' => ['illustrator.svg'],
            'physical units' => ['inkscape.svg'],
            'viewBox without width and height' => ['icon-viewbox.svg'],
            'Figma export' => ['figma.svg'],
            'style element' => ['style.svg'],
        ];
    }

    #[DataProvider('editorExports')]
    public function test_an_editor_export_passes_every_upload_endpoint_whatever_finfo_makes_of_it(string $fixture): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $link = Link::factory()->for($page)->create();
        $this->actingAs($owner)->postJson($base.'/temporary-assets/link-thumbnail', ['file' => $this->svg($fixture)])
            ->assertOk()->assertJsonPath('data.mime_type', 'image/svg+xml');
        $this->postJson($base.'/temporary-assets/background', ['file' => $this->svg($fixture)])
            ->assertOk()->assertJsonPath('data.mime_type', 'image/svg+xml');
        $this->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg($fixture)])->assertOk();
        $this->postJson($base.'/images/link-thumbnail', ['revisions' => $page->fresh()?->revisions(), 'link_id' => $link->id, 'file' => $this->svg($fixture)])->assertOk();
        $media = Media::query()->where('path', $link->refresh()->thumbnail_path)->firstOrFail();
        $this->assertSame(['image/svg+xml', null, null], [$media->mime_type, $media->width, $media->height]);
    }

    /** @return array<string, array{string}> */
    public static function filesWithoutAnSvgRoot(): array
    {
        return [
            'html root' => ['<html xmlns="http://www.w3.org/1999/xhtml"><body><script>alert(1)</script></body></html>'],
            'svg root without a namespace' => ['<svg width="10" height="10"><rect width="10" height="10"/></svg>'],
            'svg root in a foreign namespace' => [
                '<svg xmlns="http://example.com/other" width="10" height="10"><rect width="10" height="10"/></svg>',
            ],
        ];
    }

    #[DataProvider('filesWithoutAnSvgRoot')]
    public function test_a_file_whose_root_is_not_svg_in_the_svg_namespace_is_refused_and_leaves_nothing(string $content): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $link = Link::factory()->for($page)->create();
        $this->actingAs($owner);
        foreach (['link-thumbnail', 'background', 'image-source', 'og-image'] as $kind) {
            $this->postJson($base."/temporary-assets/{$kind}", ['file' => $this->svg('logo.svg', $content)])
                ->assertUnprocessable()->assertJsonValidationErrorFor('file');
        }
        $this->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg('logo.svg', $content)])->assertUnprocessable();
        $this->postJson($base.'/images/link-thumbnail', ['revisions' => $page->fresh()?->revisions(), 'link_id' => $link->id, 'file' => $this->svg('logo.svg', $content)])
            ->assertUnprocessable();
        // Behind the request rules the service refuses it as well, whatever finfo calls the file.
        try {
            app(TemporaryAssetService::class)->stageMedia($page, $owner, 'background', $this->svg('logo.svg', $content));
            $this->fail('A file without an SVG root in the SVG namespace must not be staged.');
        } catch (ValidationException $exception) {
            $this->assertSame('invalid_media_upload', $exception->errors()['file']['code']);
        }
        $this->assertNothingStored();
    }

    /** @return array<string, array{string}> */
    public static function svgBeyondTheLimits(): array
    {
        $open = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">';
        $rect = '<rect width="1" height="1"/>';

        return [
            'over 1 MiB' => [$open.str_repeat($rect, 40_000).'</svg>'],
            '65 levels deep' => [$open.str_repeat('<g>', 64).str_repeat('</g>', 64).'</svg>'],
            'malformed after the root' => [$open.str_repeat($rect, 400).'<g></svg>'],
        ];
    }

    #[DataProvider('svgBeyondTheLimits')]
    public function test_an_svg_beyond_the_limits_or_broken_is_refused_and_releases_its_reservation(string $content): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $this->actingAs($owner);
        foreach (['link-thumbnail', 'background', 'image-source', 'og-image'] as $kind) {
            $this->postJson($base."/temporary-assets/{$kind}", ['file' => $this->svg('logo.svg', $content)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        }
        $this->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg('logo.svg', $content)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        $this->assertNothingStored();
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.usage', 0);
    }

    public function test_a_failing_sanitizer_refuses_the_file_and_one_that_cannot_start_is_a_logged_server_error(): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $failing = Storage::disk('local')->path('failing-sanitizer');
        file_put_contents($failing, "#!/bin/sh\necho partial > \"$2\"\nexit 1\n");
        chmod($failing, 0o755);
        config(['madlink.svg.binary' => $failing]);
        $this->actingAs($owner)->postJson($base.'/temporary-assets/link-thumbnail', ['file' => $this->svg('figma.svg')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        unlink($failing);
        $this->assertNothingStored();

        Exceptions::fake();
        config(['madlink.svg.binary' => '/nonexistent/svg-hush']);
        $this->postJson($base.'/temporary-assets/link-thumbnail', ['file' => $this->svg('figma.svg')])
            ->assertInternalServerError();
        $this->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg('figma.svg')])->assertInternalServerError();
        Exceptions::assertReported(
            fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), '/nonexistent/svg-hush'),
        );
        $this->assertNothingStored();
    }

    /** @return array<string, array{string, ?string, array{int, int}}> */
    public static function svgCropSources(): array
    {
        $icon = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"><circle cx="12" cy="12" r="10"/></svg>';

        return [
            'script and event handler' => ['script-onload.svg', null, [2048, 2048]],
            'icon of 24 pixels' => ['icon.svg', $icon, [2048, 2048]],
            'viewBox without width and height' => ['icon-viewbox.svg', null, [2048, 2048]],
            'landscape' => ['illustrator.svg', null, [2048, 1365]],
            'portrait in physical units' => ['inkscape.svg', null, [1448, 2048]],
        ];
    }

    /** @param array{int, int} $dimensions */
    #[DataProvider('svgCropSources')]
    public function test_an_svg_crop_source_is_rendered_to_a_png_of_2048_pixels_on_the_longer_side(
        string $name,
        ?string $content,
        array $dimensions,
    ): void {
        [$owner, $page, $base] = $this->ownedPage();
        $key = $this->actingAs($owner)->postJson($base.'/temporary-assets/image-source', ['file' => $this->svg($name, $content)])
            ->assertOk()->assertJsonPath('data.mime_type', 'image/png')->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $size = getimagesize(Storage::disk('local')->path($asset->path));
        $this->assertSame([...$dimensions, 'image/png'], [$size[0], $size[1], $size['mime']]);
        $this->assertSame(Storage::disk('local')->size($asset->path), $asset->reserved_bytes);
        // Neither the upload nor the sanitizer output stays behind.
        $this->assertSame([$asset->path], Storage::disk('local')->allFiles());
        // The rendered crop source feeds a slot like any other source.
        $this->postJson($base.'/temporary-assets/background', ['source_key' => $key])
            ->assertOk()->assertJsonPath('data.mime_type', 'image/webp');
    }

    public function test_an_svg_that_keeps_the_renderer_busy_is_refused_within_the_time_limit(): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $started = microtime(true);
        $this->actingAs($owner)->postJson($base.'/temporary-assets/image-source', ['file' => $this->svg('nested-use.svg')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        $this->assertLessThan(8.0, microtime(true) - $started);
        $this->assertNothingStored();
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.usage', 0);
    }

    public function test_rendering_an_svg_reads_no_other_file_of_the_media_directory(): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $red = file_get_contents(base_path('tests/Fixtures/svg/neighbour.png'));
        foreach (['neighbour.png', 'tmp/image-source/neighbour.png', 'tmp/background/neighbour.png'] as $path) {
            Storage::disk('local')->put($path, $red);
        }
        $this->actingAs($owner);
        $key = $this->postJson($base.'/temporary-assets/image-source', ['file' => $this->svg('image-ref.svg')])
            ->assertOk()->json('data.key');
        $render = imagecreatefrompng(Storage::disk('local')->path(TemporaryAsset::query()->where('key', $key)->firstOrFail()->path));
        $this->assertSame(0xFF_FF_FF, imagecolorat($render, 1024, 1024) & 0xFF_FF_FF);

        $key = $this->postJson($base.'/temporary-assets/background', ['file' => $this->svg('image-ref.svg')])
            ->assertOk()->json('data.key');
        $staged = Storage::disk('local')->path(TemporaryAsset::query()->where('key', $key)->firstOrFail()->path);
        $this->assertSame([255, 255, 255], app(ImageProcessingService::class)->averageColor($staged));
        $this->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $this->svg('image-ref.svg')])->assertOk();
        $stored = Storage::disk('local')->path($page->refresh()->background_path);
        $this->assertFileExists(\dirname($stored).'/neighbour.png');
        $this->assertSame([255, 255, 255], app(ImageProcessingService::class)->averageColor($stored));
    }

    #[DataProvider('editorExports')]
    public function test_staging_refuses_an_svg_for_the_profile_image(string $fixture): void
    {
        [$owner, $page, $base] = $this->ownedPage();
        $this->actingAs($owner)->postJson($base.'/temporary-assets/profile-image', ['file' => $this->svg($fixture)])
            ->assertUnprocessable();
        $this->assertNothingStored();
    }

    /** @return array{User, Page, string} */
    private function ownedPage(): array
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);

        return [$owner, $page, "/api/v1/pages/{$page->slug}"];
    }

    private function svg(string $name, ?string $content = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            $content ?? file_get_contents(base_path('tests/Fixtures/svg/'.$name)),
        );
    }

    /** The stored form of the fixture `script-onload.svg`. */
    private function assertSanitizedSvg(string $path): void
    {
        $stored = Storage::disk('local')->get($path);
        $this->assertStringEndsWith('.svg', $path);
        $this->assertNotSame(file_get_contents(base_path('tests/Fixtures/svg/script-onload.svg')), $stored);
        $this->assertStringContainsString('<rect', $stored);
        $this->assertDoesNotMatchRegularExpression('/<script|onload|alert|example\.com/', $stored);
    }

    private function assertSvgMedium(string $path): void
    {
        $this->assertSanitizedSvg($path);
        $media = Media::query()->where('path', $path)->firstOrFail();
        $this->assertSame(
            ['image/svg+xml', null, null, Storage::disk('local')->size($path)],
            [$media->mime_type, $media->width, $media->height, $media->bytes],
        );
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, TemporaryAsset::query()->count());
        $this->assertSame(0, Media::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
