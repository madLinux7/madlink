<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\GlobalSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use SensitiveParameter;

trait CallsMcpTools
{
    /** Laravel calls this once the database is ready. */
    protected function setUpCallsMcpTools(): void
    {
        $this->switchMcpServer(true);
    }

    protected function switchMcpServer(bool $enabled): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => GlobalSetting::McpServer->value], ['value' => $enabled ? 'true' : 'false']);
    }

    /** @param array<string, mixed> $params */
    protected function mcp(#[SensitiveParameter] string $token, string $method, array $params = [], string $origin = ''): TestResponse
    {
        // Octane drops both after every request.
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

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

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function toolResult(#[SensitiveParameter] string $token, string $name, array $arguments = []): array
    {
        $response = $this->callTool($token, $name, $arguments)->assertOk();
        $this->assertFalse($response->json('result.isError'), $response->content());

        return $response->json('result.structuredContent');
    }

    /** @param array<string, mixed> $arguments */
    protected function toolRefusal(#[SensitiveParameter] string $token, string $name, array $arguments = []): string
    {
        $response = $this->callTool($token, $name, $arguments)->assertOk();
        $this->assertTrue($response->json('result.isError'), $response->content());

        return $response->json('result.content.0.text');
    }

    /** @return list<string> */
    protected function toolNames(#[SensitiveParameter] string $token): array
    {
        return $this->mcp($token, 'tools/list')->assertOk()->json('result.tools.*.name');
    }
}
