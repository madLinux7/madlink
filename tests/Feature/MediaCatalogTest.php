<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\QuotaExceededException;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\AccountQuotaService;
use App\Services\MediaCatalogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class MediaCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_schema_includes_media_and_upload_reservations(): void
    {
        $this->assertTrue(Schema::hasTable('media'));
        $this->assertTrue(Schema::hasTable('media_usages'));
        $this->assertTrue(Schema::hasColumns('temporary_assets', ['account_owner_id', 'reserved_bytes', 'media_id']));
    }

    public function test_upload_reservations_share_the_account_byte_limit(): void
    {
        Storage::fake('local');
        $owner = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => 1024]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $url = "/api/v1/pages/{$page->slug}/temporary-assets/background";
        $image = UploadedFile::fake()->image('a.png', 10, 10);
        $this
            ->actingAs($owner)
            ->postJson($url, ['file' => UploadedFile::fake()->createWithContent('a.png', str_pad(
                file_get_contents($image->getPathname()),
                1024,
                \chr(0),
            ))])
            ->assertOk();
        $asset = TemporaryAsset::query()->firstOrFail();
        $actual = Storage::disk('local')->size($asset->path);
        $this->assertLessThan(1024, $actual);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $actual)
            ->assertJsonPath('data.quotas.storage_bytes.reserved', $actual)
            ->assertJsonPath('data.quotas.storage_bytes.permanent', 0);
        $this->postJson($url, [
            'file' => UploadedFile::fake()->createWithContent('b.mp4', 'b')->mimeType('video/mp4'),
        ])->assertUnprocessable();
    }

    public function test_reusing_a_library_file_reserves_no_bytes_and_survives_expiry(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image(
                'profile.png',
                600,
                600,
            )])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $this->getJson("/api/v1/pages/{$page->slug}/media")->assertOk()->assertJsonPath('data.items.0.id', $medium->id);
        $draft = $this->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
            'media_id' => $medium->id,
            'kind' => 'profile-image',
        ])->assertCreated();
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.reserved', 0);
        $asset = TemporaryAsset::query()->where('key', $draft->json('data.key'))->firstOrFail();
        $asset->update(['expires_at' => now()->subMinute()]);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        Storage::disk('local')->assertExists($medium->path);
        $this->assertModelExists($medium);
    }

    public function test_multiple_usages_profile_background_and_og_count_one_file_and_deletions_keep_it(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $page->refresh()->update(['theme_config' => ['background' => 'profile_pic'], 'og_image_path' => $medium->path]);
        $other = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'image_path' => $medium->path,
            'theme' => 'invalid-theme',
            'is_published' => false,
        ]);
        $link = Link::factory()->for($page)->create(['thumbnail_path' => $medium->path, 'is_visible' => false]);
        $this->assertSame(5, $medium->usages()->count());
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes);
        $this->deleteJson("/api/v1/pages/{$page->slug}/links/{$link->id}")->assertOk();
        $this->deleteJson("/api/v1/pages/{$page->slug}")->assertOk();
        $this->deleteJson("/api/v1/pages/{$other->slug}")->assertOk();
        $this->assertSame(0, $medium->usages()->count());
        Storage::disk('local')->assertExists($medium->path);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes);
    }

    public function test_cli_link_deletion_retains_catalog_file_and_storage_usage(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $link = Link::factory()->for($page)->create();
        $this
            ->actingAs($owner)
            ->postJson(
                "/api/v1/pages/{$page->slug}/images/link-thumbnail",
                ['revisions' => $page->fresh()?->revisions(), 'link_id' => $link->id, 'file' => UploadedFile::fake()->image('a.png', 400, 400)],
            )
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $this->artisan('links:clear', ['slug' => $page->slug, '--force' => true])->assertSuccessful();
        $this->assertModelMissing($link);
        $this->assertSame(0, $medium->usages()->count());
        Storage::disk('local')->assertExists($medium->path);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes);
    }

    public function test_employee_catalog_is_account_bound_and_uploader_deletion_preserves_media(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        PageAccess::create([
            'page_id' => $page->id,
            'user_id' => $employee->id,
            'profile' => 'write',
            'media' => 'write',
        ]);
        $this
            ->actingAs($employee)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $this->assertSame($owner->id, $medium->account_owner_id);
        $this->assertSame($employee->id, $medium->uploader_id);
        $this->getJson("/api/v1/pages/{$page->slug}/media")->assertOk()->assertJsonPath('data.items.0.id', $medium->id);
        $foreign = User::factory()->owner()->create();
        $foreignPage = Page::factory()->create(['owner_user_id' => $foreign->id]);
        $this->getJson("/api/v1/pages/{$foreignPage->slug}/media")->assertForbidden();
        $this->actingAs($foreign)->postJson("/api/v1/pages/{$foreignPage->slug}/media-reservations", [
            'media_id' => $medium->id,
            'kind' => 'profile-image',
        ])->assertUnprocessable();
        $employee->delete();
        $this->assertNull($medium->fresh()?->uploader_id);
        $this->assertSame($owner->id, $medium->fresh()?->account_owner_id);
    }

    public function test_promotion_and_repeated_save_convert_reservation_without_double_counting(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $key = $this
            ->actingAs($owner)
            ->postJson(
                "/api/v1/pages/{$page->slug}/temporary-assets/profile-image",
                ['file' => UploadedFile::fake()->image('a.png', 600, 600)],
            )
            ->assertOk()
            ->json('data.key');
        $operation = (string) Str::ulid();
        $payload = ['revisions' => ['profile' => 0], 'profile' => ['image_asset_key' => $key]];
        $this
            ->withHeader('Idempotency-Key', $operation)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $this
            ->withHeader('Idempotency-Key', $operation)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk();
        $this->assertDatabaseCount('media', 1);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes)
            ->assertJsonPath('data.quotas.storage_bytes.reserved', 0);
        $payload['profile']['title'] = 'conflict';
        $this
            ->withHeader('Idempotency-Key', $operation)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertConflict();
    }

    public function test_limit_reduction_preserves_existing_media_and_reuse_but_rejects_new_bytes(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        app(AccountQuotaService::class)->updateLimits($owner, ['storage_bytes' => ['mode' => 'custom', 'value' => 0]]);
        $draft = $this->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
            'media_id' => $medium->id,
            'kind' => 'profile-image',
        ])->assertCreated();
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 1],
                'profile' => ['image_asset_key' => $draft->json('data.key')],
            ])
            ->assertOk();
        $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/background", [
            'file' => UploadedFile::fake()->createWithContent('b.mp4', 'b')->mimeType('video/mp4'),
        ])->assertUnprocessable();
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes)
            ->assertJsonPath('data.quotas.storage_bytes.remaining', 0);
    }

    public function test_independent_uploads_create_independent_library_files(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        foreach ([600, 700] as $size) {
            $this
                ->actingAs($owner)
                ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image(
                    'crop.png',
                    $size,
                    $size,
                )])
                ->assertOk();
        }
        $this->assertDatabaseCount('media', 2);
        $all = Media::all();
        $this->assertNotSame($all[0]->path, $all[1]->path);
        $this->assertSame(0, $all[0]->usages()->count());
        Storage::disk('local')->assertExists($all[0]->path);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $all->sum('bytes'));
    }

    public function test_failed_processing_releases_reservation_and_preserves_previous_usage(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $old = $page->fresh()?->image_path;
        $this->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image(
            'a.png',
            600,
            400,
        )])->assertUnprocessable();
        $this->assertSame($old, $page->fresh()?->image_path);
        $this->assertDatabaseCount('media', 1);
        $this->assertDatabaseCount('temporary_assets', 0);
    }

    public function test_failed_write_rolls_back_and_failed_delete_keeps_reserved_bytes(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $disk = Storage::disk('local');
        $mock = Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('put')->once()->andReturnFalse();
        Storage::set('local', $mock);
        $this
            ->actingAs($owner)
            ->postJson(
                "/api/v1/pages/{$page->slug}/temporary-assets/background",
                ['file' => UploadedFile::fake()->image('a.png', 10, 10)],
            )
            ->assertInternalServerError();
        $this->assertDatabaseCount('temporary_assets', 0);
        Storage::set('local', $disk);
        $draft = $this->postJson(
            "/api/v1/pages/{$page->slug}/temporary-assets/background",
            ['file' => UploadedFile::fake()->image('b.png', 10, 10)],
        )->assertOk();
        $asset = TemporaryAsset::query()->where('key', $draft->json('data.key'))->firstOrFail();
        $asset->update(['expires_at' => now()->subMinute()]);
        $mock = Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->andReturnFalse();
        Storage::set('local', $mock);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this->assertModelExists($asset);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.reserved', $asset->reserved_bytes);
        Storage::set('local', $disk);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.reserved', 0);
    }

    public function test_remote_and_import_are_rejected_before_media_download_when_storage_is_full(): void
    {
        Storage::fake('local');
        $owner = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => 0]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Http::fake();
        $this->actingAs($owner)->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image/remote", [
            'url' => 'https://example.com/image.png',
        ])->assertUnprocessable()->assertJsonPath('errors.quota.quota', 'storage_bytes');
        $this
            ->postJson("/api/v1/pages/{$page->slug}/links/import", [
                'links' => [[
                    'title' => 'Remote',
                    'url' => 'https://example.com',
                    'thumbnail_url' => 'https://example.com/image.png',
                ]],
                'import_thumbnails' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'storage_bytes');
        $this->assertDatabaseCount('links', 0);
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('temporary_assets', 0);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://example.com/image.png');
    }

    public function test_revoking_media_rights_blocks_draft_access_and_save(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/profile-image", ['revisions' => ['profile' => $page->fresh()?->profile_revision], 'file' => UploadedFile::fake()->image('a.png', 600, 600)])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $grant = PageAccess::create([
            'page_id' => $page->id,
            'user_id' => $employee->id,
            'profile' => 'write',
            'media' => 'write',
        ]);
        $draft = $this->actingAs($employee)->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
            'media_id' => $medium->id,
            'kind' => 'profile-image',
        ])->assertCreated()->json('data');
        $grant->update(['media' => 'none']);
        $this->get($draft['url'])->assertNotFound();
        $this->patchJson("/api/v1/pages/{$page->slug}/media-reservations/{$draft['key']}")->assertForbidden();
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 1],
                'profile' => ['image_asset_key' => $draft['key']],
            ])
            ->assertForbidden();
        $this->assertSame(1, $page->fresh()?->profile_revision);
    }

    public function test_profile_reuse_rejects_rectangular_and_undersized_media(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        foreach ([[600, 400], [10, 10]] as [$width, $height]) {
            $this
                ->actingAs($owner)
                ->postJson("/api/v1/pages/{$page->slug}/images/background", ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->image(
                    'a.png',
                    $width,
                    $height,
                )])
                ->assertOk();
            $medium = Media::query()->orderByDesc('id')->firstOrFail();
            $this->postJson("/api/v1/pages/{$page->slug}/media-reservations", [
                'media_id' => $medium->id,
                'kind' => 'profile-image',
            ])->assertUnprocessable();
        }
    }

    public function test_sweep_rechecks_expiration_after_a_concurrent_renewal(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $catalog = app(MediaCatalogService::class);
        $asset = $catalog->reserve($page, $owner, 'background', 5);
        Storage::disk('local')->put($asset->path, 'bytes');
        $stale = clone $asset;
        $stale->expires_at = now()->subMinute();
        $catalog->renew($asset);
        $this->assertFalse($catalog->release($stale, onlyExpired: true));
        $this->assertModelExists($asset);
        Storage::disk('local')->assertExists($asset->path);
    }

    public function test_partial_write_and_failed_cleanup_keep_one_counted_record(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $link = Link::factory()->for($page)->create();
        $disk = Storage::disk('local');
        $mock = Mockery::mock($disk)->makePartial();
        $mock
            ->shouldReceive('put')
            ->once()
            ->andReturnUsing(function (string $path) use ($disk): bool {
                $disk->put($path, 'partial');

                return false;
            });
        $mock->shouldReceive('delete')->andReturnFalse();
        Storage::set('local', $mock);
        $file = UploadedFile::fake()->image('a.png', 600, 600);
        $this
            ->actingAs($owner)
            ->postJson("/api/v1/pages/{$page->slug}/images/link-thumbnail", ['revisions' => $page->fresh()?->revisions(), 'link_id' => $link->id, 'file' => $file])
            ->assertInternalServerError();
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('temporary_assets', 1);
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.reserved', $file->getSize());
        Storage::set('local', $disk);
        $this->travel(2)->days();
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.usage', 0);
    }

    public function test_failed_source_cleanup_preserves_a_counted_cleanup_record_after_promotion(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $key = $this
            ->actingAs($owner)
            ->postJson(
                "/api/v1/pages/{$page->slug}/temporary-assets/profile-image",
                ['file' => UploadedFile::fake()->image('a.png', 600, 600)],
            )
            ->assertOk()
            ->json('data.key');
        $asset = TemporaryAsset::query()->where('key', $key)->firstOrFail();
        $source = $asset->path;
        $disk = Storage::disk('local');
        $mock = Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->andReturnFalse();
        Storage::set('local', $mock);
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['profile' => 0],
                'profile' => ['image_asset_key' => $key],
            ])
            ->assertOk();
        $medium = Media::query()->firstOrFail();
        $this->assertSame($medium->path, $page->fresh()?->image_path);
        $this->assertDatabaseCount('temporary_assets', 1);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.reserved', $asset->reserved_bytes);
        Storage::set('local', $disk);
        Storage::disk('local')->assertExists($source);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        Storage::disk('local')->assertMissing($source);
        Storage::disk('local')->assertExists($medium->path);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', $medium->bytes);
    }

    public function test_database_promotion_failure_keeps_original_source_and_reservation_retryable(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $catalog = app(MediaCatalogService::class);
        $asset = $catalog->reserve($page, $owner, 'background', 10);
        Storage::disk('local')->put($asset->path, str_repeat('x', 10));
        $event = 'eloquent.updating: '.TemporaryAsset::class;
        Event::listen($event, function (TemporaryAsset $updating): void {
            if ($updating->media_id !== null) {
                throw new RuntimeException('Simulated database update failure');
            }
        });
        try {
            $catalog->store(
                $page,
                $owner,
                'processed',
                function (): string {
                    Storage::disk('local')->put('uploads/processed', str_repeat('y', 10));

                    return 'uploads/processed';
                },
                $asset,
                'uploads/processed',
                (string) Str::ulid(),
            );
            $this->fail('The simulated database failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated database update failure', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('temporary_assets', 1);
        $this->assertNull($asset->fresh()?->media_id);
        Storage::disk('local')->assertExists($asset->fresh()?->path);
        Storage::disk('local')->assertMissing('uploads/processed');
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.reserved', 10);
    }

    public function test_post_commit_cleanup_database_failure_never_removes_committed_medium(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $catalog = app(MediaCatalogService::class);
        $asset = $catalog->reserve($page, $owner, 'background', 10);
        Storage::disk('local')->put($asset->path, str_repeat('x', 10));
        $event = 'eloquent.deleting: '.TemporaryAsset::class;
        Event::listen($event, function (TemporaryAsset $deleting): void {
            if ($deleting->kind === 'cleanup') {
                throw new RuntimeException('Simulated cleanup row deletion failure');
            }
        });
        try {
            $path = $catalog->store(
                $page,
                $owner,
                'processed',
                function (): string {
                    Storage::disk('local')->put('uploads/processed', str_repeat('y', 10));

                    return 'uploads/processed';
                },
                $asset,
                'uploads/processed',
                (string) Str::ulid(),
            );
        } finally {
            Event::forget($event);
        }
        $this->assertSame('uploads/processed', $path);
        $this->assertDatabaseCount('media', 1);
        $this->assertDatabaseCount('temporary_assets', 2);
        Storage::disk('local')->assertExists($path);
        $this->assertNotNull($asset->fresh()?->media_id);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this->assertDatabaseCount('temporary_assets', 1);
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', 10);
    }

    public function test_stale_parallel_promotion_reuses_committed_medium_and_only_cleans_its_own_output(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $catalog = app(MediaCatalogService::class);
        $asset = $catalog->reserve($page, $owner, 'background', 10);
        Storage::disk('local')->put($asset->path, str_repeat('x', 10));
        $stale = $asset->fresh();
        $write = function (string $path): string {
            Storage::disk('local')->put($path, str_repeat('y', 10));

            return $path;
        };
        $first = $catalog->store(
            $page,
            $owner,
            'first',
            fn (): string => $write('uploads/first'),
            $asset,
            'uploads/first',
            (string) Str::ulid(),
        );
        $second = $catalog->store(
            $page,
            $owner,
            'second',
            fn (): string => $write('uploads/second'),
            $stale,
            'uploads/second',
            (string) Str::ulid(),
        );
        $this->assertSame($first, $second);
        $this->assertDatabaseCount('media', 1);
        $this->assertDatabaseCount('temporary_assets', 1);
        Storage::disk('local')->assertExists($first);
        Storage::disk('local')->assertMissing('uploads/second');
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.usage', 10);
    }

    public function test_a_sanitized_svg_larger_than_the_remaining_bytes_is_refused_with_the_quota_error(): void
    {
        Storage::fake('local');
        // The sanitizer writes this 251-byte icon back as 299 bytes.
        $icon = file_get_contents(base_path('tests/Fixtures/svg/icon-viewbox.svg'));
        $owner = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => \strlen($icon)]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $base = "/api/v1/pages/{$page->slug}";
        $this
            ->actingAs($owner)
            ->postJson($base.'/temporary-assets/background', [
                'file' => UploadedFile::fake()->createWithContent('icon.svg', $icon),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'storage_bytes');
        $this
            ->postJson($base.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->createWithContent('icon.svg', $icon)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'storage_bytes');
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('temporary_assets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.storage_bytes.usage', 0);
    }

    public function test_a_registered_svg_keeps_its_sanitized_type_and_no_pixel_dimensions(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        // finfo and getimagesize both read this export differently: a leading comment and physical units.
        Storage::disk('local')->put('a.svg', '<!-- export --><svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm"/>');
        $catalog = app(MediaCatalogService::class);

        $medium = $catalog->register($owner->id, 'local', 'a.svg', svg: true);

        $this->assertSame(['image/svg+xml', null, null], [$medium->mime_type, $medium->width, $medium->height]);
    }

    public function test_processed_size_is_checked_against_exact_remaining_bytes(): void
    {
        Storage::fake('local');
        $owner = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => 10]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $catalog = app(MediaCatalogService::class);
        $asset = $catalog->reserve($page, $owner, 'background', 10);
        Storage::disk('local')->put($asset->path, str_repeat('x', 10));
        try {
            $catalog->store(
                $page,
                $owner,
                'processed',
                function (): string {
                    Storage::disk('local')->put('uploads/processed', str_repeat('y', 11));

                    return 'uploads/processed';
                },
                $asset,
                'uploads/processed',
                (string) Str::ulid(),
            );
            $this->fail('One byte over the final limit must fail.');
        } catch (QuotaExceededException $exception) {
            $this->assertSame(1, $exception->increase);
        }
        $this->assertDatabaseCount('media', 0);
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.reserved', 10);
        Storage::disk('local')->assertMissing('uploads/processed');
        Storage::disk('local')->assertExists($asset->path);
    }
}
