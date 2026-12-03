<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to HTML responses of the public pages, the page preview and the dashboard shell.
 *
 * A response that already carries a Content-Security-Policy (theme assets, media) keeps it. The middleware reads
 * and sets no cookies, so it is safe on the cookieless public route group.
 */
final class SecurityHeaders
{
    /**
     * SHA-256 of `event.preventDefault()`, the only inline handler core components and themes emit, in previews only.
     */
    private const string PREVIEW_LINK_GUARD_HASH = "'sha256-cwPror8N/Ds4hiaerviPOQ1rJd1zjNrEPnNZvr5x7Z8='";

    private const string HSTS = 'max-age=31536000';

    /**
     * @param  'public'|'app'  $surface  `app` covers the stateful web routes: the preview and the dashboard shell.
     */
    public function handle(Request $request, Closure $next, string $surface = 'app'): Response
    {
        // Local development tools inject inline scripts into stateful pages (Laravel Boost's browser
        // logger); they carry Vite's nonce. Production pages never get one.
        $nonce = $surface === 'app' && app()->isLocal() ? Vite::useCspNonce() : null;

        /** @var Response $response */
        $response = $next($request);

        if (! str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return $response;
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy(match (true) {
                $surface === 'public' => 'public',
                $request->is('preview/*') => 'preview',
                default => 'dashboard',
            }, $nonce));
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }

    /**
     * @param  'public'|'preview'|'dashboard'  $surface
     * @param  string|null  $nonce  Only set in local development.
     */
    private function policy(string $surface, ?string $nonce): string
    {
        // Storage URLs (QR codes, favicons, temporary uploads) are absolute APP_URL URLs, which differ from the
        // request origin behind a dedicated dashboard host or the dashboard's Vite dev server.
        $publicOrigin = ' '.$this->origin((string) config('app.url'));

        $directives = match ($surface) {
            'public' => [
                'script-src' => "'self' 'unsafe-eval'",
                'img-src' => "'self' data:",
                'media-src' => "'self'",
                'frame-ancestors' => "'none'",
            ],
            'preview' => [
                'script-src' => "'self' 'unsafe-eval' 'unsafe-hashes' ".self::PREVIEW_LINK_GUARD_HASH,
                'img-src' => "'self' data:".$publicOrigin,
                'media-src' => "'self'".$publicOrigin,
                'frame-ancestors' => config('dashboard.origin') ?? "'self'",
            ],
            'dashboard' => [
                'script-src' => "'self'",
                'img-src' => "'self' data: blob:".$publicOrigin,
                'media-src' => "'self' blob:".$publicOrigin,
                'frame-src' => "'self'",
                'frame-ancestors' => "'none'",
            ],
        };

        $directives = [
            'default-src' => "'self'",
            'style-src' => "'self' 'unsafe-inline'",
            'font-src' => "'self'",
            'connect-src' => "'self'",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            ...$directives,
        ];
        if ($nonce !== null) {
            $directives['script-src'] .= " 'nonce-{$nonce}'";
        }

        return implode('; ', array_map(
            static fn (string $name, string $sources): string => $name.' '.$sources,
            array_keys($directives),
            $directives,
        ));
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').$port;
    }
}
