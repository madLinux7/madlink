<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureMcpServerIsEnabled;
use App\Http\Middleware\ForceJsonResponse;
use App\Mcp\MadlinkServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// Outside the `api` group, which can start a session. Without LockOwnershipContext, because every MCP
// message is a POST: the inner REST request takes the locks a write needs.
Route::domain(config('dashboard.host'))->prefix('api')->middleware(EnsureMcpServerIsEnabled::class)->group(function (): void {
    Mcp::web('/mcp', MadlinkServer::class)
        ->middleware([ForceJsonResponse::class, 'auth:sanctum', 'auth.version', 'throttle:mcp'])
        ->name('mcp');
});
