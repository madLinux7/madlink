<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\GlobalSetting;
use App\Services\GlobalSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Checked on every request, because Octane loads the routes only when it starts. */
class EnsureMcpServerIsEnabled
{
    public function __construct(
        private readonly GlobalSettingsService $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->enabled(GlobalSetting::McpServer), 404, 'The MCP server is switched off on this instance.');

        return $next($request);
    }
}
