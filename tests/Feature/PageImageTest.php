<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PageImageSlot;
use App\Enums\TokenAbility;
use App\Models\Link;
use App\Models\Media;
use App\Models\MediaUsage;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaLimitsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageImageTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $owner;

    private Page $page;

    private Link $link;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->owner = User::factory()->owner()->create();
        $this->page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $this->link = Link::factory()->for($this->page)->create(['sort_order' => 1]);
        $this->actingAs($this->owner);
    }

    /** @return array<string, array{PageImageSlot, string}> */
    public static function slotsAndSources(): array
    {
        $cases = [];
        foreach (PageImageSlot::cases() as $slot) {
            foreach (['file', 'url', 'media_id'] as $source) {
                $cases["{$slot->value} from {$source}"] = [$slot, $source];
            }
        }

        return $cases;
    }

    #[DataProvider('slotsAndSources')]
    public function test_every_place_takes_every_source_and_keeps_the_file_when_emptied(PageImageSlot $slot, string $source): void
    {
        $image = UploadedFile::fake()->image('photo.png', 400, 400);
        Http::fake(['https://8.8.8.8/photo' => Http::response((string) file_get_contents($image->getPathname()))]);

        $this->place($slot, [$source => match ($source) {
            'file' => $image,
            'url' => 'https://8.8.8.8/photo',
            'media_id' => $this->libraryImage()->id,
        }])->assertOk()->assertJsonPath("data.revisions.{$slot->area()}", 1);

        $media = Media::query()->sole();
        $this->assertSame($media->path, $this->pathIn($slot));
        $this->assertSame('image/webp', $media->mime_type);
        $this->assertSame([$slot->value], MediaUsage::query()->pluck('kind')->all());
        $this->assertSame([$media->path], Storage::disk('local')->allFiles());
        $this->assertDatabaseEmpty('temporary_assets');

        $this
            ->deleteJson($this->url($slot), $this->withRevisions($slot))
            ->assertOk()
            ->assertJsonPath("data.revisions.{$slot->area()}", 2);
        $this->assertNull($this->pathIn($slot));
        $this->assertModelExists($media);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_profile_image_of_the_wrong_size_is_refused_with_the_measured_size(): void
    {
        $this->place(PageImageSlot::ProfileImage, ['file' => UploadedFile::fake()->image('old.png', 400, 400)])->assertOk();
        $before = $this->pathIn(PageImageSlot::ProfileImage);
        $fault = fn (int $width, int $height): array => [
            'code' => 'profile_image_dimensions',
            'params' => ['width' => $width, 'height' => $height, 'min' => 200],
        ];

        $this
            ->place(PageImageSlot::ProfileImage, ['file' => UploadedFile::fake()->image('wide.jpg', 1200, 800)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', $fault(1200, 800));
        $this
            ->place(PageImageSlot::ProfileImage, ['media_id' => $this->libraryImage(300, 299)->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.media_id', $fault(300, 299));

        $this->assertSame($before, $this->pathIn(PageImageSlot::ProfileImage));
        $this->assertDatabaseEmpty('temporary_assets');
    }

    public function test_square_svg_becomes_a_raster_profile_image(): void
    {
        $svg = static fn (int $height): UploadedFile => UploadedFile::fake()->createWithContent(
            'logo.svg',
            "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 30 {$height}\"><rect width=\"30\" height=\"{$height}\" fill=\"#f00\"/></svg>",
        );

        $this->place(PageImageSlot::ProfileImage, ['file' => $svg(30)])->assertOk();
        $media = Media::query()->sole();
        $this->assertSame(['image/webp', 'logo'], [$media->mime_type, $media->display_name]);
        $this->assertSame($media->width, $media->height);

        $this
            ->place(PageImageSlot::ProfileImage, ['file' => $svg(20)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'profile_image_dimensions');
        $this->assertSame([$media->path], Storage::disk('local')->allFiles());
        $this->assertDatabaseEmpty('temporary_assets');
    }

    public function test_file_that_is_too_large_or_of_the_wrong_type_names_the_reason(): void
    {
        $limit = app(MediaLimitsService::class)->maxMediaSize();
        $this
            ->place(PageImageSlot::Background, ['file' => UploadedFile::fake()->create('big.png', intdiv($limit, 1024) + 1)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file', ['code' => 'media_too_large', 'params' => ['max_bytes' => $limit]]);
        $this
            ->place(PageImageSlot::ShareImage, ['file' => UploadedFile::fake()->createWithContent('a.gif', $this->gif())])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        $video = Media::query()->create([
            'account_owner_id' => $this->owner->id, 'mime_type' => 'video/mp4', 'display_name' => 'v', 'path' => 'v.mp4', 'disk' => 'local', 'bytes' => 1,
        ]);
        $this
            ->place(PageImageSlot::LinkThumbnail, ['media_id' => $video->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.media_id.code', 'unsuitable_library_file');
    }

    public function test_new_background_is_shown_at_once(): void
    {
        $this->page->update(['theme_config' => ['background' => 'gradient']]);

        $this->place(PageImageSlot::Background, ['file' => UploadedFile::fake()->image('a.png', 40, 30)])->assertOk();
        $this->assertSame('custom', $this->page->fresh()?->theme_config['background']);

        $this->deleteJson($this->url(PageImageSlot::Background), $this->withRevisions(PageImageSlot::Background))->assertOk();
        $this->assertSame('gradient', $this->page->fresh()?->theme_config['background']);
    }

    public function test_animated_background_from_a_web_address_keeps_its_type(): void
    {
        $gif = $this->gif();
        Http::fake(['https://8.8.8.8/*' => Http::response($gif)]);

        $this->place(PageImageSlot::Background, ['url' => 'https://8.8.8.8/animation'])->assertOk();

        $media = Media::query()->sole();
        $this->assertSame(['image/gif', $media->id.'.gif'], [$media->mime_type, $media->path]);
        $this->assertSame($gif, Storage::disk('local')->get($media->path));
        $this->assertSame([$media->path], Storage::disk('local')->allFiles());
    }

    public function test_svg_and_private_addresses_from_the_web_are_refused(): void
    {
        Exceptions::fake();
        Http::fake(['https://8.8.8.8/logo.svg' => Http::response((string) file_get_contents(base_path('tests/Fixtures/svg/figma.svg')))]);

        $this
            ->place(PageImageSlot::Background, ['url' => 'https://8.8.8.8/logo.svg'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.code', 'invalid_media_upload');
        $this
            ->place(PageImageSlot::Background, ['url' => 'http://127.0.0.1/image.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('url');
        Exceptions::assertReported(RuntimeException::class);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseEmpty('temporary_assets');
    }

    public function test_thumbnail_changes_nothing_else_about_the_links(): void
    {
        Link::factory()->for($this->page)->create([
            'sort_order' => 0, 'title' => 'First', 'is_visible' => false, 'custom_css' => 'color: red;', 'favicon_path' => 'a.ico',
        ]);
        Link::factory()->for($this->page)->create(['sort_order' => 2, 'is_top' => true]);
        $links = fn (): array => $this->page->links()->orderBy('sort_order')->get()->toArray();
        $before = $links();

        $this->place(PageImageSlot::LinkThumbnail, ['file' => UploadedFile::fake()->image('a.png', 40, 30)])->assertOk();

        $after = $links();
        $this->assertNotNull($after[1]['thumbnail_path']);
        $ignore = static fn (array $links): array => array_map(
            static fn (array $link): array => array_diff_key($link, ['thumbnail_path' => 0, 'updated_at' => 0]),
            $links,
        );
        $this->assertSame($ignore($before), $ignore($after));
    }

    public function test_token_with_only_the_upload_right_places_new_images_but_no_library_files(): void
    {
        $token = $this->plainToken($this->tokenFor($this->owner)->onPage($this->page, ['can_upload_images' => true]));
        $library = $this->libraryImage();
        $other = Link::factory()->for($this->page)->create(['sort_order' => 0, 'thumbnail_path' => $library->path]);
        $this->usingToken($token);

        foreach (PageImageSlot::cases() as $slot) {
            $this->place($slot, ['file' => UploadedFile::fake()->image('a.png', 400, 400)])->assertOk();
            $this->assertNotNull($this->pathIn($slot));
            $this->place($slot, ['media_id' => $library->id])->assertForbidden();
        }
        $this->assertSame($library->path, $other->fresh()?->thumbnail_path);
        $this->deleteJson("/api/v1/pages/{$this->page->slug}/images/background", ['revisions' => $this->page->fresh()?->revisions()])->assertOk();
        $this->assertNull($this->pathIn(PageImageSlot::Background));
        $this->getJson("/api/v1/pages/{$this->page->slug}/media")->assertForbidden();

        $this
            ->usingToken($this->tokenFor($this->owner)->onPage($this->page, ['profile' => 'write', 'media' => 'read']))
            ->place(PageImageSlot::ProfileImage, ['file' => UploadedFile::fake()->image('a.png', 400, 400)])
            ->assertForbidden();
    }

    public function test_token_uploads_to_the_page_it_created(): void
    {
        $this->usingToken($this->tokenFor($this->owner, TokenAbility::CreatePages)->withoutPages());
        $this->postJson('/api/v1/pages', ['slug' => 'created'])->assertCreated();
        $this->page = Page::query()->where('slug', 'created')->sole();

        $this->place(PageImageSlot::ProfileImage, ['file' => UploadedFile::fake()->image('a.png', 400, 400)])->assertOk();
    }

    public function test_outdated_version_is_refused_and_leaves_nothing_behind(): void
    {
        $this->page->increment('profile_revision');

        $this
            ->postJson($this->url(PageImageSlot::ProfileImage), [
                'revisions' => ['profile' => 0],
                'file' => UploadedFile::fake()->image('a.png', 400, 400),
            ])
            ->assertConflict()
            ->assertJsonPath('errors.conflicting_domains', ['profile']);

        $this->assertNull($this->pathIn(PageImageSlot::ProfileImage));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseEmpty('temporary_assets');
        $this->assertDatabaseEmpty('media');
    }

    public function test_changed_design_version_is_returned_only_to_a_client_that_knew_the_last_one(): void
    {
        $this->page->update(['theme_config' => ['background' => 'profile_pic']]);
        $place = fn (int $design): TestResponse => $this->postJson($this->url(PageImageSlot::ProfileImage), [
            'revisions' => ['profile' => $this->page->fresh()?->profile_revision, 'design' => $design],
            'file' => UploadedFile::fake()->image('a.png', 400, 400),
        ])->assertOk();

        $place(0)->assertJsonPath('data', ['revisions' => ['profile' => 1, 'design' => 1], 'outdated_revisions' => []]);
        $this->page->fresh()?->increment('design_revision');
        $place(1)->assertJsonPath('data', ['revisions' => ['profile' => 2], 'outdated_revisions' => ['design']]);
    }

    public function test_request_needs_one_source_a_version_and_a_link_of_this_page(): void
    {
        $file = UploadedFile::fake()->image('a.png', 400, 400);
        $profile = $this->url(PageImageSlot::ProfileImage);
        $thumbnail = $this->url(PageImageSlot::LinkThumbnail);

        $this->postJson($profile, ['revisions' => ['profile' => 0]])->assertJsonValidationErrors('file');
        $this->postJson($profile, ['revisions' => ['profile' => 0], 'file' => $file, 'url' => 'https://8.8.8.8/a'])->assertJsonValidationErrors('file');
        $this->postJson($profile, ['revisions' => ['design' => 0], 'file' => $file])->assertJsonValidationErrors('revisions.profile');
        $this->postJson($thumbnail, ['revisions' => ['links' => 0], 'file' => $file])->assertJsonValidationErrors('link_id');
        $this
            ->postJson($thumbnail, ['revisions' => ['links' => 0], 'file' => $file, 'link_id' => Link::factory()->create()->id])
            ->assertJsonValidationErrors('link_id');
        $this->postJson("/api/v1/pages/{$this->page->slug}/images/unknown", ['file' => $file])->assertNotFound();
    }

    /** @param array<string, mixed> $source */
    private function place(PageImageSlot $slot, array $source): TestResponse
    {
        return $this->postJson($this->url($slot), [...$this->withRevisions($slot), ...$source]);
    }

    /** @return array<string, mixed> */
    private function withRevisions(PageImageSlot $slot): array
    {
        return [
            'revisions' => $this->page->fresh()?->revisions(),
            ...($slot === PageImageSlot::LinkThumbnail ? ['link_id' => $this->link->id] : []),
        ];
    }

    private function url(PageImageSlot $slot): string
    {
        return "/api/v1/pages/{$this->page->slug}/images/{$slot->value}";
    }

    private function pathIn(PageImageSlot $slot): ?string
    {
        return match ($slot) {
            PageImageSlot::ProfileImage => $this->page->fresh()?->image_path,
            PageImageSlot::ShareImage => $this->page->fresh()?->og_image_path,
            PageImageSlot::Background => $this->page->fresh()?->background_path,
            PageImageSlot::LinkThumbnail => $this->link->fresh()?->thumbnail_path,
        };
    }

    private function libraryImage(int $width = 400, int $height = 400): Media
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagewebp($image);
        $path = "library-{$width}-{$height}.webp";
        Storage::disk('local')->put($path, (string) ob_get_clean());

        return Media::query()->create([
            'account_owner_id' => $this->owner->id, 'mime_type' => 'image/webp', 'display_name' => 'library', 'path' => $path,
            'disk' => 'local', 'bytes' => Storage::disk('local')->size($path), 'width' => $width, 'height' => $height,
        ]);
    }

    private function gif(): string
    {
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($image);

        return (string) ob_get_clean();
    }
}
