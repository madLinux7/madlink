<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

final class DashboardController
{
    public const string INSTANCE_HEADER = 'X-Madlink-Dashboard-Instance';

    public function show(Request $request): Response
    {
        abort_unless($request->acceptsHtml(), 404);

        $path = base_path('dashboard/dist/index.html');
        abort_unless(is_file($path), 404, 'Dashboard not built. Run: cd dashboard && pnpm build');

        $html = str_replace(
            '__MADLINK_DASHBOARD_BASE__',
            config('dashboard.path').'/',
            file_get_contents($path),
            $replacements,
        );
        abort_unless($replacements === 1, 500, 'Dashboard build is missing its base path placeholder.');

        $response = response($html)->header('Cache-Control', 'no-store');
        if ($request->isMethod('HEAD') && $request->is('login') && config('dashboard.instance')) {
            $response->headers->set(self::INSTANCE_HEADER, config('dashboard.instance'));
        }

        return $response;
    }

    public function asset(string $asset): BinaryFileResponse
    {
        $root = realpath(base_path('dashboard/dist'));
        abort_if($root === false, 404);
        $path = realpath($root.'/'.$asset);
        abort_unless($path !== false && str_starts_with($path, $root.'/') && is_file($path), 404);

        $headers = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'js' => ['Content-Type' => 'text/javascript'],
            'svg' => ['Content-Type' => 'image/svg+xml'],
            'css' => ['Content-Type' => 'text/css'],
            default => [],
        };

        return response()->file($path, $headers);
    }
}
