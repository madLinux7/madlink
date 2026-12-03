<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Theming\ThemeDevelopment;
use Illuminate\Http\JsonResponse;

final class ThemeDevelopmentController extends Controller
{
    public function __invoke(string $theme, ThemeDevelopment $development): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);

        return response()->json([
            'data' => $development->state($theme),
            'message' => 'Success',
            'errors' => null,
        ])->header('Cache-Control', 'no-store, private');
    }
}
