<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class MediaSelectionTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(User $owner, Page $page, int $width = 600, int $height = 600): Media
    {
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/background", ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->image(
                'original.png',
                $width,
                $height,
            )])
            ->assertOk();

        return Media::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, array{string}> */
    public static function thumbnailLinkAccess(): array
    {
        return ['media only' => ['none'], 'link reader' => ['read']];
    }

    /** @return array{User, Page, Link} */
    private function privateThumbnailSlot(string $linkAccess, string $mediaAccess): array
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id]);
        $link = Link::factory()
            ->for($page)
            ->hidden()
            ->create([
                'url' => 'https://example.com/private-target',
                'custom_css' => '.private-link { color: red; }',
                'schedule_start' => now()->addDay(),
                'schedule_end' => now()->addDays(2),
            ]);
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'media' => $mediaAccess,
            'links' => $linkAccess,
        ]);

        return [$employee, $page, $link];
    }

    #[DataProvider('thumbnailLinkAccess')]
    public function test_thumbnail_upload_response_respects_link_read_access(string $linkAccess): void
    {
        [$employee, $page, $link] = $this->privateThumbnailSlot($linkAccess, 'write');
        $base = "/api/v1/pages/{$page->slug}/links/{$link->id}";
        $this->actingAs($employee);
        $this->getJson($base)->assertStatus($linkAccess === 'none' ? 403 : 200);

        $response = $this
            ->postJson($base.'/thumbnail', [
                'thumbnail' => UploadedFile::fake()->image('thumbnail.png', 400, 400),
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $link->id)
            ->assertJsonPath('data.title', $link->title);

        $this->assertNotNull($link->fresh()?->thumbnail_path);
        $this->assertIsString($response->json('data.thumbnail_url'));
        $this->get($response->json('data.thumbnail_url'))->assertOk();
        if ($linkAccess === 'none') {
            $this->assertSame(['id', 'title', 'thumbnail_url'], array_keys($response->json('data')));
            $this->getJson($base)->assertForbidden();
        } else {
            $response
                ->assertJsonPath('data.url', $link->url)
                ->assertJsonPath('data.custom_css', $link->custom_css)
                ->assertJsonPath('data.is_visible', false)
                ->assertJsonPath('data.schedule_start', $link->schedule_start->toIso8601String())
                ->assertJsonPath('data.schedule_end', $link->schedule_end->toIso8601String());
        }
    }

    #[DataProvider('thumbnailLinkAccess')]
    public function test_thumbnail_delete_response_respects_link_read_access(string $linkAccess): void
    {
        [$employee, $page, $link] = $this->privateThumbnailSlot($linkAccess, 'write');
        $medium = Media::query()->create([
            'account_owner_id' => $page->owner_user_id,
            'mime_type' => 'image/webp',
            'display_name' => 'thumbnail.webp',
            'path' => 'thumbnail.webp',
            'disk' => 'local',
            'bytes' => 10,
            'width' => 400,
            'height' => 400,
        ]);
        Storage::disk('local')->put($medium->path, 'thumbnail');
        $link->update(['thumbnail_path' => $medium->path]);
        $base = "/api/v1/pages/{$page->slug}/links/{$link->id}";
        $this->actingAs($employee);
        $this->getJson($base)->assertStatus($linkAccess === 'none' ? 403 : 200);

        $response = $this
            ->deleteJson($base.'/thumbnail')
            ->assertOk()
            ->assertJsonPath('data.id', $link->id)
            ->assertJsonPath('data.title', $link->title)
            ->assertJsonPath('data.thumbnail_url', null);

        $this->assertNull($link->fresh()?->thumbnail_path);
        $this->assertModelExists($medium);
        Storage::disk('local')->assertExists($medium->path);
        if ($linkAccess === 'none') {
            $this->assertSame(['id', 'title', 'thumbnail_url'], array_keys($response->json('data')));
            $this->getJson($base)->assertForbidden();
        } else {
            $response
                ->assertJsonPath('data.url', $link->url)
                ->assertJsonPath('data.custom_css', $link->custom_css)
                ->assertJsonPath('data.is_visible', false)
                ->assertJsonPath('data.schedule_start', $link->schedule_start->toIso8601String())
                ->assertJsonPath('data.schedule_end', $link->schedule_end->toIso8601String());
        }
    }

    public function test_picker_filters_formats_marks_crop_sources_and_hides_unshared_usages(): void
    {
        $owner = User::factory()->owner()->create();
        $hidden = Page::factory()->create(['owner_user_id' => $owner->id]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $square = $this->upload($owner, $hidden);
        $rectangle = $this->upload($owner, $hidden, 600, 400);
        Media::query()->create([
            'account_owner_id' => $owner->id,
            'mime_type' => 'image/png',
            'display_name' => 'tiny.png',
            'path' => 'tiny.png',
            'disk' => 'local',
            'bytes' => 10,
            'width' => 128,
            'height' => 128,
        ]);
        $video = Media::query()->create([
            'account_owner_id' => $owner->id,
            'mime_type' => 'video/mp4',
            'display_name' => 'video.mp4',
            'path' => 'video.mp4',
            'disk' => 'local',
            'bytes' => 10,
        ]);
        $employee = User::factory()->employee($owner)->create();
        $grant = PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'write']);
        $base = "/api/v1/pages/{$page->slug}";
        $items = $this
            ->actingAs($employee)
            ->getJson($base.'/media?kind=profile-image')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->json('data.items');
        $items = collect($items)->keyBy('id');
        $this->assertTrue($items[$square->id]['can_reuse']);
        $this->assertFalse($items[$rectangle->id]['can_reuse']);
        $this->assertSame([], $items[$rectangle->id]['usages']);
        $this->get($items[$rectangle->id]['url'])->assertOk();
        $this
            ->getJson($base.'/media?kind=background')
            ->assertOk()
            ->assertJsonCount(4, 'data.items');
        $this
            ->getJson($base.'/media?kind=link-thumbnail')
            ->assertOk()
            ->assertJsonCount(3, 'data.items');
        $this->getJson($base.'/media?kind=illegal')->assertUnprocessable();
        $this
            ->getJson($base.'/media/'.$rectangle->id)
            ->assertOk()
            ->assertJsonCount(0, 'data.usages');
        $this->postJson($base.'/media-reservations', [
            'media_id' => $rectangle->id,
            'kind' => 'profile-image',
        ])->assertUnprocessable();
        $other = User::factory()->owner()->create();
        $foreign = Media::query()->create([
            'account_owner_id' => $other->id,
            'mime_type' => 'image/png',
            'display_name' => 'foreign.png',
            'path' => 'foreign.png',
            'disk' => 'local',
            'bytes' => 10,
        ]);
        $this->getJson($base.'/media/'.$foreign->id)->assertNotFound();
        $this->postJson($base.'/media-reservations', [
            'media_id' => $foreign->id,
            'kind' => 'background',
        ])->assertUnprocessable();
        $grant->update(['media' => 'read']);
        $this
            ->getJson($base.'/media?kind=profile-image')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    /** @return array<string, array{string, bool}> */
    public static function slotsForALibrarySvg(): array
    {
        return [
            'link thumbnail' => ['link-thumbnail', true],
            'background' => ['background', true],
            // Link previews do not render SVG, and these two slots feed them.
            'profile image' => ['profile-image', false],
            'share image' => ['og-image', false],
        ];
    }

    #[DataProvider('slotsForALibrarySvg')]
    public function test_a_library_svg_is_offered_and_reusable_for_link_thumbnail_and_background_only(
        string $kind,
        bool $offered,
    ): void {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $base = "/api/v1/pages/{$page->slug}";
        $this
            ->actingAs($owner)
            ->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->createWithContent(
                'logo.svg',
                file_get_contents(base_path('tests/Fixtures/svg/figma.svg')),
            )])
            ->assertOk();
        $svg = Media::query()->where('mime_type', 'image/svg+xml')->sole();

        $this
            ->getJson($base.'/media?kind='.$kind)
            ->assertOk()
            ->assertJsonCount((int) $offered, 'data.items')
            ->assertJsonPath('data.items.0.id', $offered ? $svg->id : null)
            ->assertJsonPath('data.items.0.can_reuse', $offered ? true : null);
        $this
            ->postJson($base.'/media-reservations', ['media_id' => $svg->id, 'kind' => $kind])
            ->assertStatus($offered ? 201 : 422)
            ->assertJsonPath('data.mime_type', $offered ? 'image/svg+xml' : null);
    }

    public function test_superadmin_picker_uses_selected_page_owner_library_and_file_routes(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $medium = $this->upload($owner, $page);
        $admin = User::factory()->superadmin()->create();
        $item = $this
            ->actingAs($admin)
            ->getJson("/api/v1/pages/{$page->slug}/media?kind=background")
            ->assertOk()
            ->json('data.items.0');
        $this->assertSame($medium->id, $item['id']);
        $this->assertSame($page->id, $item['usages'][0]['page_id']);
        $this->get($item['url'])->assertOk();
    }

    public function test_media_only_editor_receives_slots_and_can_preview_and_save_all_three_without_area_edits(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'bio' => 'Private profile settings']);
        $medium = $this->upload($owner, $page);
        $replacement = $this->upload($owner, $page);
        $page->update(['background_path' => null]);
        $link = Link::factory()->for($page)->create();
        $untouched = Link::factory()->for($page)->create();
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'write']);
        $base = "/api/v1/pages/{$page->slug}";
        $this
            ->actingAs($employee)
            ->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.permissions.profile.read', false)
            ->assertJsonPath('data.permissions.design.write', false)
            ->assertJsonMissingPath('data.bio')
            ->assertJsonMissingPath('data.custom_css')
            ->assertJsonMissingPath('data.links.0.url')
            ->assertJsonPath('data.links.0.id', $link->id);
        $keys = [];
        $replacementKeys = [];
        foreach (['profile-image', 'background', 'link-thumbnail'] as $kind) {
            $keys[$kind] = $this
                ->postJson($base.'/media-reservations', ['media_id' => $medium->id, 'kind' => $kind])
                ->assertCreated()
                ->json('data.key');
            $replacementKeys[$kind] = $this
                ->postJson($base.'/media-reservations', ['media_id' => $replacement->id, 'kind' => $kind])
                ->assertCreated()
                ->json('data.key');
        }
        $page->refresh();
        $preview = $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'page' => ['image_asset_key' => $keys['profile-image'], 'background_asset_key' => $keys['background']],
            'link_delta' => [
                'base_revision' => $page->links_revision,
                'patches' => [['id' => $link->id, 'thumbnail_asset_key' => $keys['link-thumbnail']]],
            ],
        ])->assertOk();
        $this->assertStringContainsString($keys['background'], $preview->json('data.html'));
        $payload = [
            'revisions' => [
                'profile' => $page->profile_revision,
                'design' => $page->design_revision,
                'links' => $page->links_revision,
            ],
            'profile' => ['image_asset_key' => $keys['profile-image']],
            'design' => ['background_asset_key' => $keys['background']],
            'links' => ['items' => [['id' => $link->id, 'thumbnail_asset_key' => $keys['link-thumbnail']]]],
        ];
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $payload)
            ->assertOk();
        $this->assertSame($medium->path, $page->fresh()?->image_path);
        $this->assertSame($medium->path, $page->fresh()?->background_path);
        $this->assertSame('custom', $page->fresh()?->theme_config['background']);
        $this->getJson($base)->assertOk()->assertJsonPath('data.background_mime_type', 'image/webp');
        $this->assertSame($medium->path, $link->fresh()?->thumbnail_path);
        $this->assertModelExists($untouched);
        $this->assertSame(2, Media::query()->count());
        $page->refresh();
        $replace = fn (?string $image, ?string $background, ?string $thumbnail): array => [
            'revisions' => [
                'profile' => $page->profile_revision,
                'design' => $page->design_revision,
                'links' => $page->links_revision,
            ],
            'profile' => ['image_asset_key' => $image],
            'design' => ['background_asset_key' => $background],
            'links' => ['items' => [['id' => $link->id, 'thumbnail_asset_key' => $thumbnail]]],
        ];
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $replace(
                $replacementKeys['profile-image'],
                $replacementKeys['background'],
                $replacementKeys['link-thumbnail'],
            ))
            ->assertOk();
        $this->assertSame($replacement->path, $page->fresh()?->image_path);
        $this->assertSame($replacement->path, $page->fresh()?->background_path);
        $this->assertSame($replacement->path, $link->fresh()?->thumbnail_path);
        $page->refresh();
        $this->postJson($base.'/preview/render', [
            'revision' => 2,
            'page' => ['background_asset_key' => null],
        ])->assertOk();
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $replace(null, null, null))
            ->assertOk();
        $this->assertSame('gradient', $page->fresh()?->theme_config['background']);
        $this->assertNull($page->fresh()?->image_path);
        $this->assertNull($page->fresh()?->background_path);
        $this->assertNull($link->fresh()?->thumbnail_path);
        $payload['profile']['title'] = 'Unauthorized title';
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $payload)
            ->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 2,
            'page' => ['title' => 'Unauthorized'],
        ])->assertForbidden();
    }

    public function test_crop_is_an_independent_file_with_actual_bytes_and_can_be_reused_without_copy(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $original = $this->upload($owner, $page, 600, 400);
        $hash = hash_file('sha256', Storage::disk('local')->path($original->path));
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'write']);
        $base = "/api/v1/pages/{$page->slug}";
        $page->refresh();
        $key = $this
            ->actingAs($employee)
            ->postJson($base.'/temporary-assets/profile-image', ['file' => UploadedFile::fake()->image(
                'crop.png',
                400,
                400,
            )])
            ->assertOk()
            ->json('data.key');
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', [
                'revisions' => ['profile' => $page->profile_revision],
                'profile' => ['image_asset_key' => $key],
            ])
            ->assertOk();
        $crop = Media::query()->where('id', '!=', $original->id)->firstOrFail();
        $this->assertNotSame($crop->path, $original->path);
        $this->assertSame($hash, hash_file('sha256', Storage::disk('local')->path($original->path)));
        $this->assertSame(Storage::disk('local')->size($crop->path), $crop->bytes);
        $key = $this
            ->postJson($base.'/media-reservations', ['media_id' => $crop->id, 'kind' => 'background'])
            ->assertCreated()
            ->json('data.key');
        $page->refresh();
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', [
                'revisions' => ['design' => $page->design_revision],
                'design' => ['background_asset_key' => $key],
            ])
            ->assertOk();
        $this->assertSame($crop->path, $page->fresh()?->background_path);
        $this->assertSame(2, Media::query()->count());
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $original->bytes + $crop->bytes)
            ->assertJsonPath('data.quotas.storage_bytes.reserved', 0);
    }

    public function test_idempotent_replay_after_area_rights_revocation_keeps_media_only_response_redacted(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme_config' => ['background' => 'gradient', 'accent_color' => '#123456'],
        ]);
        $medium = $this->upload($owner, $page);
        Link::factory()->for($page)->create();
        $employee = User::factory()->employee($owner)->create();
        $grant = PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'media' => 'write',
            'profile' => 'write',
            'design' => 'read',
            'links' => 'read',
        ]);
        $base = "/api/v1/pages/{$page->slug}";
        $key = $this
            ->actingAs($employee)
            ->postJson($base.'/media-reservations', ['media_id' => $medium->id, 'kind' => 'profile-image'])
            ->assertCreated()
            ->json('data.key');
        $page->refresh();
        $payload = ['revisions' => ['profile' => $page->profile_revision], 'profile' => ['image_asset_key' => $key]];
        $idempotencyKey = (string) Str::ulid();
        $this
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->patchJson($base.'/content', $payload)
            ->assertOk()
            ->assertJsonPath('data.theme_config.accent_color', '#123456');
        $grant->update(['profile' => 'none', 'design' => 'none', 'links' => 'none']);
        $this
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->patchJson($base.'/content', $payload)
            ->assertOk()
            ->assertJsonMissingPath('data.bio')
            ->assertJsonMissingPath('data.theme_config.accent_color')
            ->assertJsonMissingPath('data.links.0.url');
    }

    public function test_explicit_background_mode_is_preserved_when_a_design_writer_also_assigns_media(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme' => 'humilis',
            'theme_config' => ['background' => 'custom'],
        ]);
        $medium = $this->upload($owner, $page);
        $page->update(['image_path' => $medium->path]);
        $base = "/api/v1/pages/{$page->slug}";
        foreach (['gradient', 'profile_pic'] as $mode) {
            $reservation = $this
                ->postJson($base.'/media-reservations', [
                    'media_id' => $medium->id,
                    'kind' => 'background',
                ])
                ->assertCreated()
                ->json('data');
            $preview = $this->postJson($base.'/preview/render', [
                'revision' => 1,
                'page' => ['background_asset_key' => $reservation['key'], 'theme_config' => ['background' => $mode]],
            ])->assertOk();
            $this->assertStringNotContainsString('src="'.$reservation['url'].'"', $preview->json('data.html'));
            if ($mode === 'profile_pic') {
                $this->assertStringContainsString('data-preview-background-media', $preview->json('data.html'));
            }
            $page->refresh();
            $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => ['design' => $page->design_revision],
                    'design' => [
                        'background_asset_key' => $reservation['key'],
                        'theme_config' => ['background' => $mode],
                    ],
                ])
                ->assertOk();
            $this->assertSame($mode, $page->fresh()?->theme_config['background']);
            $this->assertSame($medium->path, $page->fresh()?->background_path);
        }
    }

    public function test_filename_search_is_literal_unicode_case_insensitive_and_filters_before_pagination(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $hidden = Page::factory()->create(['owner_user_id' => $owner->id]);
        $medium = $this->upload($owner, $hidden);
        $medium->update(['display_name' => 'ÜBERBLICK_100%!\\camera.WEBP']);
        $video = Media::query()->create([
            'account_owner_id' => $owner->id,
            'mime_type' => 'video/mp4',
            'display_name' => 'Camera-video.mp4',
            'path' => 'video-search.mp4',
            'disk' => 'local',
            'bytes' => 10,
        ]);
        for ($index = 0; $index < 103; $index++) {
            Media::query()->create([
                'account_owner_id' => $owner->id,
                'mime_type' => 'image/png',
                'display_name' => 'unrelated-'.$index.'.png',
                'path' => 'filler-'.$index.'.png',
                'disk' => 'local',
                'bytes' => 10,
                'width' => 600,
                'height' => 600,
            ]);
        }
        $foreignOwner = User::factory()->owner()->create();
        Media::query()->create([
            'account_owner_id' => $foreignOwner->id,
            'mime_type' => 'image/png',
            'display_name' => $medium->display_name,
            'path' => 'foreign-search.png',
            'disk' => 'local',
            'bytes' => 10,
            'width' => 600,
            'height' => 600,
        ]);
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'read']);
        $this->actingAs($employee);
        foreach (['/api/v1/account/media', "/api/v1/pages/{$page->slug}/media?kind=profile-image"] as $endpoint) {
            $separator = str_contains($endpoint, '?') ? '&' : '?';
            foreach (['überblick', 'webp', '%', '_', '!', '\\', $medium->display_name] as $term) {
                $this
                    ->getJson($endpoint.$separator.http_build_query(['search' => $term]))
                    ->assertOk()
                    ->assertJsonPath('data.pagination.total', 1)
                    ->assertJsonPath('data.items.0.id', $medium->id)
                    ->assertJsonCount(0, 'data.items.0.usages');
            }
            $expected = str_contains($endpoint, 'kind=') ? 104 : 105;
            foreach (['', '   '] as $term) {
                $this
                    ->getJson($endpoint.$separator.http_build_query(['search' => $term]))
                    ->assertOk()
                    ->assertJsonPath('data.pagination.total', $expected);
            }
            $this->getJson(
                $endpoint.$separator.http_build_query(['search' => str_repeat('x', 256)]),
            )->assertUnprocessable();
            $this
                ->getJson($endpoint.$separator.http_build_query(['search' => 'unrelated', 'page' => 2]))
                ->assertOk()
                ->assertJsonPath('data.pagination.current_page', 2)
                ->assertJsonPath('data.pagination.total', 103);
        }
        $this
            ->getJson('/api/v1/account/media?category=background&search='.urlencode('überblick'))
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this
            ->getJson("/api/v1/pages/{$page->slug}/media?kind=profile-image&search=camera")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/account/media?search=camera')->assertOk()->assertJsonPath('data.pagination.total', 2);
    }
}
