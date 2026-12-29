<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Http\Middleware\LockOwnershipContext;
use App\Mcp\RestDispatcher;
use App\Mcp\RestResponse;
use App\Models\Page;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class RestDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_read_does_not_fall_back_to_the_body_of_the_outer_request(): void
    {
        $source = null;
        $this->mock(Kernel::class)->shouldReceive('handle')->once()->andReturnUsing(function (Request $request) use (&$source): Response {
            $source = stream_get_meta_data($request->getContent(true))['uri'];

            return new Response;
        });

        app(RestDispatcher::class)->send('GET', 'pages');

        // Without a body of its own the request reads php://input, which PHPUnit leaves empty and a server fills.
        $this->assertSame('php://temp', $source);
    }

    public function test_the_outer_request_is_restored_after_success_and_refusal(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $outer = $this->outerRequest($owner);
        $rest = app(RestDispatcher::class);

        $this->assertSame(200, $rest->send('GET', 'pages')->status);
        $this->assertSame($outer, request());

        $missing = $rest->send('GET', 'pages/missing-page');
        $this->assertSame(404, $missing->status);
        $this->assertSame($outer, request());

        $invalid = $this->savePage($rest, $page, ['title' => 5]);
        $this->assertSame(422, $invalid->status);
        $this->assertArrayHasKey('profile.title', $invalid->errors);
        $this->assertSame($outer, request());
        $this->assertSame('http://localhost/api/mcp', url()->current());
    }

    public function test_a_write_works_after_one_that_raised_the_owners_authentication_version(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'auth.version', LockOwnershipContext::class])
            ->post('/api/v1/raise-version', fn (Request $request) => User::query()->whereKey($request->user()->id)->increment('authentication_version'));
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this->outerRequest($owner);
        $rest = app(RestDispatcher::class);

        // The outer request has already signed the user in, like the MCP endpoint does.
        Auth::shouldUse('sanctum');
        $this->assertTrue(Auth::user()->is($owner));

        $this->assertSame(200, $rest->send('POST', 'raise-version')->status);
        $this->assertSame(200, $this->savePage($rest, $page, ['title' => 'Changed'])->status);
        $this->assertSame(2, Auth::user()->authentication_version);
    }

    public function test_input_is_normalized_like_in_a_real_request(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'bio' => 'Old']);
        $this->outerRequest($owner);

        $this->savePage(app(RestDispatcher::class), $page, ['bio' => '', 'title' => '  Trimmed ']);

        $this->assertNull($page->refresh()->bio);
        $this->assertSame('Trimmed', $page->title);
    }

    private function outerRequest(User $user): Request
    {
        $request = Request::create('http://localhost/api/mcp', 'POST');
        $request->headers->set('Authorization', 'Bearer '.$user->createToken('test')->plainTextToken);
        $this->app->instance('request', $request);

        return $request;
    }

    /** @param array<string, mixed> $profile */
    private function savePage(RestDispatcher $rest, Page $page, array $profile): RestResponse
    {
        return $rest->send('PATCH', "pages/{$page->slug}/content", [
            'revisions' => ['profile' => $page->fresh()->profile_revision],
            'profile' => $profile,
        ], ['Idempotency-Key' => (string) Str::ulid()]);
    }
}
