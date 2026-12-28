<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use App\Services\LinkMetadataService;
use App\Services\RemoteAddressResolver;
use App\Services\TemporaryAssetService;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkMetadataTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_it_requires_authentication_authorization_and_an_http_url(): void
    {
        $page = Page::factory()->create();
        $restricted = User::factory()->create();
        $admin = User::factory()->superadmin()->create();
        $endpoint = "/api/v1/pages/{$page->slug}/links/metadata";

        $this->postJson($endpoint, ['url' => 'https://example.com'])->assertUnauthorized();
        $this->actingAs($restricted)->postJson($endpoint, ['url' => 'https://example.com'])->assertForbidden();
        $this
            ->actingAs($admin)
            ->postJson($endpoint, ['url' => 'ftp://example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');
        Http::assertNothingSent();
    }

    public function test_it_resolves_precedence_redirect_base_title_limit_and_owned_thumbnail(): void
    {
        Storage::fake('local');
        $page = Page::factory()->create();
        $user = User::factory()->superadmin()->create();
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->times(3)->andReturn(['8.8.8.8']);
        $uploadedImage = UploadedFile::fake()->image('thumb.png');
        $image = file_get_contents($uploadedImage->getPathname());
        $longTitle = '  '.str_repeat('Resolved title ', 30).'  ';
        Http::fake([
            'https://example.com/start' => Http::response('', 302, ['Location' => 'https://cdn.example/articles/page']),
            'https://cdn.example/articles/page' => Http::response(
                '<title>Fallback</title><meta name="twitter:title" content="Twitter"><meta property="og:title" content="'
                .htmlspecialchars($longTitle)
                .'"><meta property="og:image" content="../images/thumb.png">',
                200,
                ['Content-Type' => 'text/html; charset=utf-8'],
            ),
            'https://cdn.example/images/thumb.png' => Http::response($image, 200, ['Content-Type' => 'image/png']),
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://example.com/start'])
            ->assertOk()
            ->assertJsonPath('message', 'Success')
            ->assertJsonPath('errors', null);

        $this->assertSame(255, mb_strlen($response->json('data.title')));
        $asset = TemporaryAsset::query()->where('key', $response->json('data.thumbnail.asset_key'))->firstOrFail();
        $this->assertSame($user->id, $asset->user_id);
        $this->assertSame($page->id, $asset->page_id);
        $this->assertSame('link-thumbnail', $asset->kind);
    }

    public function test_title_and_thumbnail_failures_are_independent(): void
    {
        Storage::fake('local');
        $page = Page::factory()->create();
        $user = User::factory()->superadmin()->create();
        Http::fake([
            'https://8.8.8.8/page' => Http::response(
                '<meta property="og:title" content="A title"><meta property="og:image" content="https://8.8.8.8/file.svg">',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://8.8.8.8/file.svg' => Http::response('<svg/>', 200, ['Content-Type' => 'image/svg+xml']),
        ]);

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://8.8.8.8/page'])
            ->assertOk()
            ->assertJsonPath('data.title', 'A title')
            ->assertJsonPath('data.thumbnail', null);

        $this->assertDatabaseCount('temporary_assets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_database_failure_while_staging_the_thumbnail_is_not_reported_as_success(): void
    {
        $page = Page::factory()->create();
        Http::fake([
            'https://8.8.8.8/page' => Http::response(
                '<meta property="og:image" content="https://8.8.8.8/file.png">',
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);
        $this->mock(TemporaryAssetService::class)->shouldReceive('stageRemoteMedia')->andThrow(
            new QueryException('sqlite', 'insert into "temporary_assets"', [], new Exception('database is locked')),
        );

        $this
            ->actingAs(User::factory()->superadmin()->create())
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://8.8.8.8/page'])
            ->assertStatus(500);
    }

    /** @return array<string, array{string, bool}> */
    public static function mediaAccessProvider(): array
    {
        return [
            'media write stages the thumbnail' => ['write', true],
            'media read returns only the title' => ['read', false],
            'no media access returns only the title' => ['none', false],
        ];
    }

    #[DataProvider('mediaAccessProvider')]
    public function test_the_thumbnail_is_only_fetched_and_staged_with_media_write(string $media, bool $expectThumbnail): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'links' => 'write', 'media' => $media]);
        $uploadedImage = UploadedFile::fake()->image('thumb.png');
        $image = file_get_contents($uploadedImage->getPathname());
        Http::fake([
            'https://8.8.8.8/page' => Http::response(
                '<meta property="og:title" content="A title"><meta property="og:image" content="https://8.8.8.8/thumb.png">',
                200,
                ['Content-Type' => 'text/html'],
            ),
            'https://8.8.8.8/thumb.png' => Http::response($image, 200, ['Content-Type' => 'image/png']),
        ]);

        $response = $this
            ->actingAs($employee)
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://8.8.8.8/page'])
            ->assertOk()
            ->assertJsonPath('data.title', 'A title');

        $imageRequests = Http::recorded(fn ($request): bool => str_ends_with($request->url(), '/thumb.png'))->count();
        if ($expectThumbnail) {
            $this->assertNotNull($response->json('data.thumbnail.asset_key'));
            $this->assertSame(1, $imageRequests);
            $this->assertDatabaseCount('temporary_assets', 1);

            return;
        }
        $response->assertJsonPath('data.thumbnail', null);
        $this->assertSame(0, $imageRequests);
        $this->assertDatabaseCount('temporary_assets', 0);
    }

    public function test_non_html_and_private_pages_return_controlled_422_responses(): void
    {
        $page = Page::factory()->create();
        $user = User::factory()->superadmin()->create();
        Http::fake(['https://8.8.8.8/file' => Http::response('{}', 200, ['Content-Type' => 'application/json'])]);

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://8.8.8.8/file'])
            ->assertUnprocessable()
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['errors' => ['url']]);
        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'http://127.0.0.1/private'])
            ->assertUnprocessable()
            ->assertJsonPath('data', null);
        Http::assertSentCount(1);
    }

    public function test_metadata_requests_are_throttled(): void
    {
        $page = Page::factory()->create();
        $user = User::factory()->superadmin()->create();
        $this
            ->mock(LinkMetadataService::class)
            ->shouldReceive('resolve')
            ->times(20)
            ->andReturn(['title' => null, 'thumbnail' => null]);
        $endpoint = "/api/v1/pages/{$page->slug}/links/metadata";

        for ($request = 0; $request < 20; $request++) {
            $this->actingAs($user)->postJson($endpoint, ['url' => 'https://example.com'])->assertOk();
        }
        $this->actingAs($user)->postJson($endpoint, ['url' => 'https://example.com'])->assertTooManyRequests();
    }

    public function test_token_gets_the_image_address_and_leaves_no_draft_behind(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Http::fake(['https://8.8.8.8/page' => Http::response(
            '<title>A title</title><meta property="og:image" content="/thumb.png">',
            200,
            ['Content-Type' => 'text/html'],
        )]);

        $this
            ->usingToken($this->tokenFor($owner))
            ->postJson("/api/v1/pages/{$page->slug}/links/metadata", ['url' => 'https://8.8.8.8/page'])
            ->assertOk()
            ->assertJsonPath('data', ['title' => 'A title', 'thumbnail' => ['url' => 'https://8.8.8.8/thumb.png']]);

        Http::assertSentCount(1);
        $this->assertDatabaseEmpty('temporary_assets');
    }
}
