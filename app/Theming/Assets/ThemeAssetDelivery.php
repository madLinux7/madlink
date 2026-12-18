<?php

declare(strict_types=1);

namespace App\Theming\Assets;

use App\Theming\ThemeRegistry;
use Illuminate\Http\Response;

final class ThemeAssetDelivery
{
    public function __construct(
        private readonly ThemeRegistry $registry,
        private readonly ThemePackage $packages,
    ) {}

    public function response(string $slug, string $revision, string $path): Response
    {
        return $this->registry->locked(function () use ($slug, $revision, $path): Response {
            abort_unless(\strlen($slug) <= 64 && preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $slug) === 1, 404);
            $theme = $this->registry->get($slug);
            abort_if($theme === null, 404);
            $asset = $this->packages->read($theme, $revision, $path);
            abort_if($asset === null, 404);

            return response($asset?->bytes, 200, [
                'Content-Type' => $asset?->contentType,
                'Content-Length' => (string) \strlen($asset?->bytes),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=31536000, immutable',
                'ETag' => '"'.hash('sha256', $asset?->bytes).'"',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            ]);
        }, shared: true);
    }
}
