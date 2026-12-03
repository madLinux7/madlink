<?php

declare(strict_types=1);

use Illuminate\Support\Env;

$origin = Env::getRepository()->get('DASHBOARD_URL') ?? '';
$parts = $origin === '' ? [] : parse_url($origin);
$appHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
$host = strtolower($parts['host'] ?? '');

$error = null;
if ($origin !== '') {
    $error = match (true) {
        isset($parts['user']) || isset($parts['pass']) => 'credentials are not allowed',
        isset($parts['query']) => 'a query string is not allowed',
        isset($parts['fragment']) => 'a fragment is not allowed',
        ! in_array($parts['path'] ?? '', ['', '/'], true) => 'the path must be empty or /',
        ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) => 'the scheme must be HTTP or HTTPS',
        config('app.env') === 'production' && strtolower($parts['scheme']) !== 'https' => 'HTTPS is required in production',
        ($parts['port'] ?? null) === 0 => 'the port must be between 1 and 65535',
        $host === '' || ! filter_var($origin, FILTER_VALIDATE_URL) || str_contains($origin, '\\') => 'expected an absolute URL with a valid host and port',
        rtrim($host, '.') === rtrim($appHost, '.') => 'the host must differ from APP_URL',
        str_ends_with($host, '.') => 'the host must omit the trailing dot',
        default => null,
    };

    if ($error === null) {
        $scheme = strtolower($parts['scheme']);
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = $parts['port'] ?? $defaultPort;
        $authority = $host.($port === $defaultPort ? '' : ':'.$port);
        $origin = $scheme.'://'.$authority;
    }
}

return [
    'error' => $error,
    'origin' => isset($authority) ? $origin : null,
    'host' => $host === '' ? null : $host,
    'authority' => $authority ?? null,
    'path' => $origin === '' ? '/dashboard' : '',
    'instance' => env('MADLINK_DASHBOARD_INSTANCE'),
];
