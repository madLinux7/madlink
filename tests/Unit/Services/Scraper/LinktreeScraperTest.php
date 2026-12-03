<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Scraper;

use App\Services\RemoteAddressResolver;
use App\Services\RestrictedHttpFetcher;
use App\Services\Scraper\HeadlessFetcher;
use App\Services\Scraper\LinktreeScraper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use Override;
use RuntimeException;
use Tests\TestCase;

class LinktreeScraperTest extends TestCase
{
    private LinktreeScraper $scraper;

    private HeadlessFetcher&MockInterface $headlessFetcher;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['scraper.enabled' => true]);
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->andReturn(['8.8.8.8']);
        $this->headlessFetcher = $this->mock(HeadlessFetcher::class);
        $this->scraper = new LinktreeScraper($this->headlessFetcher, app(RestrictedHttpFetcher::class));
    }

    public function test_it_scrapes_links_correctly(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div id="links-container">
                        <div data-testid="Link">
                            <a data-testid="LinkClickTriggerLink" href="https://example.com/1">
                                <div class="line-clamp-2">First Link</div>
                            </a>
                            <img src="https://example.com/image1.jpg" />
                        </div>
                        <div data-testid="Link">
                            <a data-testid="LinkClickTriggerLink" href="https://example.com/2">
                                <div class="line-clamp-2">  Second Link  </div>
                            </a>
                            <!-- no image -->
                        </div>
                        <div data-testid="Link">
                            <a data-testid="LinkClickTriggerLink" href="https://www.youtube.com/@AnniTheDuckVODs">
                                <div data-link-label="true" class="line-clamp-1">
                                    Stream-Archiv (YouTube VODs-Kanal)
                                </div>
                                <div class="line-clamp-1">&nbsp;</div>
                            </a>
                        </div>
                        <!-- button instead of link (should be skipped) -->
                        <div data-testid="Link">
                            <button data-testid="LinkClickTriggerLink">
                                <div class="line-clamp-2">Button Link</div>
                            </button>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($html, 200),
        ]);

        $results = $this->scraper->scrape('https://linktr.ee/test', true);

        $this->assertCount(3, $results['links']);

        $this->assertSame('First Link', $results['links'][0]['title']);
        $this->assertSame('https://example.com/1', $results['links'][0]['url']);
        $this->assertSame('https://example.com/image1.jpg', $results['links'][0]['thumbnail_url']);

        $this->assertSame('Second Link', $results['links'][1]['title']);
        $this->assertSame('https://example.com/2', $results['links'][1]['url']);
        $this->assertNull($results['links'][1]['thumbnail_url']);

        $this->assertSame('Stream-Archiv (YouTube VODs-Kanal)', $results['links'][2]['title']);
        $this->assertSame('https://www.youtube.com/@AnniTheDuckVODs', $results['links'][2]['url']);
        $this->assertNull($results['links'][2]['thumbnail_url']);
    }

    public function test_it_returns_empty_when_container_not_found(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div>No links here</div></body></html>', 200),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->with('Linktree scraper: #links-container not found', ['url' => 'https://linktr.ee/test']);

        $results = $this->scraper->scrape('https://linktr.ee/test');

        $this->assertEmpty($results['links']);
    }

    public function test_it_returns_empty_when_no_links_found(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div id="links-container"></div></body></html>', 200),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->with('Linktree scraper: zero links found inside container, DOM structure might have changed', [
                'url' => 'https://linktr.ee/test',
            ]);

        $results = $this->scraper->scrape('https://linktr.ee/test');

        $this->assertEmpty($results['links']);
    }

    public function test_it_throws_on_404(): void
    {
        Http::fake([
            '*' => Http::response('', 404),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The provided profile could not be found (404).');

        $this->scraper->scrape('https://linktr.ee/test');
    }

    public function test_it_throws_on_403_when_headless_disabled(): void
    {
        Http::fake([
            '*' => Http::response('', 403),
        ]);

        config(['scraper.enabled' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Link import is disabled.');

        $this->scraper->scrape('https://linktr.ee/test');
    }

    public function test_it_throws_on_other_errors(): void
    {
        Http::fake([
            '*' => Http::response('', 500),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to fetch the profile. HTTP status: 500');

        $this->scraper->scrape('https://linktr.ee/test');
    }
}
