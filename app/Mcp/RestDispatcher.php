<?php

declare(strict_types=1);

namespace App\Mcp;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;

/**
 * Runs a request to /api/v1 inside the current one, so an MCP tool passes the same permissions, validation and
 * locks as a script. The kernel is needed instead of the router, because global middleware normalizes the input.
 */
final readonly class RestDispatcher
{
    /** Proxy data stays identical, because TrustProxies stores what it trusts in static state. */
    private const array FORWARDED_SERVER_KEYS = [
        'REMOTE_ADDR',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED_HOST',
        'HTTP_X_FORWARDED_PORT',
        'HTTP_X_FORWARDED_PROTO',
    ];

    public function __construct(
        private Application $app,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Query for GET, JSON body otherwise
     * @param  array<string, string>  $headers
     */
    public function send(string $method, string $path, array $data = [], array $headers = []): RestResponse
    {
        /** @var Request $outer */
        $outer = $this->app->make('request');
        $inner = $this->request($outer, $method, $path, $data, $headers);

        // The guard would otherwise answer with the user object of the previous request.
        Auth::forgetGuards();

        try {
            $response = $this->app->make(Kernel::class)->handle($inner);
        } finally {
            $this->app->instance('request', $outer);
            Facade::clearResolvedInstance('request');
            Auth::forgetGuards();
        }

        $body = json_decode((string) $response->getContent(), true);
        $body = \is_array($body) ? $body : [];
        $retryAfter = $response->headers->get('Retry-After');

        return new RestResponse(
            $response->getStatusCode(),
            $body['data'] ?? null,
            (string) ($body['message'] ?? ''),
            $body['errors'] ?? null,
            $retryAfter === null ? null : (int) $retryAfter,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    private function request(Request $outer, string $method, string $path, array $data, array $headers): Request
    {
        $isRead = $method === 'GET';
        $inner = Request::create(
            $outer->getSchemeAndHttpHost().'/api/v1/'.ltrim($path, '/'),
            $method,
            $isRead ? $data : [],
            server: [
                ...array_intersect_key($outer->server->all(), array_flip(self::FORWARDED_SERVER_KEYS)),
                'CONTENT_TYPE' => 'application/json',
            ],
            // Without a body of its own the inner request would read the one of the MCP call.
            content: $isRead ? '' : json_encode((object) $data, JSON_THROW_ON_ERROR),
        );
        $inner->headers->set('Authorization', $outer->headers->get('Authorization'));
        $inner->headers->add($headers);

        return $inner;
    }
}
