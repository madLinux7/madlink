<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewDaily;
use App\Models\PageViewEuAttributionReceipt;
use Uri\WhatWg\Url;

class PageViewEuAttributionService
{
    public const int INFORMATION_VERSION = 1;

    public const array UTM_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public function __construct(private readonly AnalyticsWriteLock $lock) {}

    /**
     * Host of a Referer header as printable ASCII, or null when it does not parse as a URL.
     * parse_url() would pass raw header bytes on, which the JSON analytics responses cannot encode.
     */
    public static function referrerHost(?string $referrer): ?string
    {
        $host = $referrer === null ? null : Url::parse($referrer)?->getAsciiHost();

        // Longer than the column: dropped, because a cut-off host would name a site the visitor did not come from.
        return $host && \strlen($host) <= 255 ? $host : null;
    }

    /** @param array<string, mixed> $utms */
    public static function filteredUtms(array $utms): array
    {
        $values = [];
        foreach (self::UTM_FIELDS as $field) {
            $value = $utms[$field] ?? null;
            if (\is_string($value) && mb_check_encoding($value, 'UTF-8')) {
                $values[$field] = $value;
            }
        }

        return $values;
    }

    /** @param array{visited_at: mixed, referrer?: ?string, country?: ?string} $dimensions
     * @param  array<string, mixed>  $utms
     */
    public function record(Page $page, array $dimensions, array $utms): string
    {
        return $this->lock->run($page->id, function () use ($page, $dimensions, $utms): string {
            $view = PageView::create([
                'page_id' => $page->id,
                'visited_at' => $dimensions['visited_at'],
                'referrer' => $dimensions['referrer'] ?? null,
                'country' => $dimensions['country'] ?? null,
            ]);
            $receipt = PageViewEuAttributionReceipt::create([
                'page_id' => $page->id,
                'page_view_id' => $view->id,
                'utm_hmac' => $this->utmHmac($utms),
            ]);

            return $receipt->id.'.'.$this->signature($page->id, $receipt->id);
        });
    }

    /** @param array<string, mixed> $utms */
    public function attribute(Page $page, string $token, array $utms): bool
    {
        $parts = explode('.', $token);
        if (\count($parts) !== 2 || ! hash_equals($this->signature($page->id, $parts[0]), $parts[1])) {
            return false;
        }

        return $this->lock->run($page->id, function () use ($page, $parts, $utms): bool {
            $receipt = PageViewEuAttributionReceipt::where('page_id', $page->id)->find($parts[0]);
            if ($receipt === null || ! hash_equals($receipt->utm_hmac, $this->utmHmac($utms))) {
                return false;
            }

            $values = self::utmValues($utms);
            if ($receipt->page_view_id !== null) {
                $view = PageView::where('page_id', $page->id)->find($receipt->page_view_id);
                if ($view === null) {
                    return false;
                }
                $view->update($values);
            } else {
                $source = PageViewDaily::where('page_id', $page->id)->find($receipt->page_view_daily_id);
                if ($source === null || $source->count < 1) {
                    return false;
                }
                foreach (self::UTM_FIELDS as $field) {
                    if ($source->{$field} !== null) {
                        return false;
                    }
                }
                $dimensions = $source->only(['page_id', 'date', 'referrer', 'country']);
                $target = PageViewDaily::firstOrCreate([...$dimensions, ...$values], ['count' => 0]);
                $source->decrement('count');
                $target->increment('count');
                if ($source->fresh()->count === 0) {
                    $source->delete();
                }
            }
            $receipt->delete();

            return true;
        });
    }

    /** @param array<string, mixed> $input
     * @return array<string, ?string>
     */
    public static function utmValues(array $input): array
    {
        $input = self::filteredUtms($input);
        $values = [];
        foreach (self::UTM_FIELDS as $field) {
            $values[$field] = \is_string($input[$field] ?? null) ? mb_strcut($input[$field], 0, 255, 'UTF-8') : null;
        }

        return $values;
    }

    /** @param array<string, mixed> $utms */
    private function utmHmac(array $utms): string
    {
        $utms = self::filteredUtms($utms);
        $values = [];
        foreach (self::UTM_FIELDS as $field) {
            $values[$field] = \is_string($utms[$field] ?? null) ? $utms[$field] : null;
        }

        return hash_hmac('sha256', 'utm:'.json_encode($values, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function signature(string $pageId, string $receiptId): string
    {
        return hash_hmac('sha256', 'attribution:'.$pageId.':'.$receiptId, (string) config('app.key'));
    }
}
