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

#[Name('set_page_published')]
#[Description('Makes a page public or takes it offline. The result lists legal details that are still missing.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class SetPagePublishedTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $this->pageSchema($schema),
            'revisions' => $this->revisionsSchema($schema),
            'published' => $schema->boolean()->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::WriteProfile;
    }

    #[Override]
    protected function run(array $input): array
    {
        [$revisions, $page] = $this->save($input, 'profile', ['is_published' => $input['published']]);

        return [
            'is_published' => $page['is_published'],
            'url' => $page['public_url'],
            'legal_warnings' => $page['legal_warnings'],
            'revisions' => $revisions,
        ];
    }
}
