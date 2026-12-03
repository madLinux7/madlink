<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\ImageProcessingService;
use App\Services\TemporaryAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        $this->assertSame([2048, 1465], array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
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
            $this->assertSame([$expectedWidth, $expectedHeight], array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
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
            DB::table('global_settings')->updateOrInsert(['key' => 'max_media_size'], ['value' => (string) strlen($bytes)]);
            $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => UploadedFile::fake()->createWithContent($name, $bytes)->mimeType($name === 'video.mp4' ? 'video/mp4' : ($name === 'image.gif' ? 'image/gif' : 'image/png')),
            ])->assertOk();
            $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => UploadedFile::fake()->createWithContent($name, $bytes.'x')->mimeType($name === 'video.mp4' ? 'video/mp4' : ($name === 'image.gif' ? 'image/gif' : 'image/png')),
            ])->assertUnprocessable();
        }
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
        $bytes = substr($bytes, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($bytes, 2);
        $key = $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/image-source", [
            'file' => UploadedFile::fake()->createWithContent('rotated.jpg', $bytes),
        ])->assertOk()->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $this->assertSame([200, 300], array_slice(getimagesize(Storage::disk('local')->path($asset->path)), 0, 2));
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
            $this->assertSame($dimensions, array_slice(getimagesize(Storage::disk('local')->path($path)), 0, 2));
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
}
