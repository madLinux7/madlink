<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Scraper;

use App\Services\RemoteAddressResolver;
use App\Services\RestrictedHttpFetcher;
use App\Services\Scraper\BeaconsScraper;
use App\Services\Scraper\HeadlessFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use Override;
use RuntimeException;
use Tests\TestCase;

class BeaconsScraperTest extends TestCase
{
    private BeaconsScraper $scraper;

    private HeadlessFetcher&MockInterface $headlessFetcher;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['scraper.enabled' => true]);
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->andReturn(['8.8.8.8']);
        $this->headlessFetcher = $this->mock(HeadlessFetcher::class);
        $this->scraper = new BeaconsScraper($this->headlessFetcher, app(RestrictedHttpFetcher::class));
    }

    public function test_it_scrapes_links_correctly(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <div class="RowLink">
                            <a href="https://example.com/1">
                                <div class="text-16">First Link</div>
                                <img src="https://example.com/image1.jpg" />
                            </a>
                        </div>
                        <div class="RowLink">
                            <a href="https://example.com/2">
                                <div class="text-16">  Second Link  </div>
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($html, 200),
        ]);

        $results = $this->scraper->scrape('https://beacons.ai/test', true);

        $this->assertCount(2, $results['links']);

        $this->assertSame('First Link', $results['links'][0]['title']);
        $this->assertSame('https://example.com/1', $results['links'][0]['url']);
        $this->assertSame('https://example.com/image1.jpg', $results['links'][0]['thumbnail_url']);

        $this->assertSame('Second Link', $results['links'][1]['title']);
        $this->assertSame('https://example.com/2', $results['links'][1]['url']);
        $this->assertNull($results['links'][1]['thumbnail_url']);
    }

    public function test_it_scrapes_links_without_thumbnails(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <div class="RowLink">
                            <a href="https://example.com/1">
                                <div class="text-16">Link</div>
                                <img src="https://example.com/image.jpg" />
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($html, 200),
        ]);

        $results = $this->scraper->scrape('https://beacons.ai/test', false);

        $this->assertCount(1, $results['links']);
        $this->assertNull($results['links'][0]['thumbnail_url']);
    }

    public function test_it_uses_fallback_title_selector(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <div class="RowLink">
                            <a href="https://example.com/1">
                                <div class="text-center">
                                    <div>Fallback Title</div>
                                </div>
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($html, 200),
        ]);

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertCount(1, $results['links']);
        $this->assertSame('Fallback Title', $results['links'][0]['title']);
    }

    public function test_it_skips_links_without_href(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <div class="RowLink">
                            <a>
                                <div class="text-16">No Href</div>
                            </a>
                        </div>
                        <div class="RowLink">
                            <a href="https://example.com/valid">
                                <div class="text-16">Valid</div>
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($html, 200),
        ]);

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertCount(1, $results['links']);
        $this->assertSame('Valid', $results['links'][0]['title']);
    }

    public function test_it_returns_empty_when_container_not_found(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div>No links here</div></body></html>', 200),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->with('Beacons scraper: .Links container not found', ['url' => 'https://beacons.ai/test']);

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertEmpty($results['links']);
    }

    public function test_it_falls_back_to_headless_when_successful_response_is_unrendered(): void
    {
        $staticHtml = <<<'HTML'
            <html>
                <head>
                    <title>Creator | Beacons</title>
                    <meta name="description" content="Creator links" />
                </head>
                <body>
                    <div id="root"></div>
                </body>
            </html>
            HTML;

        $renderedHtml = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <a href="https://example.com/rendered">Rendered Link</a>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response($staticHtml, 200),
        ]);

        $this->headlessFetcher->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->headlessFetcher
            ->shouldReceive('fetch')
            ->once()
            ->with('https://beacons.ai/test')
            ->andReturn($renderedHtml);

        Log::shouldReceive('info')
            ->once()
            ->with('Static response requires headless rendering', ['url' => 'https://beacons.ai/test']);

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertCount(1, $results['links']);
        $this->assertSame('Rendered Link', $results['links'][0]['title']);
        $this->assertSame('https://example.com/rendered', $results['links'][0]['url']);
    }

    public function test_it_throws_when_successful_response_requires_unavailable_headless_rendering(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div id="root"></div></body></html>', 200),
        ]);

        $this->headlessFetcher->shouldReceive('isAvailable')->once()->andReturn(false);

        Log::shouldReceive('warning')
            ->once()
            ->with('Headless Chromium not available for fallback scraping', ['url' => 'https://beacons.ai/test']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The profile requires browser rendering. Install chromium-browser for headless fallback.',
        );

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_throws_when_successful_response_requires_disabled_headless_rendering(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div id="root"></div></body></html>', 200),
        ]);

        config(['scraper.enabled' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The profile requires browser rendering. Link import is disabled.');

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_returns_empty_when_no_links_found(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div class="Links"></div></body></html>', 200),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->with('Beacons scraper: zero links found inside container, DOM structure might have changed', [
                'url' => 'https://beacons.ai/test',
            ]);

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertEmpty($results['links']);
    }

    public function test_it_throws_on_404(): void
    {
        Http::fake([
            '*' => Http::response('', 404),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The provided profile could not be found (404).');

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_falls_back_to_headless_on_403(): void
    {
        $html = <<<'HTML'
            <html>
                <body>
                    <div class="Links">
                        <div class="RowLink">
                            <a href="https://example.com/1">
                                <div class="text-16">Headless Link</div>
                            </a>
                        </div>
                    </div>
                </body>
            </html>
            HTML;

        Http::fake([
            '*' => Http::response('', 403),
        ]);

        $this->headlessFetcher->shouldReceive('isAvailable')->once()->andReturn(true);
        $this->headlessFetcher
            ->shouldReceive('fetch')
            ->once()
            ->with('https://beacons.ai/test')
            ->andReturn($html);

        Log::shouldReceive('info')->once();

        $results = $this->scraper->scrape('https://beacons.ai/test');

        $this->assertCount(1, $results['links']);
        $this->assertSame('Headless Link', $results['links'][0]['title']);
    }

    public function test_it_throws_on_403_when_headless_unavailable(): void
    {
        Http::fake([
            '*' => Http::response('', 403),
        ]);

        $this->headlessFetcher->shouldReceive('isAvailable')->once()->andReturn(false);

        Log::shouldReceive('warning')->once();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Install chromium-browser for headless fallback.');

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_throws_on_403_when_headless_disabled(): void
    {
        Http::fake([
            '*' => Http::response('', 403),
        ]);

        config(['scraper.enabled' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Link import is disabled.');

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_throws_on_other_errors(): void
    {
        Http::fake([
            '*' => Http::response('', 500),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to fetch the profile. HTTP status: 500');

        $this->scraper->scrape('https://beacons.ai/test');
    }

    public function test_it_sends_browser_headers(): void
    {
        Http::fake([
            '*' => Http::response('<html><body><div class="Links"></div></body></html>', 200),
        ]);

        Log::shouldReceive('warning')->once();

        $this->scraper->scrape('https://beacons.ai/test');

        Http::assertSent(function (Request $request) {
            return
                str_contains($request->header('User-Agent')[0], 'Chrome/')
                && str_contains($request->header('Accept')[0], 'text/html')
                && $request->header('Sec-Fetch-Dest')[0] === 'document';
        });
    }
}
