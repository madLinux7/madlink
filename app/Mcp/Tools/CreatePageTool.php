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

#[Name('create_page')]
#[Description('Creates an unpublished page. The result contains the versions for the first changes.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class CreatePageTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'address' => $schema->string()->description('Address (slug): letters, digits and hyphens')->required(),
            'title' => $schema->string()->description('Default: the address'),
            'theme' => $schema->string()->description('Theme slug from list_themes. Default: aviditas'),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::CreatePages;
    }

    #[Override]
    protected function run(array $input): array
    {
        $page = $this->rest('POST', 'pages', ['slug' => $input['address'], ...array_intersect_key($input, ['title' => 0, 'theme' => 0])]);

        return ['page' => $page['slug'], 'id' => $page['id'], 'url' => $page['public_url'], 'is_published' => false, 'revisions' => $page['revisions']];
    }
}
