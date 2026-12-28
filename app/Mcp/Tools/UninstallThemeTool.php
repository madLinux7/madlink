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

#[Name('uninstall_theme')]
#[Description('Removes an installed theme from the instance. A theme that a page uses cannot be removed.')]
#[IsDestructive]
#[IsOpenWorld(false)]
final class UninstallThemeTool extends MadlinkTool
{
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'slug' => $schema->string()->required(),
        ];
    }

    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::UninstallThemes;
    }

    #[Override]
    protected function run(array $input): array
    {
        $this->rest('DELETE', 'themes/'.rawurlencode($input['slug']));

        return ['uninstalled' => $input['slug']];
    }
}
