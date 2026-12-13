<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;
use App\Services\LegalService;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class InstanceLegalPageTest extends TestCase
{
    use RefreshDatabase;

    private const string GRADIENT = 'linear-gradient(to bottom, #c70036, #333333)';

    public function test_imprint_is_served_without_page_header_or_cookie(): void
    {
        $this->instanceWide(Legal::create(['type' => LegalType::Imprint, 'company' => 'Instance GmbH', 'address' => 'Street 1', 'email' => 'operator@example.com']));

        $response = $this->withHeader('Accept-Language', 'de-DE')->get('/imprint')
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertSee('<title>Impressum // madlink</title>', false)
            ->assertSee(self::GRADIENT, false)
            ->assertSee('<link rel="canonical" href="'.url('/imprint').'">', false)
            ->assertDontSee('class="legal-profile"', false)
            ->assertSeeText('Instance GmbH');
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $this->assertStringContainsString('<h1>Impressum</h1>', $response->getContent());
    }

    public function test_privacy_policy_is_served_in_its_instance_variant(): void
    {
        $this->instanceWide(app(LegalService::class)->createLegal(['type' => LegalType::PrivacyPolicy->value, 'privacy_config' => ['company' => 'Instance GmbH', 'email' => 'operator@example.com']]));

        foreach (['de-DE' => 'Datenschutz', 'en-US' => 'Privacy Policy'] as $language => $label) {
            $response = $this->withHeader('Accept-Language', $language)->get('/data-privacy')
                ->assertOk()
                ->assertHeaderMissing('Set-Cookie')
                ->assertSee("<title>{$label} // madlink</title>", false)
                ->assertSee("<h1>{$label}</h1>", false)
                ->assertSee((string) config('session.cookie'), false)
                ->assertDontSee($language === 'de-DE' ? 'Seitenaufrufe und Linkklicks' : 'Page views and link clicks');
            $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        }
    }

    public function test_german_aliases_redirect_permanently_even_without_assignment(): void
    {
        $this->get('/impressum')->assertRedirect(url('/imprint'))->assertStatus(301)->assertHeaderMissing('Set-Cookie');
        $this->get('/datenschutz')->assertRedirect(url('/data-privacy'))->assertStatus(301)->assertHeaderMissing('Set-Cookie');
    }

    public function test_unassigned_and_unsupported_paths_are_not_found_without_cookie(): void
    {
        $terms = Legal::create(['type' => LegalType::TermsOfService, 'content_markdown' => 'Terms']);
        $this->instanceWide($terms);

        foreach (['/imprint', '/data-privacy', '/tos', '/agb', '/cancellation-policy', '/widerruf'] as $path) {
            $this->get($path)->assertNotFound()->assertHeaderMissing('Set-Cookie');
        }
    }

    public function test_assigned_privacy_policy_that_is_not_deliverable_is_not_found(): void
    {
        $this->instanceWide(Legal::create(['type' => LegalType::PrivacyPolicy]));

        $this->get('/data-privacy')->assertNotFound()->assertHeaderMissing('Set-Cookie');
    }

    public function test_external_instance_text_redirects_to_its_target(): void
    {
        $this->instanceWide(Legal::create(['type' => LegalType::PrivacyPolicy, 'external_url' => 'https://lawyer.example.com/privacy']));

        $this->get('/data-privacy')->assertRedirect('https://lawyer.example.com/privacy')->assertStatus(302)->assertHeaderMissing('Set-Cookie');
    }

    public function test_dashboard_cookies_sent_along_do_not_start_a_session(): void
    {
        $this->instanceWide(Legal::create(['type' => LegalType::Imprint, 'company' => 'Instance GmbH']));

        $this->withUnencryptedCookies([(string) config('session.cookie') => 'existing-session', 'XSRF-TOKEN' => 'token'])
            ->get('/imprint')
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_page_legal_routes_keep_working_next_to_the_instance_routes(): void
    {
        $page = Page::factory()->create(['slug' => 'alice']);
        $imprint = Legal::create(['type' => LegalType::Imprint, 'company' => 'Alice Ltd', 'address' => 'Street 1', 'email' => 'alice@example.com']);
        $page->legals()->attach($imprint);

        $this->get('/alice/imprint')->assertOk()->assertSee('class="legal-profile"', false)->assertSeeText('Alice Ltd');
        $this->get('/alice')->assertOk();
        $this->get('/imprint')->assertNotFound();
    }

    public function test_generated_privacy_policy_keeps_its_page_variant_on_a_page(): void
    {
        $page = Page::factory()->create(['slug' => 'alice']);
        $legal = app(LegalService::class)->createLegal(['type' => LegalType::PrivacyPolicy->value, 'privacy_config' => ['company' => 'Shared Ltd']]);
        $page->legals()->attach($legal);
        $this->instanceWide($legal);

        $this->withHeader('Accept-Language', 'de-DE')->get('/alice/data-privacy')
            ->assertOk()
            ->assertSee('Seitenaufrufe und Linkklicks')
            ->assertDontSee((string) config('session.cookie'), false);
        $this->withHeader('Accept-Language', 'de-DE')->get('/data-privacy')
            ->assertOk()
            ->assertDontSee('Seitenaufrufe und Linkklicks')
            ->assertSee((string) config('session.cookie'), false);
    }

    private function instanceWide(Legal $legal): void
    {
        $legal->forceFill(['instance_wide' => true])->save();
    }
}
