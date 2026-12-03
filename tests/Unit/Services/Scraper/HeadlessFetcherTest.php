<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Scraper;

use App\Services\RemoteAddressResolver;
use App\Services\Scraper\HeadlessFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class HeadlessFetcherTest extends TestCase
{
    public function test_unsupported_urls_are_rejected_before_starting_chromium(): void
    {
        config(['scraper.chromium_path' => '/not/a/browser']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('supported platform URL');
        app(HeadlessFetcher::class)->fetch('https://linktr.ee@127.0.0.1/');
    }

    public function test_it_is_unavailable_when_the_feature_is_disabled_even_with_an_existing_binary(): void
    {
        config(['scraper.enabled' => false, 'scraper.chromium_path' => 'sh']);

        $this->assertFalse(app(HeadlessFetcher::class)->isAvailable());
    }

    public function test_it_is_unavailable_when_the_feature_is_enabled_but_the_binary_is_missing(): void
    {
        config(['scraper.enabled' => true, 'scraper.chromium_path' => '/not/a/browser']);

        $this->assertFalse(app(HeadlessFetcher::class)->isAvailable());
    }

    public function test_it_is_available_when_the_feature_is_enabled_and_the_binary_exists(): void
    {
        config(['scraper.enabled' => true, 'scraper.chromium_path' => 'sh']);

        $this->assertTrue(app(HeadlessFetcher::class)->isAvailable());
    }

    public function test_browser_renders_faked_public_resources_and_blocks_private_subresources_and_redirects(): void
    {
        config(['scraper.enabled' => true]);
        $fetcher = app(HeadlessFetcher::class);
        if (! $fetcher->isAvailable()) {
            $this->markTestSkipped('Chromium is required for the isolated rendering regression.');
        }
        Http::preventStrayRequests();
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->andReturn(['8.8.8.8']);
        Http::fake([
            'https://beacons.ai/test' => Http::response(
                <<<'HTML'
                    <html><body><h1>Loading</h1><script src="https://cdn.example/render.js"></script></body></html>
                    HTML,
                200,
                ['Content-Type' => 'text/html', 'Set-Cookie' => 'render_session=fixture; Secure; Path=/'],
            ),
            'https://cdn.example/render.js' => Http::response(
                <<<'JS'
                    Promise.all([
                        fetch('https://beacons.ai/data', {method: 'POST', body: 'render-data', headers: {'Content-Type': 'text/plain'}}).then(r => r.text()).then(t => document.querySelector('h1').textContent = t),
                        fetch('https://cdn.example/json', {method: 'POST', body: '{}', headers: {'content-type': 'application/json'}}).then(r => r.text()).then(t => document.body.dataset.crossOrigin = t),
                        fetch('http://127.0.0.1/private').catch(() => document.body.dataset.private = 'blocked'),
                        fetch('https://cdn.example/redirect').catch(() => document.body.dataset.redirect = 'blocked')
                    ]).then(() => document.body.dataset.settled = 'yes');
                    JS,
                200,
                ['Content-Type' => 'application/javascript'],
            ),
            'https://beacons.ai/data' => function (Request $request) {
                $this->assertSame('POST', $request->method());
                $this->assertSame('render-data', $request->body());
                $this->assertTrue($request->hasHeader('Cookie', 'render_session=fixture'));

                return Http::response('Rendered profile');
            },
            'https://cdn.example/json' => function (Request $request) {
                $this->assertTrue($request->hasHeader('Origin', 'https://beacons.ai'));
                if ($request->method() === 'OPTIONS') {
                    $this->assertTrue($request->hasHeader('Access-Control-Request-Method', 'POST'));
                    $this->assertTrue($request->hasHeader('Access-Control-Request-Headers', 'content-type'));

                    return Http::response('', 204, [
                        'Access-Control-Allow-Origin' => 'https://beacons.ai',
                        'Access-Control-Allow-Methods' => 'POST',
                        'Access-Control-Allow-Headers' => 'content-type',
                    ]);
                }
                $this->assertSame('POST', $request->method());
                $this->assertSame('{}', $request->body());
                $this->assertSame(['application/json'], array_change_key_case($request->headers())['content-type']);

                return Http::response('rendered', 200, ['Access-Control-Allow-Origin' => 'https://beacons.ai']);
            },
            'https://cdn.example/redirect' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/private',
                'Access-Control-Allow-Origin' => '*',
            ]),
        ]);

        $html = app(HeadlessFetcher::class)->fetch('https://beacons.ai/test');

        $this->assertStringContainsString('Rendered profile', $html);
        $this->assertStringContainsString('data-private="blocked"', $html);
        $this->assertStringContainsString('data-redirect="blocked"', $html);
        $this->assertStringContainsString('data-cross-origin="rendered"', $html);
        $this->assertStringContainsString('data-settled="yes"', $html);
        Http::assertNotSent(
            fn (Request $request): bool => (
                str_contains($request->url(), '127.0.0.1') || str_contains($request->url(), '169.254.169.254')
            ),
        );
    }
}
