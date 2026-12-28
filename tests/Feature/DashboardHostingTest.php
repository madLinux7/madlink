<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Application;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class DashboardHostingTest extends TestCase
{
    use CallsMcpTools;
    use RefreshDatabase;

    private const string PUBLIC_ORIGIN = 'https://madl.ink';

    private const string DASHBOARD_ORIGIN = 'https://dashboard.madl.ink';

    public function createApplication(): Application
    {
        $previous = $_SERVER;
        $_SERVER['APP_URL'] = self::PUBLIC_ORIGIN;
        $_SERVER['DASHBOARD_URL'] = self::DASHBOARD_ORIGIN.'/';
        $_SERVER['SESSION_DOMAIN'] = '.madl.ink';

        try {
            return parent::createApplication();
        } finally {
            $_SERVER = $previous;
        }
    }

    public function test_dashboard_infrastructure_is_rejected_without_cookies_on_the_public_host(): void
    {
        $this->withHeader('Origin', self::DASHBOARD_ORIGIN);

        foreach (['/api/v1/me', '/api/v1/unknown', '/sanctum/csrf-cookie', '/preview/dashboard', '/dashboard-assets/favicon.svg', '/dashboard/login'] as $path) {
            $this->get(self::PUBLIC_ORIGIN.$path)->assertNotFound()->assertHeaderMissing('Set-Cookie');
        }

        $this->options(self::PUBLIC_ORIGIN.'/api/v1/me', [], ['Access-Control-Request-Method' => 'GET'])
            ->assertNotFound()->assertHeaderMissing('Set-Cookie');

        $this->getJson(self::DASHBOARD_ORIGIN.'/api/v1/health')->assertOk();
        $this->getJson(self::DASHBOARD_ORIGIN.'/api/v1/unknown')->assertNotFound();
        $this->get(self::DASHBOARD_ORIGIN.'/dashboard-assets/assets/missing.js')->assertNotFound();
        $this->get(self::DASHBOARD_ORIGIN.'/preview/dashboard')->assertForbidden();

        $csrf = $this->get(self::DASHBOARD_ORIGIN.'/sanctum/csrf-cookie')->assertNoContent();
        foreach ($csrf->headers->getCookies() as $cookie) {
            $this->assertEmpty($cookie->getDomain());
        }
        $csrf->assertCookie('XSRF-TOKEN');

        $this->getJson(self::DASHBOARD_ORIGIN.'/api/v1/auth/passkeys/options')->assertOk();
        $this->assertSame('madl.ink', config('passkeys.relying_party_id'));
        $this->assertSame([self::DASHBOARD_ORIGIN], config('passkeys.allowed_origins'));
    }

    public function test_dashboard_slug_can_be_created_renamed_and_served_on_the_public_host(): void
    {
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)
            ->postJson(self::DASHBOARD_ORIGIN.'/api/v1/pages', ['slug' => 'dashboard'])
            ->assertCreated()
            ->assertJsonPath('data.public_url', self::PUBLIC_ORIGIN.'/dashboard');

        $this->putJson(self::DASHBOARD_ORIGIN.'/api/v1/pages/dashboard', ['slug' => 'free-slug'])->assertOk();
        $this->putJson(self::DASHBOARD_ORIGIN.'/api/v1/pages/free-slug', ['slug' => 'dashboard', 'is_published' => true])->assertOk();

        $page = Page::query()->where('slug', 'dashboard')->firstOrFail();
        $page->legals()->attach(Legal::create(['type' => LegalType::Imprint, 'company' => 'Test GmbH']));

        $this->get(self::PUBLIC_ORIGIN.'/dashboard')->assertOk()
            ->assertSee(self::PUBLIC_ORIGIN.'/dashboard/imprint')->assertHeaderMissing('Set-Cookie');
        $this->get(self::PUBLIC_ORIGIN.'/dashboard/imprint')->assertOk()
            ->assertSee('Test GmbH')->assertHeaderMissing('Set-Cookie');
        $this->get(self::PUBLIC_ORIGIN.'/dashboard/impressum')->assertRedirect(self::PUBLIC_ORIGIN.'/dashboard/imprint')
            ->assertHeaderMissing('Set-Cookie');
        $this->get(self::PUBLIC_ORIGIN.'/missing/imprint')->assertNotFound()->assertHeaderMissing('Set-Cookie');
    }

    public function test_health_check_answers_on_every_host_without_cookies(): void
    {
        $this->withHeader('Origin', self::DASHBOARD_ORIGIN);

        foreach ([self::PUBLIC_ORIGIN, self::DASHBOARD_ORIGIN, 'http://127.0.0.1:8080', 'http://app:8080'] as $origin) {
            $this->getJson($origin.'/api/v1/health')->assertOk()->assertHeaderMissing('Set-Cookie');
        }
    }

    public function test_up_is_an_ordinary_page_slug_on_the_public_host(): void
    {
        $this->get(self::PUBLIC_ORIGIN.'/up')->assertNotFound()->assertHeaderMissing('Set-Cookie');

        Page::factory()->create(['slug' => 'up', 'is_published' => true, 'title' => 'Up Page']);

        $this->get(self::PUBLIC_ORIGIN.'/up')->assertOk()->assertSee('Up Page')->assertHeaderMissing('Set-Cookie');
    }

    public function test_routes_on_the_dashboard_host_do_not_shadow_public_slugs(): void
    {
        foreach (['api', 'sanctum', 'preview', 'dashboard-assets'] as $slug) {
            $page = Page::factory()->create(['slug' => $slug, 'is_published' => true]);
            $page->legals()->attach(Legal::create(['type' => LegalType::Imprint, 'company' => 'Test GmbH']));

            $this->get(self::PUBLIC_ORIGIN.'/'.$slug)->assertOk()->assertHeaderMissing('Set-Cookie');
            $this->get(self::PUBLIC_ORIGIN.'/'.$slug.'/imprint')->assertOk()->assertHeaderMissing('Set-Cookie');
        }
    }

    public function test_media_usage_links_have_the_respective_public_and_dashboard_origins(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'slug' => 'dashboard', 'is_published' => true]);
        $media = Media::query()->create([
            'account_owner_id' => $owner->id,
            'disk' => 'local',
            'path' => 'uploads/fixture.png',
            'display_name' => 'fixture.png',
            'mime_type' => 'image/png',
            'bytes' => 10,
        ]);
        $media->usages()->create(['page_id' => $page->id, 'kind' => 'profile-image', 'slot' => 'profile']);

        $this->actingAs($owner)
            ->getJson(self::DASHBOARD_ORIGIN.'/api/v1/account/media/'.$media->id)
            ->assertOk()
            ->assertJsonPath('data.usages.0.public_url', self::PUBLIC_ORIGIN.'/dashboard')
            ->assertJsonPath('data.usages.0.editor_url', self::DASHBOARD_ORIGIN.'/pages/dashboard/profile');
    }

    public function test_security_policies_name_the_configured_dashboard_and_public_origins(): void
    {
        $admin = User::factory()->superadmin()->create();
        Page::factory()->create(['slug' => 'alice', 'is_published' => true]);

        $dashboard = $this->get(self::DASHBOARD_ORIGIN.'/login')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
            ->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("img-src 'self' data: blob: ".self::PUBLIC_ORIGIN.';', $dashboard);
        $this->assertStringContainsString("frame-ancestors 'none'", $dashboard);

        $preview = $this->actingAs($admin)->get(self::DASHBOARD_ORIGIN.'/preview/alice')->assertOk()
            ->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('frame-ancestors '.self::DASHBOARD_ORIGIN, $preview);
        $this->assertStringContainsString("img-src 'self' data: ".self::PUBLIC_ORIGIN.';', $preview);

        $public = $this->get(self::PUBLIC_ORIGIN.'/alice')->assertOk()->assertHeaderMissing('Set-Cookie')
            ->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $public);
        $this->assertStringNotContainsString(self::DASHBOARD_ORIGIN, $public);

        $this->get(self::DASHBOARD_ORIGIN.'/dashboard-assets/appearance.js')->assertOk()
            ->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
    }

    public function test_mail_links_start_on_the_dashboard_origin(): void
    {
        $user = User::factory()->create(['email' => 'recipient@example.com']);
        $invite = (new InvitationNotification('unused', 'invitation-token'))->toMail($user);
        $reset = (new ResetPassword('reset-token'))->toMail($user);

        $this->assertSame(self::DASHBOARD_ORIGIN.'/invitation?token=invitation-token', $invite->actionUrl);
        $this->assertSame(self::DASHBOARD_ORIGIN.'/reset-password?token=reset-token&email=recipient%40example.com', $reset->actionUrl);
    }

    public function test_instance_legal_addresses_point_to_the_public_host(): void
    {
        $imprint = Legal::create(['name' => 'Imprint', 'type' => LegalType::Imprint, 'company' => 'Company', 'address' => 'Street 1', 'email' => 'imprint@example.com']);
        $imprint->forceFill(['instance_wide' => true])->save();

        $this->getJson(self::DASHBOARD_ORIGIN.'/api/v1/instance-legals')
            ->assertOk()
            ->assertJsonPath('data.imprint', self::PUBLIC_ORIGIN.'/imprint')
            ->assertJsonPath('data.privacy_policy', null);
    }

    public function test_instance_legal_pages_live_on_the_public_host_and_legal_paths_stay_reserved(): void
    {
        $imprint = Legal::create(['name' => 'Imprint', 'type' => LegalType::Imprint, 'company' => 'Company', 'address' => 'Street 1', 'email' => 'imprint@example.com']);
        $imprint->forceFill(['instance_wide' => true])->save();

        $this->get(self::PUBLIC_ORIGIN.'/imprint')->assertOk()->assertHeaderMissing('Set-Cookie')->assertSeeText('Company');
        $this->get(self::PUBLIC_ORIGIN.'/impressum')->assertRedirect(self::PUBLIC_ORIGIN.'/imprint')->assertHeaderMissing('Set-Cookie');
        $this->get(self::DASHBOARD_ORIGIN.'/imprint')->assertDontSeeText('Company');

        $this->actingAs(User::factory()->superadmin()->create())
            ->postJson(self::DASHBOARD_ORIGIN.'/api/v1/pages', ['slug' => 'Impressum'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_the_mcp_endpoint_and_its_inner_requests_run_only_on_the_dashboard_host(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $token = $owner->createToken('test')->plainTextToken;

        $this->callTool($token, 'get_overview', origin: self::DASHBOARD_ORIGIN)
            ->assertOk()
            ->assertJsonPath('result.structuredContent.pages.0.url', self::PUBLIC_ORIGIN.'/'.$page->slug);
        $this->callTool($token, 'get_overview', origin: self::PUBLIC_ORIGIN)
            ->assertNotFound()
            ->assertHeaderMissing('Set-Cookie');
    }
}
