<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\ScrapePlatform;
use App\Models\Page;
use App\Models\User;
use App\Services\ImageService;
use App\Services\RemoteAddressResolver;
use App\Services\Scraper\HeadlessFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RemoteFetchSecurityTest extends TestCase
{
    public function test_platform_detection_rejects_userinfo_and_hostname_prefix_spoofing(): void
    {
        foreach ([
            'https://linktr.ee@127.0.0.1/',
            'https://linktr.ee.attacker.example/',
            'https://beacons.ai@localhost/',
        ] as $url) {
            $this->assertNull(ScrapePlatform::fromUrl($url));
        }
        $this->assertSame(ScrapePlatform::Linktree, ScrapePlatform::fromUrl('https://LINKTR.EE/profile'));
    }

    public function test_profile_import_does_not_request_loopback(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $page = $this->authenticatedPage();
        try {
            app(ImageService::class)->storeProfileImageFromUrl('http://127.0.0.1/private', $page->id);
            $this->fail('Private media must be rejected.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('temporary_assets', 0);
        }

        Http::assertNothingSent();
    }

    public function test_profile_import_preserves_the_page_when_the_picture_is_private(): void
    {
        $page = $this->authenticatedPage();
        Http::fake();
        $this->postJson("/api/v1/pages/{$page->slug}/setup-import", [
            'import_picture' => true,
            'import_name' => true,
            'profile' => ['picture_url' => 'http://127.0.0.1/private', 'name' => 'Imported name'],
        ])->assertUnprocessable();
        $this->assertNotSame('Imported name', $page->fresh()?->title);
        $this->assertNull($page->fresh()?->image_path);
        Http::assertNothingSent();
    }

    public function test_thumbnail_import_rejects_private_images_atomically(): void
    {
        $page = $this->authenticatedPage();
        Http::fake(['https://www.google.com/s2/favicons*' => Http::response('', 404)]);
        $this->postJson("/api/v1/pages/{$page->slug}/links/import", [
            'import_thumbnails' => true,
            'links' => [[
                'title' => 'Imported link',
                'url' => 'https://example.com/',
                'thumbnail_url' => 'http://169.254.169.254/private',
            ]],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('links', 0);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '169.254.169.254'));
    }

    public function test_public_images_work_for_profile_thumbnail_and_staging_imports(): void
    {
        $page = $this->authenticatedPage();
        Storage::fake('local');
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->andReturn(['8.8.8.8']);
        $file = UploadedFile::fake()->image('picture.png', 300, 300);
        $image = file_get_contents($file->getPathname());
        Http::fake([
            'https://media.example/image' => function () {
                $this->assertSame(
                    0,
                    DB::transactionLevel(),
                    'Remote downloads must finish before the SQLite write transaction.',
                );

                return Http::response('', 302, ['Location' => 'https://cdn.example/image']);
            },
            'https://cdn.example/image' => Http::response($image, 200, ['Content-Type' => 'image/png']),
            'https://www.google.com/s2/favicons*' => Http::response('', 404),
        ]);
        $this->postJson("/api/v1/pages/{$page->slug}/setup-import", [
            'import_picture' => true,
            'profile' => ['picture_url' => 'https://media.example/image'],
        ])->assertOk();
        $this->assertNotNull($page->fresh()?->image_path);
        Storage::disk('local')->assertExists($page->fresh()?->image_path);

        $response = $this->postJson("/api/v1/pages/{$page->slug}/links/import", [
            'import_thumbnails' => true,
            'links' => ['named-key' => [
                'title' => 'Public image link',
                'url' => 'https://example.com/',
                'thumbnail_url' => 'https://media.example/image',
            ]],
        ])->assertOk();
        $this->assertNotNull($response->json('data.0.thumbnail_url'));
        $thumbnailPath = $page->links()->findOrFail($response->json('data.0.id'))->thumbnail_path;
        $this->assertNotNull($thumbnailPath);
        Storage::disk('local')->assertExists($thumbnailPath);

        $response = $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image/remote", [
            'url' => 'https://media.example/image',
        ])->assertOk()->assertJsonPath('data.mime_type', 'image/webp');
        $this->get($response->json('data.url'))->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_staged_remote_media_rejects_private_and_oversized_images(): void
    {
        $page = $this->authenticatedPage();
        $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image/remote", [
            'url' => 'http://127.0.0.1/image',
        ])->assertUnprocessable();
        Http::assertNothingSent();

        DB::table('global_settings')->insert(['key' => 'max_media_size', 'value' => '10']);
        Http::fake(['https://8.8.8.8/image' => Http::response('12345678901', 200, ['Content-Type' => 'image/png'])]);
        $this->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image/remote", [
            'url' => 'https://8.8.8.8/image',
        ])->assertUnprocessable();
    }

    public function test_no_remote_fetch_takes_an_svg_or_leaves_one_behind_under_a_raster_name(): void
    {
        $page = $this->authenticatedPage();
        Storage::fake('local');
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->andReturn(['8.8.8.8']);
        Http::fake([
            'https://media.example/logo.svg' => Http::response(
                file_get_contents(base_path('tests/Fixtures/svg/figma.svg')),
                200,
                ['Content-Type' => 'image/svg+xml'],
            ),
            'https://media.example/page' => Http::response(
                '<title>A title</title><meta property="og:image" content="https://media.example/logo.svg">',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://www.google.com/s2/favicons*' => Http::response('', 404),
        ]);
        $base = "/api/v1/pages/{$page->slug}";

        foreach (['profile-image', 'link-thumbnail'] as $kind) {
            $this
                ->postJson($base."/temporary-assets/{$kind}/remote", ['url' => 'https://media.example/logo.svg'])
                ->assertUnprocessable();
        }
        $this
            ->postJson($base.'/links/metadata', ['url' => 'https://media.example/page'])
            ->assertOk()
            ->assertJsonPath('data.title', 'A title')
            ->assertJsonPath('data.thumbnail', null);
        $this
            ->postJson($base.'/links/import', [
                'import_thumbnails' => true,
                'links' => [[
                    'title' => 'Imported link',
                    'url' => 'https://example.com/',
                    'thumbnail_url' => 'https://media.example/logo.svg',
                ]],
            ])
            ->assertUnprocessable();
        $this
            ->postJson($base.'/setup-import', [
                'import_picture' => true,
                'profile' => ['picture_url' => 'https://media.example/logo.svg'],
            ])
            ->assertUnprocessable();

        // Every path downloaded the file and refused it by its content.
        $this->assertCount(5, Http::recorded(
            fn (Request $request): bool => $request->url() === 'https://media.example/logo.svg',
        ));
        $this->assertNull($page->fresh()?->image_path);
        $this->assertDatabaseCount('links', 0);
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('temporary_assets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_import_requests_reject_non_http_media_urls(): void
    {
        $page = $this->authenticatedPage();
        $this
            ->postJson("/api/v1/pages/{$page->slug}/setup-import", [
                'import_picture' => true,
                'profile' => ['picture_url' => 'file:///etc/passwd'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile.picture_url');
        $this
            ->postJson("/api/v1/pages/{$page->slug}/links/import", [
                'import_thumbnails' => true,
                'links' => [[
                    'title' => 'Link',
                    'url' => 'https://example.com/',
                    'thumbnail_url' => 'ftp://example.com/image',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('links.0.thumbnail_url');
        Http::assertNothingSent();
    }

    public function test_scraping_rejects_spoofed_hosts_and_private_redirects_without_headless_fallback(): void
    {
        $page = $this->authenticatedPage();
        $headless = $this->mock(HeadlessFetcher::class);
        $headless->shouldReceive('isAvailable')->andReturn(true);
        $headless->shouldNotReceive('fetch');
        $this->postJson("/api/v1/pages/{$page->slug}/links/scrape", [
            'url' => 'https://linktr.ee@127.0.0.1/',
        ])->assertUnprocessable();
        Http::assertNothingSent();

        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->once()->andReturn(['8.8.8.8']);
        Http::fake(['https://linktr.ee/test' => Http::response('', 302, ['Location' => 'http://127.0.0.1/private'])]);
        $this->postJson("/api/v1/pages/{$page->slug}/links/scrape", [
            'url' => 'https://linktr.ee/test',
        ])->assertUnprocessable();
        Http::assertSentCount(1);
    }

    private function authenticatedPage(): Page
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->superadmin()->create());

        return Page::factory()->create();
    }
}
