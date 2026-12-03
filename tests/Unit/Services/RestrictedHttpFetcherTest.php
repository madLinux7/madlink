<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\RemoteAddressResolver;
use App\Services\RestrictedHttpFetcher;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RestrictedHttpFetcherTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    #[DataProvider('unsafeUrls')]
    public function test_unsafe_destinations_are_rejected_before_http(string $url): void
    {
        $this->mock(RemoteAddressResolver::class)->shouldNotReceive('resolve');
        try {
            app(RestrictedHttpFetcher::class)->get($url, 1024);
            $this->fail('Unsafe URL was accepted.');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }

    /** @return array<string, array{string}> */
    public static function unsafeUrls(): array
    {
        $urls = [
            'file:///etc/passwd',
            'ftp://example.com/a',
            'http://localhost/a',
            'http://127.0.0.1/',
            'http://10.0.0.1/',
            'http://172.16.0.1/',
            'http://192.168.0.1/',
            'http://169.254.169.254/',
            'http://100.64.0.1/',
            'http://0.0.0.0/',
            'http://224.0.0.1/',
            'http://240.0.0.1/',
            'http://192.0.2.1/',
            'http://198.18.0.1/',
            'http://[::1]/',
            'http://[fc00::1]/',
            'http://[fe80::1]/',
            'http://[::ffff:127.0.0.1]/',
            'http://[64:ff9b::7f00:1]/',
            'http://[2002:7f00:1::]/',
            'http://[2001:db8::1]/',
            'http://2130706433/',
            'http://0177.0.0.1/',
            'http://127.1/',
            'http://0x7f000001/',
            'https://linktr.ee@127.0.0.1/',
            'http://user:pass@example.com/',
            'http://example.com\\@127.0.0.1/',
            "http://example.com/\r\nHost: localhost",
        ];

        return array_combine($urls, array_map(fn (string $url): array => [$url], $urls));
    }

    #[DataProvider('unsafeDnsAnswers')]
    public function test_all_dns_answers_must_be_public(array $addresses): void
    {
        $this
            ->mock(RemoteAddressResolver::class)
            ->shouldReceive('resolve')
            ->once()
            ->with('media.example')
            ->andReturn($addresses);
        try {
            app(RestrictedHttpFetcher::class)->get('https://media.example/image', 1024);
            $this->fail('Unsafe DNS answer was accepted.');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }

    /** @return array<string, array{list<string>}> */
    public static function unsafeDnsAnswers(): array
    {
        return [
            'empty' => [[]],
            'private' => [['10.0.0.1']],
            'mixed' => [['8.8.8.8', '127.0.0.1']],
            'mixed IPv6' => [['8.8.8.8', '::1']],
            'mapped IPv6' => [['::ffff:8.8.8.8']],
        ];
    }

    public function test_public_fetch_pins_dns_and_disables_proxy_redirects_and_connection_reuse(): void
    {
        $this
            ->mock(RemoteAddressResolver::class)
            ->shouldReceive('resolve')
            ->once()
            ->with('media.example')
            ->andReturn(['8.8.8.8']);
        Http::fake(function (Request $request, array $options) {
            $this->assertSame(['media.example:443:8.8.8.8'], $options['curl'][CURLOPT_RESOLVE]);
            $this->assertFalse($options['allow_redirects']);
            $this->assertSame('', $options['proxy']);
            $this->assertFalse($options['cookies']);
            $this->assertTrue($options['verify']);
            $this->assertTrue($options['curl'][CURLOPT_FRESH_CONNECT]);
            $this->assertTrue($options['curl'][CURLOPT_FORBID_REUSE]);

            return Http::response('image-data');
        });

        $this->assertSame(
            'image-data',
            app(RestrictedHttpFetcher::class)->get('https://media.example/image', 10)->body(),
        );
    }

    public function test_public_ipv6_dns_is_pinned(): void
    {
        $this
            ->mock(RemoteAddressResolver::class)
            ->shouldReceive('resolve')
            ->once()
            ->andReturn(['2606:4700:4700::1111']);
        Http::fake(function (Request $request, array $options) {
            $this->assertSame(['media.example:443:[2606:4700:4700::1111]'], $options['curl'][CURLOPT_RESOLVE]);

            return Http::response('ok');
        });
        $this->assertSame('ok', app(RestrictedHttpFetcher::class)->get('https://media.example/', 1024)->body());
    }

    public function test_redirects_to_private_hosts_are_rejected(): void
    {
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->once()->andReturn(['8.8.8.8']);
        Http::fake(['https://media.example/*' => Http::response('', 302, [
            'Location' => 'http://169.254.169.254/latest',
        ])]);
        try {
            app(RestrictedHttpFetcher::class)->get('https://media.example/start', 1024);
            $this->fail('Private redirect accepted.');
        } catch (RuntimeException) {
            Http::assertSentCount(1);
        }
    }

    public function test_relative_and_cross_host_public_redirects_work(): void
    {
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->times(3)->andReturn(['8.8.8.8']);
        Http::fake([
            'https://media.example/start' => Http::response('', 302, ['Location' => '/next']),
            'https://media.example/next' => Http::response('', 307, ['Location' => 'https://cdn.example/end']),
            'https://cdn.example/end' => Http::response('image'),
        ]);
        $this->assertSame('image', app(RestrictedHttpFetcher::class)->get('https://media.example/start', 1024)->body());
        Http::assertSentCount(3);
    }

    public function test_result_exposes_the_validated_effective_redirect_url(): void
    {
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->twice()->andReturn(['8.8.8.8']);
        Http::fake([
            'https://media.example/start' => Http::response('', 302, ['Location' => '/final/page']),
            'https://media.example/final/page' => Http::response('html'),
        ]);

        $result = app(RestrictedHttpFetcher::class)->getResult('https://media.example/start', 1024);

        $this->assertSame('html', $result->response->body());
        $this->assertSame('https://media.example/final/page', $result->effectiveUrl);
    }

    public function test_dns_rebinding_on_a_redirect_is_rejected(): void
    {
        $this
            ->mock(RemoteAddressResolver::class)
            ->shouldReceive('resolve')
            ->twice()
            ->andReturn(['8.8.8.8'], ['127.0.0.1']);
        Http::fake(['*' => Http::response('', 302, ['Location' => '/next'])]);
        try {
            app(RestrictedHttpFetcher::class)->get('https://media.example/start', 1024);
            $this->fail('Rebound DNS accepted.');
        } catch (RuntimeException) {
            Http::assertSentCount(1);
        }
    }

    public function test_redirect_loops_are_bounded(): void
    {
        $this->mock(RemoteAddressResolver::class)->shouldReceive('resolve')->times(4)->andReturn(['8.8.8.8']);
        Http::fake(['*' => Http::response('', 302, ['Location' => '/again'])]);
        try {
            app(RestrictedHttpFetcher::class)->get('https://media.example/start', 1024);
            $this->fail('Redirect loop accepted.');
        } catch (RuntimeException) {
            Http::assertSentCount(4);
        }
    }

    public function test_download_sink_stops_chunked_or_decoded_bodies_at_the_limit(): void
    {
        Http::fake(function (Request $request, array $options) {
            $options['sink']->write('12345678');
            $this->assertSame(8, $options['sink']->getSize());
            try {
                $this->assertSame(0, $options['sink']->write('901'));
            } finally {
                $this->assertSame(8, $options['sink']->getSize());
            }

            return Http::response('must not complete');
        });
        $this->expectException(RuntimeException::class);
        app(RestrictedHttpFetcher::class)->get('https://8.8.8.8/', 10);
    }

    public function test_oversized_content_length_is_rejected_before_body_download(): void
    {
        Http::fake(function (Request $request, array $options) {
            $options['on_headers'](new PsrResponse(200, ['Content-Length' => '11']));
            $this->fail('Oversized headers accepted.');
        });
        $this->expectException(RuntimeException::class);
        app(RestrictedHttpFetcher::class)->get('https://8.8.8.8/', 10);
    }

    public function test_faked_oversized_bodies_are_also_rejected(): void
    {
        Http::fake(['*' => Http::response('12345678901')]);
        $this->expectException(RuntimeException::class);
        app(RestrictedHttpFetcher::class)->get('https://8.8.8.8/', 10);
    }

    public function test_batch_keeps_public_images_and_skips_private_failed_and_oversized_ones(): void
    {
        Http::fake([
            'https://8.8.8.8/ok' => Http::response('image'),
            'https://8.8.8.8/fail' => Http::response('', 500),
            'https://8.8.8.8/large' => Http::response('12345678901'),
            'https://8.8.8.8/redirect' => Http::response('', 302, ['Location' => 'http://127.0.0.1/private']),
        ]);
        $responses = app(RestrictedHttpFetcher::class)->getMany([
            0 => 'http://127.0.0.1/private',
            1 => 'https://8.8.8.8/ok',
            2 => 'https://8.8.8.8/fail',
            3 => 'https://8.8.8.8/large',
            4 => 'https://8.8.8.8/redirect',
        ], 10);
        $this->assertSame([1], array_keys($responses));
        $this->assertSame('image', $responses[1]->body());
        Http::assertSentCount(4);
    }

    public function test_batch_limits_combined_download_bytes(): void
    {
        Http::fake(['*' => Http::response(str_repeat('a', 7 * 1024 * 1024))]);
        $responses = app(RestrictedHttpFetcher::class)->getMany(
            array_fill(0, 10, 'https://8.8.8.8/image'),
            7 * 1024 * 1024,
        );
        $this->assertCount(2, $responses);
        $this->assertLessThanOrEqual(
            20 * 1024 * 1024,
            array_sum(array_map(fn ($response): int => strlen($response->body()), $responses)),
        );
    }

    public function test_browser_post_body_uses_the_same_restricted_transport(): void
    {
        Http::fake(function (Request $request) {
            $this->assertSame('POST', $request->method());
            $this->assertSame('challenge-data', $request->body());

            return Http::response('ok');
        });
        $this->assertSame(
            'ok',
            app(RestrictedHttpFetcher::class)
                ->request('POST', 'https://8.8.8.8/challenge', 1024, body: 'challenge-data')
                ->body(),
        );
    }
}
