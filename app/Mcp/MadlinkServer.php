<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Tools\GetOverviewTool;
use App\Mcp\Tools\SetPagePublishedTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('madLink')]
#[Version('1.0.0')]
#[Instructions('Manage the link pages of this madLink instance. Start with get_overview.')]
final class MadlinkServer extends Server
{
    // Older clients read only the first page of the tool list.
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    protected array $tools = [
        GetOverviewTool::class,
        SetPagePublishedTool::class,
    ];
}
