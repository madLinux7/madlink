<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('list_setting_values')]
#[Description('Lists the values that settings accept: fonts, gradients, button and link options, platforms with their allowed hosts, legal text types and infrastructure categories.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListSettingValuesTool extends MadlinkTool
{
    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::None;
    }

    #[Override]
    protected function run(array $input): array
    {
        return $this->rest('GET', 'setting-values');
    }
}
