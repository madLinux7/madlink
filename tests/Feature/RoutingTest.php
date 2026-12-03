<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class RoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_returns_404(): void
    {
        $this->get('/')->assertNotFound();
    }

    public function test_requests_through_the_proxy_use_forwarded_https_details(): void
    {
        $this
            ->withServerVariables([
                'HTTP_X_FORWARDED_FOR' => '203.0.113.1',
                'HTTP_X_FORWARDED_HOST' => 'madl.ink',
                'HTTP_X_FORWARDED_PORT' => '443',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'REMOTE_ADDR' => '172.18.0.2',
            ])
            ->getJson('/api/v1/health')
            ->assertOk();

        $request = $this->app['request'];

        $this->assertSame('madl.ink', $request->getHost());
        $this->assertTrue($request->isSecure());
    }

    public function test_health_check_answers_without_cookies(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'ok'], 'message' => 'Success', 'errors' => null])
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_up_is_an_ordinary_page_slug(): void
    {
        $this->get('/up')->assertNotFound();

        Page::factory()->create(['slug' => 'up', 'is_published' => true, 'title' => 'Up Page']);

        $this->get('/up')->assertOk()->assertSee('Up Page');
    }

    public function test_slug_returns_page(): void
    {
        $user = User::factory()->create();
        Page::factory()->create([
            'slug' => 'alice',
            'is_published' => true,
            'title' => 'Alice Page',
        ]);

        $response = $this->get('/alice');

        $response->assertOk();
        $response->assertSee('Alice Page');
    }

    public function test_dashboard_route_works(): void
    {
        // Dashboard route should resolve (not fall through to the page catch-all)
        $response = $this->get('/dashboard');
        $this->assertNotEquals(301, $response->getStatusCode());
    }

    public function test_dashboard_assets_follow_the_dashboard_shell_to_any_host_in_default_mode(): void
    {
        foreach (['/dashboard/login', '/dashboard-assets/assets/index.js'] as $path) {
            $route = Route::getRoutes()->match(Request::create('http://other.test'.$path));
            $this->assertSame(DashboardController::class, ltrim($route->getControllerClass(), '\\'), $path);
        }
    }

    public function test_preview_route_works(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'mypage']);

        $this->actingAs($user)->get('/preview/mypage')->assertOk();
    }

    public function test_renders_twitch_social_link_icon(): void
    {
        $user = User::factory()->create();
        Page::factory()->create([
            'slug' => 'twitchpage',
            'is_published' => true,
            'social_links' => [
                ['platform' => 'twitch', 'url' => 'https://twitch.tv/mychannel'],
            ],
        ]);

        $response = $this->get('/twitchpage');

        $response->assertOk();
        $response->assertSee('title="Twitch"', false);
        $response->assertSee('M11.571 4.714h1.715v5.143H11.57zm4.715 0H18v5.143h-1.714z', false);
    }

    public function test_renders_snapchat_social_link_icon(): void
    {
        $user = User::factory()->create();
        Page::factory()->create([
            'slug' => 'snapchatpage',
            'is_published' => true,
            'social_links' => [
                ['platform' => 'snapchat', 'url' => 'https://snapchat.com/add/myuser'],
            ],
        ]);

        $response = $this->get('/snapchatpage');

        $response->assertOk();
        $response->assertSee('title="Snapchat"', false);
        $response->assertSee('M12.206.793c.99 0 4.347.276 5.93', false);
    }
}
