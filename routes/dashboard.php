<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::domain(config('dashboard.host'))
    ->get('/dashboard-assets/{asset}', [DashboardController::class, 'asset'])
    ->where('asset', 'favicon\.svg|appearance\.js|assets/[a-zA-Z0-9_.-]+');

$navigation = config('dashboard.host') === null
    ? '[a-zA-Z0-9_/-]+'
    : '(?!(?:api|sanctum|preview|dashboard-assets|build|storage|fonts|assets|go|analytics|media|theme-assets|theme-development|theme-presentation-media)(?:/|$))[a-zA-Z0-9_/-]+';

Route::domain(config('dashboard.host'))
    ->middleware('web')
    ->get(config('dashboard.path').'/{navigation?}', [DashboardController::class, 'show'])
    ->where('navigation', $navigation);
