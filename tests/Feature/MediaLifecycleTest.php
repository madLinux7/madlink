<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\MediaDeletionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class MediaLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const string SVG_POLICY = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox";

    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(User $owner, Page $page): Media
    {
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image(
                'photo.png',
                600,
                600,
            )])
            ->assertOk();

        return Media::query()->latest('id')->firstOrFail();
    }

    public function test_public_delivery_tracks_last_published_use_and_ranges_never_bypass_privacy(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => false]);
        $media = $this->upload($owner, $page);
        $url = '/media/'.$media->public_access_id;
        Storage::disk('public')->assertMissing($media->path);
        $this->get($url)->assertNotFound();
        $page->refresh()->update(['is_published' => true]);
        $this
            ->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('no-store', $this->get($url)->headers->get('Cache-Control'));
        $this->withHeader('Range', 'bytes=0-9')->get($url)->assertStatus(206)->assertHeader('Content-Length', '10');
        $other = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'image_path' => $media->path,
            'is_published' => true,
        ]);
        $page->update(['is_published' => false]);
        $this->get($url)->assertStatus(206);
        $other->update(['is_published' => false]);
        $this->get($url)->assertNotFound();
        $this->getJson("/api/v1/pages/{$page->slug}/media/{$media->id}/file")->assertStatus(206);
        $stranger = User::factory()->owner()->create();
        $this->actingAs($stranger)->getJson("/api/v1/pages/{$page->slug}/media/{$media->id}/file")->assertNotFound();
    }

    public function test_media_write_can_save_only_media_and_revision_conflicts_protect_drafts(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $employee = User::factory()->employee($owner)->create();
        $grant = PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'media' => 'write',
        ]);
        $base = "/api/v1/pages/{$page->slug}";
        $reservation = $this
            ->actingAs($employee)
            ->postJson($base.'/media-reservations', ['media_id' => $media->id, 'kind' => 'profile-image'])
            ->assertCreated()
            ->json('data.key');
        $page->refresh();
        $payload = [
            'revisions' => ['profile' => $page->profile_revision],
            'profile' => ['image_asset_key' => $reservation],
        ];
        $idempotencyKey = (string) Str::ulid();
        $this
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->patchJson($base.'/content', $payload)
            ->assertOk();
        $stale = $payload;
        $stale['profile']['image_asset_key'] = null;
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $stale)
            ->assertConflict();
        $stale['profile']['title'] = 'Unauthorized';
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', $stale)
            ->assertForbidden();

        $grant->update(['media' => 'read']);
        $this
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->patchJson($base.'/content', $payload)
            ->assertForbidden();
        $this->postJson($base.'/temporary-assets/profile-image', ['file' => UploadedFile::fake()->image(
            'x.png',
            600,
            600,
        )])->assertForbidden();
    }

    public function test_media_read_releases_but_neither_creates_nor_renews_reservations(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $employee = User::factory()->employee($owner)->create();
        $grant = PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'media' => 'write',
        ]);
        $base = "/api/v1/pages/{$page->slug}/media-reservations";
        $key = $this
            ->actingAs($employee)
            ->postJson($base, ['media_id' => $media->id, 'kind' => 'background'])
            ->assertCreated()
            ->json('data.key');

        $grant->update(['media' => 'read']);
        $this->postJson($base, ['media_id' => $media->id, 'kind' => 'background'])->assertForbidden();
        $this->patchJson($base.'/'.$key)->assertForbidden();
        $this->deleteJson($base.'/'.$key)->assertOk();
        $this->assertDatabaseMissing('temporary_assets', ['key' => $key]);
    }

    public function test_media_reader_sees_slots_but_cannot_assign_them_or_preview_media_keys(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $page->update(['background_path' => $media->path]);
        $link = Link::factory()->for($page)->create(['thumbnail_path' => $media->path]);
        $employee = User::factory()->employee($owner)->create();
        $grant = PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'media' => 'write',
        ]);
        $base = "/api/v1/pages/{$page->slug}";
        $this->actingAs($employee);
        $keys = [];
        foreach (['profile-image', 'background', 'link-thumbnail'] as $kind) {
            $keys[$kind] = $this
                ->postJson($base.'/media-reservations', ['media_id' => $media->id, 'kind' => $kind])
                ->assertCreated()
                ->json('data.key');
        }
        $grant->update(['media' => 'read']);
        $page->refresh();

        $this
            ->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.permissions.media.read', true)
            ->assertJsonPath('data.permissions.media.write', false)
            ->assertJsonPath('data.image_url', fn (mixed $url): bool => \is_string($url))
            ->assertJsonPath('data.background_url', fn (mixed $url): bool => \is_string($url))
            ->assertJsonPath('data.links.0.thumbnail_url', fn (mixed $url): bool => \is_string($url));
        $this->getJson('/api/v1/account/media')->assertOk()->assertJsonPath('data.items.0.id', $media->id);
        foreach ([
            'profile' => ['image_asset_key' => $keys['profile-image']],
            'design' => ['background_asset_key' => $keys['background']],
            'links' => ['items' => [['id' => $link->id, 'thumbnail_asset_key' => $keys['link-thumbnail']]]],
        ] as $domain => $input) {
            $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => [$domain => $page->{$domain.'_revision'}],
                    $domain => $input,
                ])
                ->assertForbidden();
        }
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'page' => ['image_asset_key' => $keys['profile-image']],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'page' => ['background_asset_key' => null],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'link_delta' => [
                'base_revision' => $page->links_revision,
                'patches' => [['id' => $link->id, 'thumbnail_asset_key' => $keys['link-thumbnail']]],
            ],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', ['revision' => 1])->assertOk();
        $this->assertSame($media->path, $page->fresh()?->image_path);
        $this->assertSame($media->path, $page->fresh()?->background_path);
        $this->assertSame($media->path, $link->fresh()?->thumbnail_path);
    }

    public function test_deletion_requires_all_page_rights_detects_changed_uses_and_preserves_quota_until_removal(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $other = Page::factory()->create(['owner_user_id' => $owner->id, 'image_path' => $media->path]);
        $employee = User::factory()->employee($owner)->create();
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'write']);
        $base = "/api/v1/pages/{$page->slug}/media";
        $this
            ->actingAs($employee)
            ->postJson($base.'/deletion-preview', ['ids' => [$media->id]])
            ->assertForbidden();
        $preview = $this
            ->actingAs($owner)
            ->postJson($base.'/deletion-preview', ['ids' => [$media->id]])
            ->assertOk()
            ->json('data.confirmation');
        $link = Link::factory()->for($other)->create(['thumbnail_path' => $media->path]);
        $this->deleteJson($base, ['ids' => [$media->id], 'confirmation' => $preview])->assertConflict();
        $preview = $this
            ->postJson($base.'/deletion-preview', ['ids' => [$media->id]])
            ->assertOk()
            ->json('data.confirmation');
        $disk = Storage::disk('local');
        $mock = Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->andReturnFalse();
        Storage::set('local', $mock);
        $this->deleteJson($base, ['ids' => [$media->id], 'confirmation' => $preview])->assertOk();
        $this->assertNull($page->refresh()->image_path);
        $this->assertNull($other->refresh()->image_path);
        $this->assertNull($link->refresh()->thumbnail_path);
        $this->assertSame($media->bytes, (int) Media::query()->sum('bytes'));
        Storage::set('local', $disk);
        app(MediaDeletionService::class)->sweep(100);
        Storage::disk('local')->assertMissing($media->path);
        $this->assertSame(0, (int) Media::query()->sum('bytes'));
    }

    public function test_open_draft_blocks_global_deletion_and_restore_keeps_original_file(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $base = "/api/v1/pages/{$page->slug}";
        $key = $this
            ->postJson($base.'/media-reservations', ['media_id' => $media->id, 'kind' => 'profile-image'])
            ->assertCreated()
            ->json('data.key');
        $preview = $this
            ->postJson($base.'/media/deletion-preview', ['ids' => [$media->id]])
            ->assertOk()
            ->json('data.confirmation');
        $this->deleteJson($base.'/media', ['ids' => [$media->id], 'confirmation' => $preview])->assertConflict();
        $this->deleteJson($base.'/media-reservations/'.$key)->assertOk();
        $this->assertSame($media->path, $page->refresh()->image_path);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_persisted_video_uses_video_markup_and_revocation_applies_to_range_requests(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $base = "/api/v1/pages/{$page->slug}";
        $key = $this
            ->actingAs($owner)
            ->postJson($base.'/temporary-assets/background', ['file' => new UploadedFile(
                base_path('tests/Fixtures/background.mp4'),
                'background.mp4',
                null,
                null,
                true,
            )])
            ->assertOk()
            ->json('data.key');
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', [
                'revisions' => ['design' => 0],
                'design' => ['background_asset_key' => $key, 'theme_config' => ['background' => 'custom']],
            ])
            ->assertOk();
        $media = Media::query()->firstOrFail();
        $url = '/media/'.$media->public_access_id;
        $this
            ->get('/'.$page->slug)
            ->assertOk()
            ->assertSee('<video', false)
            ->assertSee($url, false);
        $this
            ->withHeader('Range', 'bytes=0-15')
            ->get($url)
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4');
        $page->refresh()->update(['is_published' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_gifs_and_videos_have_no_duration_limit(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagegif($image);
        $gif = ob_get_clean();
        imagedestroy($image);
        $base = "/api/v1/pages/{$page->slug}/temporary-assets/background";
        $this
            ->actingAs($owner)
            ->postJson($base, ['file' => UploadedFile::fake()->createWithContent('animation.gif', $gif)])
            ->assertOk();
        $this->postJson($base, ['file' => new UploadedFile(
            base_path('tests/Fixtures/background.mp4'),
            'background.mp4',
            null,
            null,
            true,
        )])->assertOk();
    }

    public function test_media_removal_preserves_current_design_and_sets_gradient_fallback(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->upload($owner, $page);
        $page->refresh()->update([
            'theme_config' => [
                'background' => 'profile_pic',
                'computed_accent_color' => '#ffffff',
                'qr_code' => 'hide',
                'avatar' => ['width' => 240],
            ],
        ]);
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => $page->profile_revision],
                'profile' => ['image_asset_key' => null],
            ])
            ->assertOk();
        $config = $page->refresh()->theme_config;
        $this->assertSame('gradient', $config['background']);
        $this->assertSame('hide', $config['qr_code']);
        $this->assertArrayNotHasKey('computed_accent_color', $config);
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_profile_media_save_preserves_design_changed_during_promotion(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme_config' => ['background' => 'profile_pic'],
        ]);
        $base = "/api/v1/pages/{$page->slug}";
        $key = $this
            ->actingAs($owner)
            ->postJson($base.'/temporary-assets/profile-image', ['file' => UploadedFile::fake()->image(
                'new.png',
                600,
                600,
            )])
            ->assertOk()
            ->json('data.key');
        $event = 'eloquent.updated: '.TemporaryAsset::class;
        Event::listen($event, function (TemporaryAsset $asset) use (
            $page,
        ): void {
            if ($asset->key !== null && $asset->kind === 'profile-image' && $asset->wasChanged('media_id')) {
                $current = $page->fresh();
                $current->forceFill([
                    'theme_config' => ['background' => 'profile_pic', 'qr_code' => 'hide'],
                    'design_revision' => 7,
                ])->save();
            }
        });
        try {
            $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => ['profile' => 0],
                    'profile' => ['image_asset_key' => $key],
                ])
                ->assertOk();
        } finally {
            Event::forget($event);
        }
        $this->assertSame('hide', $page->refresh()->theme_config['qr_code']);
        $this->assertSame(8, $page->design_revision);
    }

    public function test_executable_and_spoofed_video_uploads_are_rejected_by_content(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => UploadedFile::fake()->createWithContent('video.mp4', '<?php echo 1;')->mimeType('video/mp4'),
            ])
            ->assertUnprocessable();
        $this->assertSame(0, Media::query()->count());
    }

    public function test_svg_media_is_served_with_the_sandbox_policy_on_every_media_route(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => true]);
        $media = Media::query()->create([
            'account_owner_id' => $owner->id,
            'disk' => 'local',
            'path' => 'uploads/'.$owner->id.'/'.(string) Str::ulid().'.svg',
            'display_name' => 'logo.svg',
            'mime_type' => 'image/svg+xml',
            'bytes' => \strlen(self::SVG),
        ]);
        $media->usages()->create(['page_id' => $page->id, 'kind' => 'link-thumbnail', 'slot' => 'a']);
        Storage::disk('local')->put($media->path, self::SVG);

        $this->assertSvgHeaders($this->get('/media/'.$media->public_access_id))->assertHeaderMissing('Set-Cookie');
        $this->actingAs($owner);
        $this->assertSvgHeaders($this->get("/api/v1/pages/{$page->slug}/media/{$media->id}/file"));
        $this->assertSvgHeaders($this->get("/api/v1/account/media/{$media->id}/file"));
    }

    public function test_the_public_media_route_answers_a_missing_id_without_a_cookie(): void
    {
        $this->get('/media/'.str_repeat('a', 64))->assertNotFound()->assertHeaderMissing('Set-Cookie');
    }

    public function test_an_uploaded_svg_background_is_served_sanitized_with_the_sandbox_policy(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => true]);
        $upload = fn (): UploadedFile => UploadedFile::fake()->createWithContent(
            'logo.svg',
            str_replace('<rect', '<script>alert(1)</script><rect', self::SVG),
        );
        $staged = $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", ['file' => $upload()])
            ->assertOk()
            ->json('data.url');
        $this->assertStringNotContainsString('<script', $this->assertSvgHeaders($this->get($staged))->streamedContent());
        $this->postJson("/api/v1/pages/{$page->slug}/images/background", ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => $upload()])->assertOk();
        $media = Media::query()->sole();

        foreach ([
            "/api/v1/pages/{$page->slug}/media/{$media->id}/file",
            "/api/v1/account/media/{$media->id}/file",
            '/media/'.$media->public_access_id,
        ] as $url) {
            $served = $this->assertSvgHeaders($this->get($url))->streamedContent();
            $this->assertStringContainsString('<rect', $served);
            $this->assertStringNotContainsString('<script', $served);
        }
        $this->get('/media/'.$media->public_access_id)->assertHeaderMissing('Set-Cookie');
    }

    private function assertSvgHeaders(TestResponse $response): TestResponse
    {
        return $response
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Security-Policy', self::SVG_POLICY)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
