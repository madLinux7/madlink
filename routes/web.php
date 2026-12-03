<?php

declare(strict_types=1);

use App\Http\Controllers\PreviewController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;

// Preview route (no analytics, authenticated and policy-authorized)
Route::domain(config('dashboard.host'))
    ->get('/preview/{page:slug}', [PreviewController::class, 'show'])
    ->middleware(['auth:sanctum', 'auth.version']);

if (config('dashboard.host') !== null) {
    Route::domain(config('dashboard.host'))
        ->get('/sanctum/csrf-cookie', [CsrfCookieController::class, 'show'])
        ->name('sanctum.csrf-cookie');
}
