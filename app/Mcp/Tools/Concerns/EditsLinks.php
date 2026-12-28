<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Mcp\ToolRefusal;
use App\Models\Link;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** The content save takes the whole link list, so a change of one link sends all of them. */
trait EditsLinks
{
    /** @return array<string, Type> */
    private function linkFields(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255),
            'url' => $schema->string()->max(2048),
            'is_visible' => $schema->boolean(),
            'is_top' => $schema->boolean()->description('Highlights the link'),
            'hide_title' => $schema->boolean(),
            'title_position' => $schema->string()->enum(Link::TITLE_POSITIONS),
            'favicon_position' => $schema->string()->enum(Link::FAVICON_POSITIONS),
            'thumbnail_position' => $schema->string()->enum(Link::THUMBNAIL_POSITIONS),
            'thumbnail_type' => $schema->string()->enum(Link::THUMBNAIL_TYPES),
            'schedule_start' => $schema->string()->format('date-time')->nullable()->description('Shown from this time on'),
            'schedule_end' => $schema->string()->format('date-time')->nullable(),
            'custom_css' => $schema->string()->max(2000)->nullable()->description('CSS declarations for this link'),
        ];
    }

    /**
     * Compares the version first, because a list that changed would otherwise be reported as wrong IDs.
     *
     * @param  array{page: string, revisions: array<string, int>}  $input
     * @return list<array{id: string, title: string, url: string}>
     */
    private function currentLinks(array $input): array
    {
        $page = $this->rest('GET', $this->pagePath($input['page']));
        if (isset($input['revisions']['links']) && (int) $input['revisions']['links'] !== $page['revisions']['links']) {
            throw new ToolRefusal(ToolRefusal::outdated(['links']));
        }

        return array_map(
            static fn (array $link): array => ['id' => $link['id'], 'title' => $link['title'], 'url' => $link['url'] ?? ''],
            $page['links'] ?? [],
        );
    }

    /**
     * @param  array{page: string, revisions: array<string, int>}  $input
     * @param  list<array<string, mixed>>  $links
     * @param  array<string, mixed>  $settings
     * @return array{array<string, int>, array<string, mixed>}
     */
    private function saveLinks(array $input, array $links, array $settings = []): array
    {
        try {
            return $this->save($input, 'links', ['items' => $links, 'fetch_favicons' => true, ...$settings]);
        } catch (ToolRefusal $refusal) {
            // The position belongs to the list sent to the REST API, which the assistant never saw.
            throw new ToolRefusal((string) preg_replace_callback(
                '/links\.items\.(\d+)\.(\w+)/',
                static fn (array $match): string => "{$match[2]} of \"{$links[(int) $match[1]]['title']}\"",
                $refusal->getMessage(),
            ));
        }
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $links  keyed by ID
     */
    private function assertOnPage(array $ids, array $links): void
    {
        $unknown = array_diff($ids, array_keys($links));
        if ($unknown !== []) {
            throw new ToolRefusal('These links are not on the page: '.implode(', ', $unknown).'. Call get_page with areas [links].');
        }
    }
}
