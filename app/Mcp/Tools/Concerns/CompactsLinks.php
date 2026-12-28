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
        $settings = array_filter(
            array_diff_key($link, array_flip(['thumbnail_url', 'favicon_url', 'design_presets', 'sort_order', 'created_at', 'updated_at'])),
            static fn (mixed $value): bool => $value !== null,
        );
        $defaults = ['favicon_position' => 'top-left', 'title_position' => 'center', 'hide_title' => false, 'is_top' => false, 'is_visible' => true];

        return [
            ...array_diff_key($settings, array_uintersect_assoc($settings, $defaults, static fn (mixed $a, mixed $b): int => (int) ($a !== $b))),
            ...($link['thumbnail_url'] === null ? [] : ['has_thumbnail' => true]),
        ];
    }
}
