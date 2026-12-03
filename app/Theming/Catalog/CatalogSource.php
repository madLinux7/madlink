<?php

declare(strict_types=1);

namespace App\Theming\Catalog;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class CatalogSource
{
    /** @return array{source_commit: string, builtin: string, community: string} */
    public function fetch(): array
    {
        $reference = json_decode(
            $this->download('https://api.github.com/repos/'.ThemeCatalog::REPOSITORY.'/git/ref/heads/main', 64 * 1024),
            true,
            64,
            JSON_THROW_ON_ERROR,
        );
        $commit = $reference['object']['sha'] ?? null;
        if (
            ($reference['ref'] ?? null) !== 'refs/heads/main'
            || ($reference['object']['type'] ?? null) !== 'commit'
            || ! is_string($commit)
            || preg_match('/\A[a-f0-9]{40}\z/', $commit) !== 1
        ) {
            throw new RuntimeException('Invalid theme catalog main branch reference.');
        }

        return [
            'source_commit' => $commit,
            'builtin' => $this->download(
                'https://raw.githubusercontent.com/'.ThemeCatalog::REPOSITORY.'/'.$commit.'/builtin.toml',
                5 * 1024 * 1024,
            ),
            'community' => $this->download(
                'https://raw.githubusercontent.com/'.ThemeCatalog::REPOSITORY.'/'.$commit.'/community.toml',
                5 * 1024 * 1024,
            ),
        ];
    }

    private function download(string $url, int $limit): string
    {
        $response = Http::acceptJson()
            ->withUserAgent('madlink-theme-catalog/1')
            ->connectTimeout(5)
            ->timeout(30)
            ->retry(
                [250, 1000],
                when: static fn (?\Throwable $exception): bool => (
                    $exception instanceof ConnectionException
                    || $exception instanceof RequestException
                    && ($exception->response->serverError() || $exception->response->status() === 429)
                ),
            )
            ->withOptions([
                'allow_redirects' => false,
                'on_headers' => static function (ResponseInterface $response) use ($limit): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                        throw new RuntimeException('Catalog response exceeds download limit.');
                    }
                },
                'progress' => static function ($total, $downloaded) use ($limit): void {
                    if ($total > $limit || $downloaded > $limit) {
                        throw new RuntimeException('Catalog response exceeds download limit.');
                    }
                },
            ])
            ->get($url)
            ->throw();
        if (! $response->ok()) {
            throw new RuntimeException('Unexpected catalog response status.');
        }
        $bytes = $response->body();
        if (strlen($bytes) > $limit) {
            throw new RuntimeException('Catalog response exceeds download limit.');
        }

        return $bytes;
    }
}
