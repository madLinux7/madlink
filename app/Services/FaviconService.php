<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FaviconService
{
    private const string DIRECTORY = 'uploads/favicons';

    private const string FAVICON_SERVICE_URL = 'https://www.google.com/s2/favicons';

    /**
     * @return non-empty-string|null Lowercase public hostname; null for IPs, single-label and non-ASCII hosts.
     */
    public static function hostFor(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return preg_match(RestrictedHttpFetcher::PUBLIC_HOSTNAME_PATTERN, $host) ? $host : null;
    }

    public static function lookupUrl(string $host): string
    {
        return self::FAVICON_SERVICE_URL.'?'.http_build_query(['domain' => $host, 'sz' => 64]);
    }

    public function fetchAndCache(string $url): ?string
    {
        $host = self::hostFor($url);

        if ($host === null) {
            return null;
        }

        $cachePath = $this->cachePath($host);

        if (Storage::disk('public')->exists($cachePath)) {
            $lastModified = Storage::disk('public')->lastModified($cachePath);
            $cacheDays = config('madlink.favicon_cache_days');

            if ((time() - $lastModified) < ($cacheDays * 86_400)) {
                return $cachePath;
            }
        }

        try {
            $response = Http::timeout(5)->get(self::lookupUrl($host));

            if ($response->successful()) {
                if ($this->store($cachePath, $response->body())) {
                    return $cachePath;
                }
            }
        } catch (Throwable $e) {
            Log::error("Favicon fetch error for {$host}: ".$e->getMessage());
        }

        return null;
    }

    public function fetchBatch(array $urls): array
    {
        $hosts = [];
        $urlsToFetch = [];
        $result = [];

        $cacheDays = config('madlink.favicon_cache_days');
        $now = time();

        foreach ($urls as $url) {
            $host = self::hostFor($url);
            if ($host === null) {
                $result[$url] = null;

                continue;
            }

            $cachePath = $this->cachePath($host);

            if (Storage::disk('public')->exists($cachePath)) {
                $lastModified = Storage::disk('public')->lastModified($cachePath);
                if (($now - $lastModified) < ($cacheDays * 86_400)) {
                    $result[$url] = $cachePath;

                    continue;
                }
            }

            $hosts[$url] = $host;
            $urlsToFetch[$url] = self::lookupUrl($host);
        }

        if (empty($urlsToFetch)) {
            return $result;
        }

        $responses = Http::pool(function (Pool $pool) use ($urlsToFetch) {
            return collect($urlsToFetch)->map(function (string $fetchUrl, string $originalUrl) use ($pool) {
                return $pool->as($originalUrl)->timeout(5)->get($fetchUrl);
            })->all();
        });

        foreach ($responses as $url => $response) {
            $host = $hosts[$url];
            $cachePath = $this->cachePath($host);

            if ($response instanceof Response && $response->successful()) {
                $result[$url] = $this->store($cachePath, $response->body()) ? $cachePath : null;
            } else {
                if ($response instanceof Throwable) {
                    Log::error("Favicon fetch error for {$host} in batch: ".$response->getMessage());
                }
                $result[$url] = null;
            }
        }

        return $result;
    }

    /**
     * Writes beside the target and renames, so a failed write neither leaves a short file that counts
     * as a cache hit nor destroys the expired icon that links of this host still point to.
     */
    private function store(string $cachePath, string $body): bool
    {
        $disk = Storage::disk('public');
        $temporaryPath = $cachePath.'.'.Str::random(8).'.tmp';

        if ($disk->put($temporaryPath, $body) && $disk->move($temporaryPath, $cachePath)) {
            return true;
        }
        $disk->delete($temporaryPath);

        return false;
    }

    private function cachePath(string $host): string
    {
        return self::DIRECTORY."/{$host}.ico";
    }
}
