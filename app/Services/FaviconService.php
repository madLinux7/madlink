<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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
                if (Storage::disk('public')->put($cachePath, $response->body())) {
                    return $cachePath;
                }
                // A failed write leaves an empty or short file that would count as a cache hit.
                Storage::disk('public')->delete($cachePath);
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
                $stored = Storage::disk('public')->put($cachePath, $response->body());
                if (! $stored) {
                    Storage::disk('public')->delete($cachePath);
                }
                $result[$url] = $stored ? $cachePath : null;
            } else {
                if ($response instanceof Throwable) {
                    Log::error("Favicon fetch error for {$host} in batch: ".$response->getMessage());
                }
                $result[$url] = null;
            }
        }

        return $result;
    }

    private function cachePath(string $host): string
    {
        return self::DIRECTORY."/{$host}.ico";
    }
}
