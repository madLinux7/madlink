<?php

declare(strict_types=1);

use App\Enums\LegalType;
use App\Http\Controllers\InstanceLegalPageController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\LinkRedirectController;
use App\Http\Controllers\MediaFileController;
use App\Http\Controllers\PageViewController;
use App\Http\Controllers\PageViewEuAttributionController;
use App\Http\Controllers\ThemeAssetController;
use App\Http\Controllers\ThemeDevelopmentController;
use App\Http\Controllers\ThemePresentationMediaController;
use App\Http\Middleware\TrackPageView;
use Illuminate\Support\Facades\Route;

// Health check for container, proxy and uptime probes. It has no host binding, so it answers on
// 127.0.0.1 as well as on the public and dashboard hosts, and the path cannot collide with a page slug.
Route::get('/api/v1/health', fn () => response()->json([
    'data' => ['status' => 'ok'],
    'message' => 'Success',
    'errors' => null,
]));

// Link Analytics routes

// (currently unused) Link redirect — logs click then 302s to target URL (fallback/direct hits)
Route::get('/go/{link}', [LinkRedirectController::class, 'redirect']);

// Link beacon track — handles JS tracking requests
Route::post('/go/{link}', [LinkRedirectController::class, 'track']);

Route::post('/analytics/{page}/eu-attribute', PageViewEuAttributionController::class);

// Access media routes

Route::get('/media/{media:public_access_id}', [MediaFileController::class, 'publicFile'])->where('media', '[a-f0-9]{64}')->name('media.public');

// Theme development routes

Route::get('/theme-presentation-media/{filename}', ThemePresentationMediaController::class)
    ->where('filename', '[a-f0-9]{64}\.(?:jpg|png|webp|gif)')
    ->name('theme-presentation-media.show');

Route::get('/theme-assets/{theme}/{revision}/{path}', [ThemeAssetController::class, '__invoke'])
    ->where('theme', '[a-z][a-z0-9]*(?:-[a-z0-9]+)*')
    ->where('revision', '[a-f0-9]{64}')
    ->where('path', '(?:assets/.+|thumbnail\.(?:jpg|png|webp|gif))')
    ->name('theme-assets.show');

Route::get('/theme-development/{theme}', [ThemeDevelopmentController::class, '__invoke'])
    ->where('theme', '[a-z][a-z0-9]*(?:-[a-z0-9]+)*')
    ->name('theme-development.state');

// Seperate public page legal routes

Route::domain(config('dashboard.host') === null ? null : parse_url(config('app.url'), PHP_URL_HOST))
    ->group(function (): void {
        Route::get('/{slug}/{legalPath}', [LegalPageController::class, 'show'])
            ->whereIn('legalPath', LegalType::publicPaths());

        Route::get('/{legalPath}', InstanceLegalPageController::class)
            ->whereIn('legalPath', LegalType::publicPaths());

        // Public page route. Loaded with the cookieless `public` middleware group
        // (see bootstrap/app.php) so anonymous page visitors receive no Set-Cookie
        // header — privacy compliance: "no cookies on public pages".
        // Must remain the last route registered (catches all slugs).
        Route::get('/{slug}', [PageViewController::class, 'show'])
            ->middleware(TrackPageView::class);
    });
