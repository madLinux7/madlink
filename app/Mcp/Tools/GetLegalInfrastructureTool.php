<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ToolRight;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

#[Name('get_legal_infrastructure')]
#[Description('Returns the details about hosting, database, mail and other services that privacy policies are generated from.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetLegalInfrastructureTool extends MadlinkTool
{
    #[Override]
    protected function right(): ToolRight
    {
        return ToolRight::EditInfrastructure;
    }

    #[Override]
    protected function run(array $input): array
    {
        return array_diff_key($this->rest('GET', 'legal-infrastructure'), ['capabilities' => 0]);
    }
}
