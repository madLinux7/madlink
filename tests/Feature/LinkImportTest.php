<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Services\Scraper\HeadlessFetcher;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Override;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create([
            'slug' => 'my-page',
        ]);

        Storage::fake('public');
    }

    public function test_it_can_scrape_links(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div id="links-container">
                        <div data-testid="Link">
                            <a data-testid="LinkClickTriggerLink" href="https://example.com">
                                <div class="line-clamp-2">My Link</div>
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            'https://linktr.ee/*' => Http::response($html, 200),
        ]);
        $this->mock(HeadlessFetcher::class)->shouldReceive('isAvailable')->andReturn(true);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/scrape", [
                'url' => 'https://linktr.ee/someprofile',
            ]);

        $response->assertOk();
        $response->assertJson([
            'data' => [
                'profile' => [
                    'name' => null,
                    'description' => null,
                    'picture_url' => null,
                    'social_links' => [],
                ],
                'links' => [
                    [
                        'title' => 'My Link',
                        'url' => 'https://example.com',
                        'thumbnail_url' => null,
                    ],
                ],
            ],
            'message' => 'Success',
            'errors' => null,
        ]);
    }

    public function test_scrape_is_refused_without_outbound_requests_when_link_import_is_unavailable(): void
    {
        Http::fake();

        $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/scrape", [
                'url' => 'https://linktr.ee/someprofile',
            ])
            ->assertNotFound()
            ->assertExactJson([
                'data' => null,
                'message' => 'Link import is not available on this instance.',
                'errors' => null,
            ]);

        Http::assertNothingSent();
    }

    public function test_scrape_failure_hides_the_internal_error_and_reports_it(): void
    {
        Exceptions::fake();
        Http::fake(['https://linktr.ee/*' => Http::response('', 403)]);
        $headlessFetcher = $this->mock(HeadlessFetcher::class);
        $headlessFetcher->shouldReceive('isAvailable')->andReturn(true);
        $headlessFetcher->shouldReceive('fetch')->andThrow(new RuntimeException('Internal browser output'));

        config(['scraper.enabled' => true]);

        $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/scrape", [
                'url' => 'https://linktr.ee/someprofile',
            ])
            ->assertUnprocessable()
            ->assertExactJson([
                'data' => null,
                'message' => 'The profile could not be imported.',
                'errors' => null,
            ]);

        Exceptions::assertReported(
            fn (RuntimeException $exception): bool => $exception->getMessage() === 'Internal browser output',
        );
    }

    public function test_it_validates_scrape_platform(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/scrape", [
                'url' => 'https://unsupported.com/profile',
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['url']);
    }

    public function test_it_can_import_links(): void
    {
        Http::fake([
            'https://www.google.com/s2/favicons*' => Http::response('favicon-content', 200),
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/import", [
                'links' => [
                    [
                        'title' => 'First Link',
                        'url' => 'https://example.com/1',
                    ],
                    [
                        'title' => 'Second Link',
                        'url' => 'https://example.com/2',
                    ],
                ],
                'import_thumbnails' => false,
            ]);

        $response->assertOk();

        $this->assertDatabaseCount('links', 2);
        $this->assertDatabaseHas('links', [
            'page_id' => $this->page->id,
            'title' => 'First Link',
            'url' => 'https://example.com/1',
            'favicon_path' => 'uploads/favicons/example.com.ico',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('links', [
            'page_id' => $this->page->id,
            'title' => 'Second Link',
            'url' => 'https://example.com/2',
            'favicon_path' => 'uploads/favicons/example.com.ico',
            'sort_order' => 2,
        ]);

        Storage::disk('public')->assertExists('uploads/favicons/example.com.ico');

        $response->assertJsonFragment([
            'favicon_url' => '/storage/uploads/favicons/example.com.ico',
        ]);
    }

    public function test_it_respects_page_ownership_on_scrape(): void
    {
        $otherUser = User::factory()->create();

        foreach ([false, true] as $available) {
            $this->mock(HeadlessFetcher::class)->shouldReceive('isAvailable')->andReturn($available);

            $this->actingAs($otherUser)
                ->postJson("/api/v1/pages/{$this->page->slug}/links/scrape", [
                    'url' => 'https://linktr.ee/profile',
                ])
                ->assertForbidden();
        }
    }

    public function test_importing_thumbnails_requires_media_write(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        PageAccess::query()->create(['user_id' => $employee->id, 'page_id' => $page->id, 'links' => 'write', 'media' => 'read']);

        $this->actingAs($employee)
            ->postJson("/api/v1/pages/{$page->slug}/links/import", [
                'links' => [['title' => 'Test', 'url' => 'https://example.com', 'thumbnail_url' => 'https://example.com/t.png']],
                'import_thumbnails' => true,
            ])
            ->assertForbidden();
        $this->assertDatabaseCount('links', 0);
    }

    public function test_it_respects_page_ownership_on_import(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)
            ->postJson("/api/v1/pages/{$this->page->slug}/links/import", [
                'links' => [
                    ['title' => 'Test', 'url' => 'https://example.com'],
                ],
            ]);

        $response->assertForbidden();
    }
}
