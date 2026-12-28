<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Enums\PageAccessLevel;
use App\Models\PageAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

trait EditsPageAccess
{
    private function pageAccessSchema(JsonSchema $schema): Type
    {
        return $schema->array()->items($schema->object([
            'page_id' => $schema->string()->required(),
            ...array_fill_keys(PageAccess::AREAS, $schema->string()->enum(PageAccessLevel::class)),
            'analytics' => $schema->string()->enum([PageAccessLevel::None, PageAccessLevel::Read]),
            'can_change_slug' => $schema->boolean()->description('May change the address of the page'),
        ])->withoutAdditionalProperties());
    }

    /**
     * The REST API replaces the whole list, so the pages that are not in the call keep their stored access.
     *
     * @param  list<array<string, mixed>>  $stored
     * @param  list<array<string, mixed>>  $changes
     * @return list<array<string, mixed>>
     */
    private function mergePageAccess(array $stored, array $changes): array
    {
        $access = array_column($this->withoutRowIds($stored), null, 'page_id');
        foreach ($changes as $change) {
            $access[$change['page_id']] = [
                ...array_fill_keys(PageAccess::AREAS, PageAccessLevel::None->value),
                'can_change_slug' => false,
                ...($access[$change['page_id']] ?? []),
                ...$change,
            ];
        }

        return array_values($access);
    }

    /**
     * @param  list<array<string, mixed>>  $access
     * @return list<array<string, mixed>>
     */
    private function withoutRowIds(array $access): array
    {
        return array_map(static fn (array $page): array => array_diff_key($page, ['id' => 0]), $access);
    }
}
