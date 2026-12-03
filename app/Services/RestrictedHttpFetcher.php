<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\RestrictedHttpResult;
use Closure;
use Generator;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\Promise\EachPromise;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

class RestrictedHttpFetcher
{
    public const int HTML_MAX_BYTES = 5 * 1024 * 1024;

    /** Multi-label ASCII hostname; matches no IP address and no single-label name. */
    public const string PUBLIC_HOSTNAME_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*$/D';

    private const int MAX_REDIRECTS = 3;

    public function __construct(
        private readonly RemoteAddressResolver $addresses,
    ) {}

    /** @param array<string, string> $headers */
    public function get(string $url, int $maxBytes, array $headers = [], bool $followRedirects = true): Response
    {
        return $this->request('GET', $url, $maxBytes, $headers, followRedirects: $followRedirects);
    }

    /** @param array<string, string> $headers */
    public function getResult(
        string $url,
        int $maxBytes,
        array $headers = [],
        bool $followRedirects = true,
    ): RestrictedHttpResult {
        return $this->requestResultAsync(
            $url,
            $maxBytes,
            $headers,
            $followRedirects,
            new CurlMultiHandler,
            microtime(true) + 15,
        )->wait();
    }

    /** @param array<string, string> $headers */
    public function request(
        string $method,
        string $url,
        int $maxBytes,
        array $headers = [],
        string $body = '',
        bool $followRedirects = false,
    ): Response {
        if (! \in_array($method, ['GET', 'HEAD', 'POST', 'OPTIONS'], true) || \strlen($body) > (1024 * 1024)) {
            throw new RuntimeException('Unsupported remote request.');
        }

        return $this
            ->requestResultAsync(
                $url,
                $maxBytes,
                $headers,
                $followRedirects,
                new CurlMultiHandler,
                microtime(true) + 15,
                method: $method,
                body: $body,
            )
            ->then(static fn (RestrictedHttpResult $result): Response => $result->response)
            ->wait();
    }

    /**
     * Optional import images share a 15-second, 20-MiB budget and five connections.
     * Failed or over-budget images are omitted so links can still be imported.
     *
     * @param  array<int, string>  $urls
     * @return array<int, Response>
     */
    public function getMany(array $urls, int $maxBytes): array
    {
        $handler = new CurlMultiHandler;
        $deadline = microtime(true) + 15;
        $remainingBytes = 20 * 1024 * 1024;
        $responses = [];
        $consumeBytes = function (int $bytes) use (&$remainingBytes): void {
            $remainingBytes -= $bytes;
            if ($remainingBytes < 0) {
                throw new RuntimeException('Import images exceed the combined download limit.');
            }
        };
        $requests = function () use (
            $urls,
            $maxBytes,
            $handler,
            $deadline,
            $consumeBytes,
            &$remainingBytes,
        ): Generator {
            foreach ($urls as $index => $url) {
                if (microtime(true) >= $deadline || $remainingBytes <= 0) {
                    break;
                }
                try {
                    yield $index => $this->requestResultAsync(
                        $url,
                        min($maxBytes, $remainingBytes),
                        [],
                        true,
                        $handler,
                        $deadline,
                        consumeBytes: $consumeBytes,
                    )
                        ->then(static fn (RestrictedHttpResult $result): Response => $result->response);
                } catch (RuntimeException) {
                    continue;
                }
            }
        };
        new EachPromise($requests(), [
            'concurrency' => 5,
            'fulfilled' => function (Response $response, int $index) use (&$responses): void {
                if ($response->successful()) {
                    $responses[$index] = $response;
                }
            },
            'rejected' => static function (): void {},
        ])
            ->promise()
            ->wait();

        return $responses;
    }

    /**
     * Every hop uses a fresh cURL connection pinned to an approved address.
     * The bounded sink also limits decoded bodies without Content-Length.
     *
     * @param  array<string, string>  $headers
     */
    private function requestResultAsync(
        string $url,
        int $maxBytes,
        array $headers,
        bool $followRedirects,
        CurlMultiHandler $handler,
        float $deadline,
        int $hop = 0,
        string $method = 'GET',
        string $body = '',
        ?Closure $consumeBytes = null,
    ): PromiseInterface {
        if ($maxBytes < 1 || ! \extension_loaded('curl') || microtime(true) >= $deadline) {
            throw new RuntimeException('Restricted HTTP transport is unavailable or its time budget is exhausted.');
        }
        [$host, $port, $address] = $this->destination($url);
        $stream = Utils::streamFor(fopen('php://temp', 'w+'));
        $written = 0;
        $exceededLimit = false;
        $sink = FnStream::decorate($stream, [
            'write' => function (string $chunk) use (
                $stream,
                $maxBytes,
                $consumeBytes,
                &$written,
                &$exceededLimit,
            ): int {
                try {
                    $consumeBytes?->__invoke(\strlen($chunk));
                    $written += \strlen($chunk);
                    if ($written > $maxBytes) {
                        throw new RuntimeException('Remote response exceeds the download limit.');
                    }
                } catch (RuntimeException) {
                    $exceededLimit = true;

                    return 0;
                }

                return $stream->write($chunk);
            },
        ]);
        $pinnedAddress = str_contains($address, ':') ? "[{$address}]" : $address;
        $timeout = max(0.001, min(10, $deadline - microtime(true)));
        try {
            $request = Http::withHeaders($headers)
                ->setHandler($handler)
                ->async()
                ->timeout($timeout)
                ->connectTimeout(min(5, $timeout))
                ->withOptions([
                    'allow_redirects' => false,
                    'proxy' => '',
                    'cookies' => false,
                    'verify' => true,
                    'sink' => $sink,
                    'on_headers' => function (ResponseInterface $response) use ($maxBytes): void {
                        if ((float) $response->getHeaderLine('Content-Length') > $maxBytes) {
                            throw new RuntimeException('Remote response exceeds the download limit.');
                        }
                    },
                    'curl' => [
                        CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinnedAddress}"],
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                        CURLOPT_FRESH_CONNECT => true,
                        CURLOPT_FORBID_REUSE => true,
                    ],
                ])
                ->send($method, $url, $body === '' ? [] : ['body' => $body]);
        } catch (Throwable $exception) {
            $sink->close();
            throw new RuntimeException('The remote resource could not be downloaded safely.', 0, $exception);
        }

        return $request->then(
            function (Response|Throwable $response) use (
                $sink,
                $url,
                $maxBytes,
                $headers,
                $followRedirects,
                $handler,
                $deadline,
                $hop,
                $method,
                $body,
                $consumeBytes,
                &$written,
                &$exceededLimit,
            ): RestrictedHttpResult|PromiseInterface {
                try {
                    if ($exceededLimit) {
                        throw new RuntimeException('Remote response exceeds the download limit.');
                    }
                    if ($response instanceof Throwable) {
                        throw new RuntimeException('The remote resource could not be downloaded safely.', 0, $response);
                    }
                    $responseBody = $response->toPsrResponse()->getBody();
                    if ($responseBody->isSeekable()) {
                        $responseBody->rewind();
                    }
                    $copy = Utils::streamFor(fopen('php://temp', 'w+'));
                    $total = 0;
                    while (! $responseBody->eof()) {
                        $chunk = $responseBody->read(65536);
                        $total += \strlen($chunk);
                        if ($total > $maxBytes) {
                            $copy->close();
                            throw new RuntimeException('Remote response exceeds the download limit.');
                        }
                        $copy->write($chunk);
                    }
                    $consumeBytes?->__invoke(max(0, $total - $written));
                    $copy->rewind();
                    $response = new Response($response->toPsrResponse()->withBody($copy));
                } finally {
                    $sink->close();
                }

                if (! $followRedirects || ! \in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                    return new RestrictedHttpResult($response, $url);
                }
                $location = $response->header('Location');
                if ($hop === self::MAX_REDIRECTS || ! \is_string($location) || $location === '') {
                    throw new RuntimeException('The remote resource has invalid or too many redirects.');
                }
                $nextUrl = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                return $this->requestResultAsync(
                    $nextUrl,
                    $maxBytes,
                    $headers,
                    true,
                    $handler,
                    $deadline,
                    $hop + 1,
                    $method,
                    $body,
                    $consumeBytes,
                );
            },
            function (Throwable $exception) use ($sink): never {
                $sink->close();
                throw new RuntimeException('The remote resource could not be downloaded safely.', 0, $exception);
            },
        );
    }

    /** @return array{string, int, string} */
    private function destination(string $url): array
    {
        $parts = parse_url($url);
        if (
            $parts === false
            || \strlen($url) > 8192
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || ! \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new RuntimeException('Remote resources require an HTTP(S) URL without credentials.');
        }

        $host = strtolower($parts['host'] ?? '');
        $ip = trim($host, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $addresses = [$ip];
        } else {
            if (! preg_match(self::PUBLIC_HOSTNAME_PATTERN, $host)) {
                throw new RuntimeException('Remote resources require a public hostname.');
            }
            $addresses = $this->addresses->resolve($host);
        }

        if ($addresses === []) {
            throw new RuntimeException('Remote resources must resolve to a public network address.');
        }
        foreach ($addresses as $address) {
            if (! $this->isPublicAddress($address)) {
                throw new RuntimeException('Remote resources must resolve to a public network address.');
            }
        }

        return [$host, $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80), $addresses[0]];
    }

    private function isPublicAddress(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        if (str_contains($address, ':')) {
            return
                IpUtils::checkIp($address, '2000::/3')
                && ! IpUtils::checkIp($address, ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20']);
        }

        return ! IpUtils::checkIp($address, [
            '0.0.0.0/8',
            '100.64.0.0/10',
            '192.0.0.0/24',
            '192.0.2.0/24',
            '198.18.0.0/15',
            '198.51.100.0/24',
            '203.0.113.0/24',
            '224.0.0.0/4',
            '240.0.0.0/4',
        ]);
    }
}
