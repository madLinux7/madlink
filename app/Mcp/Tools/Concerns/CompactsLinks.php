<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

trait CompactsLinks
{
    /**
     * A page can hold hundreds of links, so values that equal the default are left out.
     *
     * @param  array<string, mixed>  $link
     * @return array<string, mixed>
     */
    private function compactLink(array $link): array
    {
        $defaults = ['favicon_position' => 'top-left', 'title_position' => 'center', 'hide_title' => false, 'is_top' => false, 'is_visible' => true];
        $settings = array_filter(
            array_diff_key($link, array_flip(['thumbnail_url', 'favicon_url', 'design_presets', 'sort_order', 'created_at', 'updated_at'])),
            static fn (mixed $value, string $key): bool => $value !== null && $value !== ($defaults[$key] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );

        return [
            ...$settings,
            ...($link['thumbnail_url'] === null ? [] : ['has_thumbnail' => true]),
        ];
    }
}
