<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_instance_settings')]
#[Description('Returns the settings of the instance, the limits for uploads and the pages whose privacy policy depends on the central management of legal texts.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetInstanceSettingsTool extends MadlinkTool
{
    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::ManageInstance;
    }

    #[Override]
    protected function run(array $input): array
    {
        return [
            ...$this->rest('GET', 'settings/global'),
            'pages_with_generated_privacy_policy' => $this->rest('GET', 'settings/global/legal-management-impact')['pages'],
        ];
    }
}
