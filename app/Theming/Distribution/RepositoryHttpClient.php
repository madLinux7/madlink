<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final readonly class RepositoryHttpClient
{
    public const int AVATAR_MAX_BYTES = 1024 * 1024;

    public function __construct(
        private PublicHostResolver $addresses,
        private CurlHandler $transport,
    ) {}

    /** @param array<string,string> $headers */
    public function repository(ThemeRepository $repository, array $headers = []): Response
    {
        $host = $repository->host === 'github.com' ? 'api.github.com' : 'codeberg.org';
        $prefix = $repository->host === 'github.com' ? '/repos/' : '/api/v1/repos/';

        return $this->get('https://'.$host.$prefix.$repository->path, $host, 256 * 1024, $headers);
    }

    /** @param array<string,string> $headers */
    public function avatar(string $url, string $provider, array $headers = []): Response
    {
        $host = match ($provider) {
            'github.com' => 'avatars.githubusercontent.com',
            'codeberg.org' => 'codeberg.org',
            default => throw new RuntimeException('Unsupported avatar provider.'),
        };

        return $this->get($url, $host, self::AVATAR_MAX_BYTES, [
            'Accept' => 'image/png,image/jpeg,image/webp,image/gif',
            ...$headers,
        ]);
    }

    /** @param array<string,string> $headers */
    private function get(string $url, string $allowedHost, int $limit, array $headers): Response
    {
        $parts = parse_url($url);
        if (
            ! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== $allowedHost
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || isset($parts['port'])
            && $parts['port'] !== 443
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1
        ) {
            throw new RuntimeException('Unapproved repository media source.');
        }
        $response = Http::acceptJson()
            ->withUserAgent('madlink-repository-metadata/1')
            ->withHeaders($headers)
            ->connectTimeout(5)
            ->timeout(15)
            ->retry(
                [250, 1000],
                when: static fn (?\Throwable $exception): bool => (
                    $exception instanceof ConnectionException
                    || $exception instanceof RequestException
                    && ($exception->response->serverError() || $exception->response->status() === 429)
                ),
            )
            ->setHandler(function (RequestInterface $request, array $options) use ($allowedHost): PromiseInterface {
                if ($request->getUri()->getHost() !== $allowedHost || $request->getUri()->getScheme() !== 'https') {
                    throw new RuntimeException('Repository request changed its destination.');
                }
                $address = $this->addresses->resolve($allowedHost);
                $address = str_contains($address, ':') ? '['.$address.']' : $address;
                $options['curl'][CURLOPT_RESOLVE] = [$allowedHost.':443:'.$address];
                $options['curl'][CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
                $options['proxy'] = '';

                return ($this->transport)($request, $options);
            })
            ->withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'on_headers' => static function (ResponseInterface $response) use ($limit): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                        throw new RuntimeException('Repository response exceeds its byte limit.');
                    }
                },
                'progress' => static function (float $total, float $downloaded) use ($limit): void {
                    if ($total > $limit || $downloaded > $limit) {
                        throw new RuntimeException('Repository response exceeds its byte limit.');
                    }
                },
            ])
            ->get($url)
            ->throw();
        if (! in_array($response->status(), [200, 304], true) || strlen($response->body()) > $limit) {
            throw new RuntimeException('Unexpected or oversized repository response.');
        }

        return $response;
    }
}
