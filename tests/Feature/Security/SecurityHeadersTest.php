<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /** Base64 SHA-256 of the only inline handler previews may run: event.preventDefault() */
    private const string PREVENT_DEFAULT_HASH = "'sha256-cwPror8N/Ds4hiaerviPOQ1rJd1zjNrEPnNZvr5x7Z8='";

    public function test_public_page_legal_page_and_public_404_forbid_foreign_origins_and_framing_without_cookies(): void
    {
        $page = Page::factory()->create(['slug' => 'alice', 'is_published' => true]);
        $imprint = Legal::create(['type' => LegalType::Imprint, 'company' => 'Test GmbH']);
        $page->legals()->attach($imprint);
        $imprint->forceFill(['instance_wide' => true])->save();

        foreach (['/alice' => 200, '/alice/imprint' => 200, '/imprint' => 200, '/agb' => 404, '/missing-page' => 404] as $path => $status) {
            $response = $this->get($path)->assertStatus($status)->assertHeaderMissing('Set-Cookie');
            $policy = $this->policy($response);

            $this->assertSame(["'self'", "'unsafe-eval'"], $policy['script-src'], $path);
            $this->assertSame(["'none'"], $policy['frame-ancestors'], $path);
            $this->assertSame(["'self'"], $policy['default-src'], $path);
            $this->assertSame(["'self'", 'data:'], $policy['img-src'], $path);
            $this->assertSame(["'self'"], $policy['font-src'], $path);
            $this->assertSame(["'self'"], $policy['media-src'], $path);
            $this->assertSame(["'self'"], $policy['connect-src'], $path);
            $this->assertSame(["'none'"], $policy['object-src'], $path);
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_preview_may_only_be_framed_by_the_dashboard_and_allows_exactly_the_prevent_default_handler(): void
    {
        config(['app.url' => 'https://pages.example']);
        $admin = User::factory()->superadmin()->create();
        Page::factory()->create(['slug' => 'alice']);

        $response = $this->actingAs($admin)->get('/preview/alice')->assertOk();
        $policy = $this->policy($response);

        $this->assertSame(["'self'"], $policy['frame-ancestors']);
        $this->assertSame(["'self'", "'unsafe-eval'", "'unsafe-hashes'", self::PREVENT_DEFAULT_HASH], $policy['script-src']);
        $this->assertSame(["'self'", 'data:', 'https://pages.example'], $policy['img-src']);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_dashboard_shell_allows_neither_eval_nor_inline_scripts_nor_framing(): void
    {
        config(['app.url' => 'https://pages.example']);
        $response = $this->get('/dashboard/login')->assertOk();
        $policy = $this->policy($response);

        $this->assertSame(["'self'"], $policy['script-src']);
        $this->assertSame(["'none'"], $policy['frame-ancestors']);
        $this->assertSame(["'self'"], $policy['frame-src']);
        $this->assertSame(["'self'", 'data:', 'blob:', 'https://pages.example'], $policy['img-src']);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_no_policy_allows_inline_scripts_and_only_the_preview_carries_the_handler_hash(): void
    {
        $admin = User::factory()->superadmin()->create();
        Page::factory()->create(['slug' => 'alice', 'is_published' => true]);

        $policies = [
            'public' => $this->get('/alice')->headers->get('Content-Security-Policy'),
            'dashboard' => $this->get('/dashboard/login')->headers->get('Content-Security-Policy'),
            'preview' => $this->actingAs($admin)->get('/preview/alice')->headers->get('Content-Security-Policy'),
        ];

        foreach ($policies as $surface => $policy) {
            $this->assertIsString($policy, $surface);
            $directives = $this->parse($policy);
            $this->assertArrayHasKey('script-src', $directives, $surface);
            $this->assertNotContains("'unsafe-inline'", $directives['script-src'], $surface);
            $this->assertArrayNotHasKey('script-src-attr', $directives, $surface);
            $this->assertArrayNotHasKey('script-src-elem', $directives, $surface);
            $this->assertSame($surface === 'preview', str_contains($policy, self::PREVENT_DEFAULT_HASH), $surface);
        }
        $this->assertStringNotContainsString("'unsafe-eval'", $policies['dashboard']);
    }

    public function test_only_local_stateful_pages_allow_the_vite_nonce_for_development_scripts(): void
    {
        $admin = User::factory()->superadmin()->create();
        Page::factory()->create(['slug' => 'alice', 'is_published' => true]);
        $this->assertStringNotContainsString("'nonce-", (string) $this->actingAs($admin)->get('/preview/alice')->headers->get('Content-Security-Policy'));

        $this->app->detectEnvironment(fn (): string => 'local');
        foreach (['/preview/alice', '/dashboard/login'] as $path) {
            $policy = $this->policy($this->actingAs($admin)->get($path)->assertOk());
            $this->assertContains("'nonce-".Vite::cspNonce()."'", $policy['script-src'], $path);
        }
        $this->assertStringNotContainsString("'nonce-", (string) $this->get('/alice')->headers->get('Content-Security-Policy'));
    }

    public function test_appearance_script_is_served_as_javascript(): void
    {
        $this->get('/dashboard-assets/appearance.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
    }

    public function test_strict_transport_security_is_sent_only_over_https_with_a_one_year_max_age(): void
    {
        Page::factory()->create(['slug' => 'alice', 'is_published' => true]);

        $this->get('http://localhost/alice')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/alice')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('https://localhost/dashboard/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_link_redirect_keeps_its_referrer_policy_without_cookies(): void
    {
        $link = Link::factory()->for(Page::factory()->create(['is_published' => true]))->create(['url' => 'https://example.com']);

        $this->get('/go/'.$link->id)
            ->assertRedirect('https://example.com')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderMissing('Set-Cookie');
    }

    /**
     * @return array<string, list<string>>
     */
    private function policy(TestResponse $response): array
    {
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertIsString($policy, 'Content-Security-Policy header is missing.');

        return $this->parse($policy);
    }

    /**
     * @return array<string, list<string>>
     */
    private function parse(string $policy): array
    {
        $directives = [];
        foreach (array_filter(array_map(trim(...), explode(';', $policy))) as $directive) {
            $parts = preg_split('/\s+/', $directive);
            $directives[array_shift($parts)] = $parts;
        }

        return $directives;
    }
}
