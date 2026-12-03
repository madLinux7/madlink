<?php

declare(strict_types=1);

namespace App\Theming\Distribution;

use App\Theming\ThemeValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/** Public, credential-free commits on supported hosts only; never execute repository scripts. */
final class CommitClient
{
    public const int MAX_BYTES = 30 * 1024 * 1024;

    public function inventory(string $repositoryUrl, string $commit): array
    {
        $repository = $this->repository($repositoryUrl, $commit);
        $tree = $this->tree($repository, $commit);
        $files = [];
        $seen = [];
        $bytes = 0;
        foreach ($tree as $item) {
            $path = $item['path'] ?? null;
            if (
                ! is_string($path)
                || preg_match('/\A[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:\/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*\z/', $path) !== 1
                || substr_count($path, '/') > 32
                || isset($seen[$path])
            ) {
                throw new RuntimeException('Unsafe or duplicate commit path.');
            }
            $seen[$path] = true;
            if (($item['type'] ?? null) === 'tree' && ($item['mode'] ?? null) === '040000') {
                continue;
            }
            $size = $item['size'] ?? null;
            if (
                ($item['type'] ?? null) !== 'blob'
                || ! in_array($item['mode'] ?? null, ['100644', '100755'], true)
                || ! is_int($size)
                || $size < 0
                || $size > (5 * 1024 * 1024)
                || ! is_string($item['sha'] ?? null)
                || preg_match('/\A[a-f0-9]{40}\z/', $item['sha']) !== 1
            ) {
                throw new RuntimeException('Linked, unsupported or oversized commit file.');
            }
            $bytes += $size;
            $files[$path] = $item['sha'];
        }
        if ($bytes > (25 * 1024 * 1024) || count($files) > 256) {
            throw new RuntimeException('Commit package exceeds limits.');
        }
        foreach ([...ThemeValidator::REQUIRED_FILES, 'LICENSE'] as $required) {
            if (! isset($files[$required])) {
                throw new RuntimeException('Commit inventory is missing '.$required);
            }
        }
        ksort($files);

        return $files;
    }

    public function archive(string $repositoryUrl, string $commit): string
    {
        $repository = $this->repository($repositoryUrl, $commit);

        return $this->download($repository->archiveUrl($commit), self::MAX_BYTES);
    }

    public static function hashes(array $files): array
    {
        return array_map(static fn (string $bytes): string => sha1('blob '.strlen($bytes)."\0".$bytes), $files);
    }

    public static function archiveRoot(string $repositoryUrl, string $commit): string
    {
        return new self()
            ->repository($repositoryUrl, $commit)
            ->archiveRoot($commit);
    }

    private function repository(string $url, string $commit): ThemeRepository
    {
        $repository = ThemeRepository::parse($url);
        if ($repository === null || preg_match('/\A[a-f0-9]{40}\z/', $commit) !== 1) {
            throw new RuntimeException('Invalid commit download source.');
        }

        return $repository;
    }

    /** @return list<array<string, mixed>> */
    private function tree(ThemeRepository $repository, string $commit): array
    {
        $items = [];
        $total = null;
        for ($page = 1; $page <= 12; $page++) {
            $response = json_decode(
                $this->download($repository->inventoryUrl($commit, $page), 2 * 1024 * 1024),
                true,
                64,
                JSON_THROW_ON_ERROR,
            );
            $entries = $response['tree'] ?? null;
            // Codeberg can return tree: null on the final empty page.
            if (
                $repository->host === 'codeberg.org'
                && array_key_exists('tree', $response)
                && $entries === null
                && ($response['truncated'] ?? null) === false
            ) {
                $entries = [];
            }
            if (
                ! is_array($entries)
                || ! array_is_list($entries)
                || ! is_bool($response['truncated'] ?? null)
            ) {
                throw new RuntimeException('Incomplete commit inventory.');
            }
            if ($repository->host === 'github.com' && $response['truncated'] !== false) {
                throw new RuntimeException('Incomplete commit inventory.');
            }
            if ($repository->host === 'codeberg.org') {
                $total ??= $response['total_count'] ?? null;
                if (
                    ! is_int($total)
                    || $total < 0
                    || $total > 1024
                    || ($response['page'] ?? null) !== $page
                    || ($response['total_count'] ?? null) !== $total
                ) {
                    throw new RuntimeException('Incomplete or oversized commit inventory.');
                }
            }
            foreach ($entries as $entry) {
                if (! is_array($entry)) {
                    throw new RuntimeException('Invalid commit inventory entry.');
                }
                $items[] = $entry;
            }
            if (count($items) > 1024) {
                throw new RuntimeException('Oversized commit inventory.');
            }
            if ($response['truncated'] === false) {
                if ($total !== null && count($items) !== $total) {
                    throw new RuntimeException('Incomplete commit inventory.');
                }

                return $items;
            }
            if ($entries === []) {
                throw new RuntimeException('Incomplete commit inventory.');
            }
        }
        throw new RuntimeException('Commit inventory pagination exceeds limits.');
    }

    private function download(string $url, int $limit): string
    {
        $response = Http::acceptJson()
            ->withUserAgent('madlink-theme-bootstrap/1')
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
                        throw new RuntimeException('Commit response exceeds download limit.');
                    }
                },
                'progress' => static function ($total, $downloaded) use ($limit): void {
                    if ($total > $limit || $downloaded > $limit) {
                        throw new RuntimeException('Commit response exceeds download limit.');
                    }
                },
            ])
            ->get($url)
            ->throw();
        if (! $response->ok()) {
            throw new RuntimeException('Unexpected commit download status.');
        }
        $bytes = $response->body();
        if (strlen($bytes) > $limit) {
            throw new RuntimeException('Commit response exceeds download limit.');
        }

        return $bytes;
    }
}
