<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Override;

#[Name('delete_page')]
#[Description('Deletes a page with its links and statistics for good. To hide it, use set_page_published instead.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class DeletePageTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::DeletePages;
    }

    #[Override]
    protected function run(array $input): array
    {
        $this->rest('DELETE', $this->pagePath($input['page']));

        return ['deleted' => $input['page']];
    }
}
