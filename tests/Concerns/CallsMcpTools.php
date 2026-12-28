<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;
use SensitiveParameter;

trait CallsMcpTools
{
    /** @param array<string, mixed> $params */
    protected function mcp(#[SensitiveParameter] string $token, string $method, array $params = [], string $origin = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson($origin.'/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => (object) $params,
        ]);
    }

    /** @param array<string, mixed> $arguments */
    protected function callTool(#[SensitiveParameter] string $token, string $name, array $arguments = [], string $origin = ''): TestResponse
    {
        return $this->mcp($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments], $origin);
    }
}
