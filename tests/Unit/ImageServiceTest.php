<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Services\ColorService;
use App\Services\ImageService;
use App\Services\TemporaryAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ImageServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $pageId;

    private string $linkId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $page = Page::factory()->create();
        $this->pageId = $page->id;
        $this->linkId = Link::factory()->for($page)->create()->id;
    }

    public function test_profile_images_are_capped_at_the_configured_dimension(): void
    {
        $path = $this->storeDraft('profile-image',
            $this->imageFile(2000, 2000));

        $this->assertSame([2000, 2000], $this->dimensions($path));
    }

    public function test_static_background_images_keep_their_aspect_ratio_when_capped(): void
    {
        DB::table('global_settings')->insert(['key' => 'max_image_dimension', 'value' => '400']);

        $path = $this->storeDraft('background',
            $this->imageFile(800, 400));

        $this->assertSame([400, 200], $this->dimensions($path));
    }

    public function test_background_filename_extension_is_derived_from_detected_mime_type(): void
    {
        $image = imagecreatetruecolor(100, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 26, 26, 46));
        ob_start();
        imagegif($image);
        $contents = ob_get_clean();
        $this->assertIsString($contents);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'madlink-test-');
        $this->assertIsString($temporaryPath);
        file_put_contents($temporaryPath, $contents.'<script>alert(document.domain)</script>');
        $file = new UploadedFile($temporaryPath, 'background.html', 'image/gif', null, true);
        $this->assertSame('image/gif', $file->getMimeType());

        $path = $this->storeDraft('background',
            $file);

        $this->assertStringEndsWith('.gif', $path);
        $this->assertStringNotContainsString('.html', $path);
        Storage::disk('local')->assertExists($path);
        unlink($temporaryPath);
    }

    public function test_images_below_the_cap_are_not_upscaled(): void
    {
        $path = $this->storeDraft('profile-image',
            $this->imageFile(800, 800));

        $this->assertSame([800, 800], $this->dimensions($path));
    }

    public function test_thumbnail_images_are_capped_at_the_configured_dimension(): void
    {
        DB::table('global_settings')->insert(['key' => 'max_image_dimension', 'value' => '300']);

        $path = app(ImageService::class)->storeThumbnail(
            $this->imageFile(600, 300),
            $this->linkId,
        );

        $this->assertSame([300, 150], $this->dimensions($path));
    }

    public function test_an_svg_is_stored_sanitized_as_thumbnail_and_background_and_refused_as_profile_image(): void
    {
        $paths = [
            app(ImageService::class)->storeThumbnail($this->svgFile('script-onload.svg'), $this->linkId),
            $this->storeDraft('background', $this->svgFile('script-onload.svg')),
        ];
        foreach ($paths as $path) {
            $this->assertStringEndsWith('.svg', $path);
            $stored = Storage::disk('local')->get($path);
            $this->assertStringContainsString('<rect', $stored);
            foreach (['<script', 'onload', 'example.com'] as $removed) {
                $this->assertStringNotContainsString($removed, $stored);
            }
        }

        try {
            $this->storeDraft('profile-image', $this->svgFile('script-onload.svg'));
            $this->fail('The profile image takes only a square raster crop.');
        } catch (ValidationException $exception) {
            $this->assertSame('invalid_media_upload', $exception->errors()['file']['code']);
        }
        $this->assertEqualsCanonicalizing($paths, Storage::disk('local')->allFiles());
    }

    public function test_the_accent_colour_of_an_svg_background_comes_from_the_stored_file_alone(): void
    {
        // Black, covered by a red neighbour file when the renderer finds one beside the file it reads.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="40" height="40">'
            .'<rect width="40" height="40" fill="#000000"/><image width="40" height="40" xlink:href="neighbour.png"/></svg>';
        $red = file_get_contents(base_path('tests/Fixtures/svg/neighbour.png'));
        // One neighbour beside the uploaded original, one beside the stored media.
        Storage::disk('local')->put('incoming/logo.svg', $svg);
        Storage::disk('local')->put('incoming/neighbour.png', $red);
        Storage::disk('local')->put('neighbour.png', $red);
        $upload = new UploadedFile(Storage::disk('local')->path('incoming/logo.svg'), 'logo.svg', null, null, true);
        $colors = app(ColorService::class);
        $this->assertSame(ColorService::DARK, $colors->computeAccentFromImage('neighbour.png'));

        $path = $this->storeDraft('background', $upload);

        $this->assertFileExists(\dirname(Storage::disk('local')->path($path)).'/neighbour.png');
        $this->assertSame(ColorService::LIGHT, $colors->computeAccentFromImage($path));
    }

    public function test_the_accent_colour_of_an_svg_that_keeps_the_renderer_busy_falls_back_within_the_time_limit(): void
    {
        config(['madlink.svg.timeout_seconds' => 1]);
        $path = $this->storeDraft('background', $this->svgFile('nested-use.svg'));

        $started = microtime(true);
        $this->assertSame(ColorService::LIGHT, app(ColorService::class)->computeAccentFromImage($path));
        $this->assertLessThan(3.0, microtime(true) - $started);
    }

    /** Uploads a draft and saves it, which is how the profile image and the background reach the page. */
    private function storeDraft(string $kind, UploadedFile $file): string
    {
        $assets = app(TemporaryAssetService::class);
        $page = Page::query()->findOrFail($this->pageId);
        $user = User::query()->findOrFail($page->owner_user_id);
        $key = $assets->stageMedia($page, $user, $kind, $file)['key'];

        return (string) $assets->promoteMedia($page, $user, $key, $kind, $page->id);
    }

    private function svgFile(string $fixture): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($fixture, file_get_contents(base_path('tests/Fixtures/svg/'.$fixture)));
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dimensions(string $path): array
    {
        $dimensions = getimagesize(Storage::disk('local')->path($path));

        $this->assertNotFalse($dimensions);

        return [$dimensions[0], $dimensions[1]];
    }

    private function imageFile(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 26, 26, 46);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagepng($image);
        $contents = ob_get_clean();

        $this->assertIsString($contents);

        return UploadedFile::fake()->createWithContent('image.png', $contents);
    }
}
