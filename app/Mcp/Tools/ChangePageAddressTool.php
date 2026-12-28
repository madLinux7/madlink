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

#[Name('change_page_address')]
#[Description('Changes the address (slug) of a page. The old address stops working at once, also for links that others have saved.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class ChangePageAddressTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'new_address' => $schema->string()->description('Letters, digits and hyphens')->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ChangeAddress;
    }

    #[Override]
    protected function run(array $input): array
    {
        $page = $this->rest('PUT', $this->pagePath($input['page']), ['slug' => $input['new_address']]);

        return ['page' => $page['slug'], 'url' => $page['public_url']];
    }
}
