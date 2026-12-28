<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\TemporaryAssetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TemporaryAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_favicon_is_reused_and_its_sliding_expiry_is_renewed(): void
    {
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('icon', 200, [
            'Content-Type' => 'image/png',
        ])]);
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();

        $first = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", [
            'url' => 'https://example.com/path',
        ])->assertOk();

        $key = $first->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $asset->update(['expires_at' => now()->subMinute()]);

        $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", [
            'url' => 'https://example.com/other',
        ])->assertOk()->assertJsonPath('data.key', $key);

        Http::assertSentCount(1);
        $this->assertTrue($asset->fresh()?->expires_at->isFuture());
        Storage::disk('public')->assertExists('tmp/favicons/example.com.ico');
    }

    public function test_a_favicon_that_cannot_be_stored_is_not_staged(): void
    {
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('icon', 200, [
            'Content-Type' => 'image/png',
        ])]);
        $this->failPublicWrites();
        $page = Page::factory()->create();

        $this->actingAs(User::factory()->superadmin()->create())
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", ['url' => 'https://example.com/path'])
            ->assertUnprocessable();

        Storage::disk('public')->assertMissing('tmp/favicons/example.com.ico');
        $this->assertSame(0, TemporaryAsset::query()->count());
    }

    /** Writes to the public disk fail the way a full volume does: an empty file is left behind. */
    private function failPublicWrites(): void
    {
        $disk = Storage::disk('public');
        $failing = Mockery::mock($disk);
        $failing->shouldReceive('put')->andReturnUsing(function (string $path) use ($disk): bool {
            $disk->put($path, '');

            return false;
        });
        Storage::set('public', $failing);
    }

    public function test_a_url_without_a_valid_host_stages_no_favicon(): void
    {
        Http::fake();
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();

        $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", [
            'url' => 'https://attacker.example&domain=x\\..\\github.com/',
        ])->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles('tmp/favicons'));
        $this->assertSame([], Storage::disk('public')->allFiles('uploads/favicons'));
        $this->assertSame(0, TemporaryAsset::query()->count());
    }

    public function test_a_content_save_with_a_link_without_a_valid_host_saves_it_without_favicon(): void
    {
        Http::fake();
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create(['url' => 'https://example.com/', 'favicon_path' => null, 'sort_order' => 0]);

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['links' => 0],
                'links' => ['items' => [[
                    'id' => $link->id,
                    'title' => $link->title,
                    'url' => 'http://localhost/',
                    'is_visible' => true,
                ]]],
            ])
            ->assertOk();

        $this->assertSame('http://localhost/', $link->fresh()?->url);
        $this->assertNull($link->fresh()?->favicon_path);
        Http::assertNothingSent();
    }

    public function test_an_existing_favicon_is_reused(): void
    {
        Storage::fake('public');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create([
            'url' => 'https://www.instagram.com/mad__linux',
            'favicon_path' => 'uploads/favicons/www.instagram.com.ico',
            'sort_order' => 0,
        ]);
        $hostnamePath = 'uploads/favicons/www.instagram.com.ico';
        Storage::disk('public')->put($hostnamePath, 'instagram-icon');

        $staged = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", [
            'url' => $link->url,
        ])->assertOk()->assertJsonPath('data.persistent', true);

        Storage::disk('public')->assertExists($hostnamePath);

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['links' => 0],
                    'links' => [
                        'items' => [[
                            'id' => $link->id,
                            'title' => $link->title,
                            'url' => $link->url,
                            'favicon_key' => $staged->json('data.key'),
                            'is_visible' => true,
                        ]],
                    ],
                ],
            )
            ->assertOk();

        $this->assertSame($hostnamePath, $link->fresh()?->favicon_path);
    }

    public function test_a_new_staged_favicon_is_promoted_to_its_hostname_filename(): void
    {
        Storage::fake('public');
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('new-icon', 200, [
            'Content-Type' => 'image/png',
        ])]);
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $link = Link::factory()->for($page)->create([
            'url' => 'https://example.com/new',
            'favicon_path' => null,
            'sort_order' => 0,
        ]);
        $hostnamePath = 'uploads/favicons/example.com.ico';

        $staged = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/favicon", [
            'url' => $link->url,
        ])->assertOk()->assertJsonPath('data.persistent', false);

        Storage::disk('public')->assertExists('tmp/favicons/example.com.ico');

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                [
                    'revisions' => ['links' => 0],
                    'links' => [
                        'items' => [[
                            'id' => $link->id,
                            'title' => $link->title,
                            'url' => $link->url,
                            'favicon_key' => $staged->json('data.key'),
                            'is_visible' => true,
                        ]],
                    ],
                ],
            )
            ->assertOk();

        $this->assertSame($hostnamePath, $link->fresh()?->favicon_path);
        Storage::disk('public')->assertExists($hostnamePath);
    }

    public function test_the_sweep_only_deletes_expired_files(): void
    {
        $expired = TemporaryAsset::query()->create([
            'kind' => 'future-cache',
            'disk' => 'public',
            'path' => 'tmp/future-cache/expired',
            'key' => 'expired',
            'is_public' => true,
            'expires_at' => now()->subMinute(),
        ]);
        $live = TemporaryAsset::query()->create([
            'kind' => 'future-cache',
            'disk' => 'public',
            'path' => 'tmp/future-cache/live',
            'key' => 'live',
            'is_public' => true,
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('public')->put($expired->path, 'old');
        Storage::disk('public')->put($live->path, 'new');

        $this->artisan('temporary-assets:sweep')->assertSuccessful();

        Storage::disk('public')->assertMissing($expired->path);
        Storage::disk('public')->assertExists($live->path);
        $this->assertDatabaseMissing('temporary_assets', ['id' => $expired->id]);
        $this->assertDatabaseHas('temporary_assets', ['id' => $live->id]);
    }

    public function test_private_media_is_staged_previewed_and_promoted_only_by_page_save(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['image_path' => null]);

        $staged = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.png', 600, 600),
            ])
            ->assertOk();

        $key = $staged->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        Storage::disk('local')->assertExists($asset->path);
        $this->assertNull($page->fresh()?->image_path);

        $this->get($staged->json('data.url'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]],
            )
            ->assertOk();

        $path = $page->fresh()?->image_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('local')->assertMissing($asset->path);
        $this->assertDatabaseMissing('temporary_assets', ['id' => $asset->id]);
    }

    public function test_a_staged_og_image_is_saved_listed_rendered_and_detached_without_deleting_the_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['image_path' => null, 'og_image_path' => null, 'is_published' => true]);

        $key = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/og-image", [
                'file' => UploadedFile::fake()->image('share.png', 1200, 630),
            ])
            ->assertOk()
            ->json('data.key');

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['og_image_asset_key' => $key]],
            )
            ->assertOk()
            ->assertJsonPath('data.og_image_url', fn (?string $url): bool => $url !== null);

        $path = $page->fresh()?->og_image_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        $medium = Media::query()->where('path', $path)->firstOrFail();
        $this
            ->getJson("/api/v1/pages/{$page->slug}/media")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $medium->id)
            ->assertJsonPath('data.items.0.category', 'og-image');
        $this->assertStringContainsString(
            '<meta property="og:image" content="'.route('media.public', $medium->public_access_id).'">',
            $this->get("/{$page->slug}")->assertOk()->getContent(),
        );

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 1], 'profile' => ['og_image_asset_key' => null]],
            )
            ->assertOk()
            ->assertJsonPath('data.og_image_url', null);

        $this->assertNull($page->fresh()?->og_image_path);
        $this->assertModelExists($medium);
        Storage::disk('local')->assertExists($path);
        $this->getJson("/api/v1/pages/{$page->slug}/media")->assertOk()->assertJsonPath('data.items.0.unused', true);
    }

    public function test_an_og_image_falls_back_to_the_profile_image_on_the_public_page(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['image_path' => null, 'og_image_path' => null, 'is_published' => true]);
        $key = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.png', 600, 600),
            ])
            ->json('data.key');
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]],
            )
            ->assertOk();
        $medium = Media::query()->where('path', $page->fresh()?->image_path)->firstOrFail();

        $this->assertStringContainsString(
            '<meta property="og:image" content="'.route('media.public', $medium->public_access_id).'">',
            $this->get("/{$page->slug}")->assertOk()->getContent(),
        );
    }

    public function test_an_og_image_key_must_be_staged_for_the_og_image_kind(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['og_image_path' => null]);
        $key = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.png', 600, 600),
            ])
            ->json('data.key');

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['og_image_asset_key' => $key]],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile.og_image_asset_key', 'errors');

        $this->assertNull($page->fresh()?->og_image_path);
    }

    public function test_an_og_image_reservation_can_be_created_renewed_and_released(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $medium = Media::query()->firstOrFail();

        $this->getJson("/api/v1/pages/{$page->slug}/media?kind=og-image")->assertOk()->assertJsonPath('data.items.0.id', $medium->id);
        $key = $this->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
            'media_id' => $medium->id,
            'kind' => 'og-image',
        ])->assertCreated()->json('data.key');
        $this->patchJson("/api/v1/pages/{$page->slug}/media-reservations/{$key}")->assertOk();
        $this->deleteJson("/api/v1/pages/{$page->slug}/media-reservations/{$key}")->assertOk();

        $this->assertDatabaseMissing('temporary_assets', ['key' => $key]);
    }

    public function test_a_staged_media_cannot_be_promoted_after_media_write_is_revoked(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'image_path' => null]);
        $grant = PageAccess::query()->create([
            'page_id' => $page->id,
            'user_id' => $employee->id,
            'profile' => 'write',
            'media' => 'write',
        ]);
        $mediaId = $this->persistentMedia($owner, $page)->id;
        $key = $this
            ->actingAs($employee)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.png', 600, 600),
            ])
            ->json('data.key');
        $reservation = $this
            ->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
                'media_id' => $mediaId,
                'kind' => 'background',
            ])
            ->json('data.key');
        $grant->update(['media' => 'read']);

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]],
            )
            ->assertForbidden();
        // The request layer already rejects the key; the service guard is proven by a direct call.
        try {
            app(TemporaryAssetService::class)->promoteMedia($page, $employee->fresh(), $key, 'profile-image', $page->id);
            $this->fail('promoteMedia accepted a user without media write.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('media', 1);
        }

        $this->deleteJson("/api/v1/pages/{$page->slug}/media-reservations/{$reservation}")->assertOk();
        $this->assertDatabaseMissing('temporary_assets', ['key' => $reservation]);
        $this->travel(2)->days();
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this->assertDatabaseMissing('temporary_assets', ['key' => $key]);
    }

    private function persistentMedia(User $owner, Page $page): Media
    {
        $key = $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('existing.png', 600, 600),
            ])
            ->json('data.key');
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]])
            ->assertOk();

        return Media::query()->firstOrFail();
    }

    public function test_detaching_an_og_image_needs_profile_write_but_attaching_one_needs_media_access(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'og_image_path' => null]);
        $key = $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/og-image", [
                'file' => UploadedFile::fake()->image('share.png', 1200, 630),
            ])
            ->json('data.key');
        PageAccess::query()->create([
            'page_id' => $page->id,
            'user_id' => $employee->id,
            'profile' => 'write',
            'media' => 'none',
        ]);

        $this
            ->actingAs($employee)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['og_image_asset_key' => $key]],
            )
            ->assertForbidden();
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['seo_title' => null, 'og_image_asset_key' => null]],
            )
            ->assertOk();
    }

    public function test_a_staged_background_uses_a_mime_derived_extension_and_is_served_as_media(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $file = $this->gifFileWithAppendedHtml();
        $temporaryPath = $file->getPathname();

        $staged = $this->actingAs($user)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
            'file' => $file,
        ])->assertOk()->assertJsonPath('data.mime_type', 'image/gif');

        $asset = TemporaryAsset::query()->where('key', $staged->json('data.key'))->firstOrFail();
        $this->assertStringEndsWith('.gif', $asset->path);
        $this->assertStringNotContainsString('.html', $asset->path);
        $this
            ->get($staged->json('data.url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        if (file_exists($temporaryPath)) {
            unlink($temporaryPath);
        }
    }

    public function test_a_staged_svg_is_served_with_the_sandbox_policy(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $asset = TemporaryAsset::query()->create([
            'user_id' => $user->id,
            'page_id' => $page->id,
            'kind' => 'link-thumbnail',
            'disk' => 'local',
            'path' => 'tmp/link-thumbnail/logo.svg',
            'key' => (string) Str::ulid(),
            'mime_type' => 'image/svg+xml',
            'is_public' => false,
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($asset->path, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');

        $this
            ->actingAs($user)
            ->get("/api/v1/pages/{$page->slug}/temporary-assets/{$asset->key}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_sweep_removes_the_raw_download_of_a_killed_request(): void
    {
        Storage::fake('local');
        $page = Page::factory()->create();
        TemporaryAsset::query()->create([
            'account_owner_id' => $page->owner_user_id, 'page_id' => $page->id, 'kind' => 'background', 'key' => 'killed',
            'disk' => 'local', 'path' => 'tmp/background/killed.webp', 'expires_at' => now()->subMinute(),
        ]);
        Storage::disk('local')->put('tmp/background/killed', 'raw');

        $this->artisan('temporary-assets:sweep')->assertSuccessful();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseEmpty('temporary_assets');
    }

    public function test_a_page_save_promotes_a_staged_svg_to_a_medium_without_pixel_dimensions(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $link = Link::factory()->for($page)->create();
        $base = "/api/v1/pages/{$page->slug}";
        $stage = fn (string $kind, string $fixture): string => $this
            ->actingAs($owner)
            ->postJson($base."/temporary-assets/{$kind}", ['file' => UploadedFile::fake()->createWithContent(
                $fixture,
                file_get_contents(base_path('tests/Fixtures/svg/'.$fixture)),
            )])
            ->assertOk()
            ->json('data.key');
        // PHP would read the width `210mm` of this export as 210 pixels.
        $thumbnail = $stage('link-thumbnail', 'inkscape.svg');
        $background = $stage('background', 'icon-viewbox.svg');

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($base.'/content', [
                'revisions' => ['design' => 0, 'links' => 0],
                'design' => ['background_asset_key' => $background],
                'links' => ['items' => [[
                    'id' => $link->id,
                    'title' => $link->title,
                    'url' => $link->url,
                    'thumbnail_asset_key' => $thumbnail,
                ]]],
            ])
            ->assertOk()
            ->assertJsonPath('data.background_mime_type', 'image/svg+xml');

        $paths = [$link->fresh()?->thumbnail_path, $page->fresh()?->background_path];
        $this->assertEqualsCanonicalizing($paths, Storage::disk('local')->allFiles());
        foreach ($paths as $path) {
            $this->assertStringEndsWith('.svg', $path);
            $medium = Media::query()->where('path', $path)->firstOrFail();
            $this->assertSame(
                ['image/svg+xml', null, null, Storage::disk('local')->size($path)],
                [$medium->mime_type, $medium->width, $medium->height, $medium->bytes],
            );
        }
        $this->assertSame(0, TemporaryAsset::query()->count());
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', (int) Media::query()->sum('bytes'))
            ->assertJsonPath('data.quotas.storage_bytes.reserved', 0);
    }

    public function test_a_staged_svg_share_image_is_converted_to_webp_for_link_previews(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['image_path' => null, 'og_image_path' => null, 'is_published' => true]);

        $staged = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/og-image", [
                'file' => UploadedFile::fake()->createWithContent(
                    'logo.svg',
                    file_get_contents(base_path('tests/Fixtures/svg/illustrator.svg')),
                ),
            ])
            ->assertOk()
            ->assertJsonPath('data.mime_type', 'image/webp')
            ->json('data');
        $asset = TemporaryAsset::query()->where('key', $staged['key'])->firstOrFail();
        $size = getimagesize(Storage::disk('local')->path($asset->path));
        $this->assertSame([2048, 1365, 'image/webp'], [$size[0], $size[1], $size['mime']]);
        $this->assertSame([$asset->path], Storage::disk('local')->allFiles());

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$page->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['og_image_asset_key' => $staged['key']]],
            )
            ->assertOk();

        $path = $page->fresh()?->og_image_path;
        $this->assertStringEndsWith('.webp', (string) $path);
        $medium = Media::query()->where('path', $path)->firstOrFail();
        $this->assertSame('image/webp', $medium->mime_type);
        $public = route('media.public', $medium->public_access_id);
        $this->assertStringContainsString(
            '<meta property="og:image" content="'.$public.'">',
            $this->get("/{$page->slug}")->assertOk()->getContent(),
        );
        $this->get($public)->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_private_media_cannot_be_used_by_another_page_or_user(): void
    {
        Storage::fake('local');
        $owner = User::factory()->superadmin()->create();
        $otherUser = User::factory()->create();
        $sourcePage = Page::factory()->create();
        $otherPage = Page::factory()->create();
        PageAccess::query()->create([
            'user_id' => $otherUser->id,
            'page_id' => $sourcePage->id,
            'profile' => 'write',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
        ]);

        $key = $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$sourcePage->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.png', 600, 600),
            ])
            ->assertOk()
            ->json('data.key');

        $this->postJson("/api/v1/pages/{$otherPage->slug}/preview/render", [
            'revision' => 1,
            'page' => ['image_asset_key' => $key],
        ])->assertUnprocessable();

        $this
            ->actingAs($otherUser)
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson(
                "/api/v1/pages/{$sourcePage->slug}/content",
                ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]],
            )
            ->assertForbidden();

        $this->assertNull($sourcePage->fresh()?->image_path);
        $this->assertNull($otherPage->fresh()?->image_path);
    }

    public function test_a_staged_video_background_renders_as_video_in_the_canonical_preview(): void
    {
        Storage::fake('local');
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create();

        $staged = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
                'file' => new UploadedFile(
                    base_path('tests/Fixtures/background.mp4'),
                    'background.mp4',
                    null,
                    null,
                    true,
                ),
            ])
            ->assertOk()
            ->assertJsonPath('data.mime_type', 'video/mp4');

        $response = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
            'page' => [
                'background_asset_key' => $staged->json('data.key'),
                'theme_config' => ['background' => 'custom'],
            ],
        ])->assertOk();

        $this->assertStringContainsString('<video data-preview-background-media', $response->json('data.html'));
    }

    private function gifFileWithAppendedHtml(): UploadedFile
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

        return new UploadedFile($temporaryPath, 'background.html', 'image/gif', null, true);
    }
}
