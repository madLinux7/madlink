<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Link;
use App\Models\Page;
use App\Services\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ImageServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $pageId;

    private string $linkId;

    #[\Override]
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
        $path = app(ImageService::class)->storeProfileImage(
            $this->imageFile(2000, 2000),
            $this->pageId,
        );

        $this->assertSame([2000, 2000], $this->dimensions($path));
    }

    public function test_static_background_images_keep_their_aspect_ratio_when_capped(): void
    {
        DB::table('global_settings')->insert(['key' => 'max_image_dimension', 'value' => '400']);

        $path = app(ImageService::class)->storeBackgroundImage(
            $this->imageFile(800, 400),
            $this->pageId,
        );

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

        $path = app(ImageService::class)->storeBackgroundImage(
            $file,
            $this->pageId,
        );

        $this->assertStringEndsWith('.gif', $path);
        $this->assertStringNotContainsString('.html', $path);
        Storage::disk('local')->assertExists($path);
        unlink($temporaryPath);
    }

    public function test_images_below_the_cap_are_not_upscaled(): void
    {
        $path = app(ImageService::class)->storeProfileImage(
            $this->imageFile(800, 800),
            $this->pageId,
        );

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
