<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\Page;
use App\Models\User;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class McpEndpointTest extends TestCase
{
    use CallsMcpTools;
    use RefreshDatabase;

    public function test_a_token_lists_and_calls_tools(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Page::factory()->create(['owner_user_id' => User::factory()->owner()->create()->id]);
        $token = $owner->createToken('test')->plainTextToken;

        $this->mcp($token, 'tools/list')
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJsonFragment(['name' => 'get_overview']);

        $this->callTool($token, 'get_overview')
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertJsonPath('result.isError', false)
            ->assertJsonCount(1, 'result.structuredContent.pages')
            ->assertJsonPath('result.structuredContent.pages.0.page', $page->slug);
    }

    public function test_a_write_raises_only_the_version_of_its_area(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id])->fresh();
        $token = $owner->createToken('test')->plainTextToken;

        $this->callTool($token, 'set_page_published', [
            'page' => $page->slug,
            'revisions' => ['profile' => $page->profile_revision],
            'published' => true,
        ])->assertOk()->assertJsonPath('result.isError', false);

        $saved = $page->fresh();
        $this->assertTrue($saved->is_published);
        $this->assertSame($page->profile_revision + 1, $saved->profile_revision);
        foreach (['design', 'links', 'support', 'legal'] as $area) {
            $this->assertSame($page->{$area.'_revision'}, $saved->{$area.'_revision'});
        }
    }

    public function test_requests_without_a_valid_sign_in_get_a_json_401(): void
    {
        $owner = User::factory()->owner()->create();
        $token = $owner->createToken('test')->plainTextToken;
        $owner->forceFill(['is_active' => false])->save();
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];

        foreach ([null, '999|unknown', $token] as $bearer) {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders();
            $headers = ['Accept' => '*/*', ...($bearer === null ? [] : ['Authorization' => 'Bearer '.$bearer])];

            $this->call('POST', '/api/mcp', server: $this->transformHeadersToServerVars([
                ...$headers,
                'Content-Type' => 'application/json',
            ]), content: json_encode($body))
                ->assertUnauthorized()
                ->assertHeaderMissing('Set-Cookie')
                ->assertJsonStructure(['data', 'message', 'errors']);
        }
    }

    public function test_switch_takes_effect_with_the_next_request_and_leaves_the_token_alone(): void
    {
        $owner = User::factory()->owner()->create();
        $token = $owner->createToken('test')->plainTextToken;
        $this->mcp($token, 'tools/list')->assertOk();

        $this->switchMcpServer(false);
        foreach ([$token, 'unknown'] as $bearer) {
            $this->mcp($bearer, 'tools/list')
                ->assertNotFound()
                ->assertHeaderMissing('Set-Cookie')
                ->assertJsonStructure(['data', 'message', 'errors']);
        }
        $this->getJson('/api/mcp')->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner)->flushHeaders()->getJson('/api/v1/api-tokens')->assertOk()->assertJsonPath('data.mcp_url', null);

        $this->switchMcpServer(true);
        $this->mcp($token, 'tools/list')->assertOk();
    }

    public function test_calls_are_limited_per_token(): void
    {
        $owner = User::factory()->owner()->create();
        $first = $owner->createToken('first')->plainTextToken;
        $second = $owner->createToken('second')->plainTextToken;

        for ($call = 0; $call < 120; $call++) {
            $this->mcp($first, 'ping')->assertOk();
        }

        $this->mcp($first, 'ping')->assertTooManyRequests()->assertJsonStructure(['data', 'message', 'errors']);
        $this->mcp($second, 'ping')->assertOk();
    }
}
