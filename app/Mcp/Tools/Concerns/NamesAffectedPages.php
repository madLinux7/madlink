<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Mcp\ToolRefusal;

trait NamesAffectedPages
{
    /**
     * A deletion that changes pages needs their IDs in the call, so the user can see them before confirming it.
     *
     * @param  array<int|string, array{id: string, slug: string, title: string}>  $pages
     * @param  list<string>  $namedIds
     */
    private function assertPagesNamed(array $pages, array $namedIds, string $reason): void
    {
        $ids = array_column($pages, 'id');
        if (array_diff($ids, $namedIds) === [] && array_diff($namedIds, $ids) === []) {
            return;
        }
        $list = array_map(static fn (array $page): string => "{$page['title']} ({$page['slug']}, ID {$page['id']})", array_values($pages));

        throw new ToolRefusal($list === []
            ? 'Nothing was deleted, because no page is affected. Repeat the call without affected_page_ids.'
            : "Nothing was deleted. {$reason}: ".implode(', ', $list).'. Ask the user, then repeat with affected_page_ids set to exactly these IDs.');
    }
}
