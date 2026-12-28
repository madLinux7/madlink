<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use App\Mcp\Tools\Concerns\EditsLinks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('delete_links')]
#[Description('Deletes links from a page for good. To hide links, use update_links with is_visible.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class DeleteLinksTool extends MadlinkTool
{
    use EditsLinks;

    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'link_ids' => $schema->array()->min(1)->items($schema->string())->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteLinks;
    }

    #[Override]
    protected function run(array $input): array
    {
        $links = array_column($this->currentLinks($input), null, 'id');
        $this->assertOnPage($input['link_ids'], $links);
        [$revisions] = $this->saveLinks($input, array_values(array_diff_key($links, array_flip($input['link_ids']))));

        return ['deleted' => $input['link_ids'], 'revisions' => $revisions];
    }
}
