<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PublicPageLegalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->page = Page::factory()->create([
            'slug' => 'test-page',
            'is_published' => true,
        ]);
    }

    public function test_public_page_renders_assigned_legal_footer_links(): void
    {
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Test GmbH',
            'address' => 'Berlin',
            'email' => 'test@example.com',
        ]);
        $this->page->legals()->attach($imprint->id);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
        $response->assertSeeText('Impressum');
    }

    public function test_public_page_renders_multiple_legal_types(): void
    {
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Test GmbH',
        ]);
        $privacy = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'privacy_config' => ['company' => 'Hetzner'],
            'content_html' => '<h2>Datenschutzerklärung</h2>',
        ]);
        $this->page->legals()->attach([$imprint->id, $privacy->id]);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
        $response->assertSeeText('Impressum');
        $response->assertSeeText('Datenschutz');
    }

    public function test_public_page_renders_legal_footer_links_in_canonical_order(): void
    {
        $legals = collect([
            LegalType::CancellationPolicy,
            LegalType::TermsOfService,
            LegalType::PrivacyPolicy,
            LegalType::Imprint,
        ])->map(fn (LegalType $type) => Legal::create([
            'type' => $type,
            'external_url' => 'https://example.com/'.$type->value,
        ]));

        $this->page->legals()->attach($legals->pluck('id'));

        $this
            ->withHeader('Accept-Language', 'en-US')
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSeeInOrder([
                'Imprint',
                'Privacy Policy',
                'Terms of Service',
                'Cancellation Policy',
            ]);
    }

    public function test_public_page_no_legal_does_not_crash(): void
    {
        // No legals assigned — page should still render without errors.
        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
    }

    public function test_external_url_legal_renders_anchor_link(): void
    {
        $privacy = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'external_url' => 'https://external.example.com/datenschutz',
        ]);
        $this->page->legals()->attach($privacy->id);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
        $response->assertSee('https://external.example.com/datenschutz', false);
        $response->assertSee('target="_blank"', false);
        $response->assertSee('rel="noopener"', false);
    }

    public function test_public_page_does_not_set_session_cookie(): void
    {
        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
        $cookie = $response->headers->get('Set-Cookie');
        $this->assertNull($cookie, 'Public page must not send Set-Cookie header.');
    }

    public function test_unpublished_page_returns_404(): void
    {
        $this->page->update(['is_published' => false]);

        $this->get("/{$this->page->slug}")->assertNotFound();
    }

    public function test_legal_sheet_includes_tos_html_content(): void
    {
        $tos = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_markdown' => '# AGB',
            'content_html' => '<h1>AGB</h1>',
        ]);
        $this->page->legals()->attach($tos->id);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response->assertOk();
        // Footer link label visible
        $response->assertSeeText('AGB');
    }

    public function test_tos_page_with_markdown_image_has_no_img_and_no_cookie(): void
    {
        $tos = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_markdown' => '![Logo](https://attacker.example/p.gif)',
        ]);
        $this->page->legals()->attach($tos->id);

        $this->get("/{$this->page->slug}/tos")
            ->assertOk()
            ->assertHeaderMissing('Set-Cookie')
            ->assertDontSee('<img', false)
            ->assertDontSee('attacker.example', false);
    }

    public function test_legal_sheet_uses_server_rendered_localized_imprint_templates(): void
    {
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => '<script>alert("xss")</script>',
            'address' => "Line one\nLine two",
            'email' => 'safe@example.com',
            'dispute_resolution_participating' => false,
        ]);
        $this->page->legals()->attach($imprint);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get("/{$this->page->slug}");

        $response
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertSeeText('Line one')
            ->assertSeeText('Line two')
            ->assertSeeText('Wir sind nicht bereit oder verpflichtet')
            ->assertDontSeeText('We are neither willing nor obligated')
            ->assertDontSee('imprintDe', false)
            ->assertDontSee('imprintEn', false)
            ->assertDontSee('madlinkI18n', false)
            ->assertDontSee('renderImprint(l)', false);

        $this->assertMatchesRegularExpression('/<template\s+data-legal-type="imprint"\s+data-legal-title="Impressum"\s*>/', $response->getContent());

        $this
            ->withHeader('Accept-Language', 'en-US')
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSeeText('We are neither willing nor obligated')
            ->assertDontSeeText('Wir sind nicht bereit oder verpflichtet');
    }

    public function test_legal_sheet_exposes_only_display_templates_for_internal_documents(): void
    {
        $this->page->update(['theme_config' => ['qr_code' => 'hide']]);
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Example GmbH',
            'address' => 'Berlin',
            'email' => 'hello@example.com',
        ]);
        $terms = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_markdown' => '# Terms source',
            'content_html' => '<p>Terms body</p>',
        ]);
        $external = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'external_url' => 'https://external.example/privacy',
        ]);
        $this->page->legals()->attach([$imprint->id, $terms->id, $external->id]);

        $response = $this->get("/{$this->page->slug}");

        $response
            ->assertOk()
            ->assertSeeText('Example GmbH')
            ->assertSeeText('Terms of Service')
            ->assertSee('Terms body', false)
            ->assertDontSee('"company":"Example GmbH"', false)
            ->assertDontSee('"content_markdown":"# Terms source"', false)
            ->assertDontSee('"privacy_config"', false)
            ->assertDontSee('"external_url":"https://external.example/privacy"', false);

        $html = $response->getContent();
        $this->assertSame(2, preg_match_all('/<template\s+data-legal-type=/', $html));
        $this->assertMatchesRegularExpression('/<template\s+data-legal-type="imprint"\s+data-legal-title="Imprint"\s*>/', $html);
        $this->assertMatchesRegularExpression('/<template\s+data-legal-type="terms_of_service"\s+data-legal-title="Terms of Service"\s*>/', $html);
        $this->assertStringNotContainsString('data-legal-type="privacy_policy"', $html);
        $this->assertStringNotContainsString('# Terms source', $html);
    }

    public function test_external_only_legal_assignment_does_not_render_legal_sheet_or_alpine(): void
    {
        $this->page->update([
            'theme' => 'humilis',
            'theme_config' => ['qr_code' => 'hide'],
        ]);
        $external = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'external_url' => 'https://external.example/privacy',
        ]);
        $this->page->legals()->attach($external->id);

        $this
            ->get("/{$this->page->slug}")
            ->assertOk()
            ->assertSee('https://external.example/privacy', false)
            ->assertDontSee('legalSheet()', false)
            ->assertDontSee('class="bs-portal"', false)
            ->assertSee('data-requires-alpine="false"', false)
            ->assertDontSee('x-data=', false);
    }

    public function test_generated_privacy_structure_is_available_in_sheet_and_standalone_page(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->whereKey('hosting')->update(['config' => [
            'status' => 'configured',
            'services' => [
                ['provider' => '<script>First Provider</script>', 'address' => 'First Street 1', 'evidence_notes' => 'PRIVATE-FIRST'],
                ['provider' => 'Second Provider', 'address' => 'Second Street 2', 'evidence_notes' => 'PRIVATE-SECOND'],
            ],
        ]]);
        $privacy = Legal::create(['type' => LegalType::PrivacyPolicy, 'privacy_config' => []]);
        $this->page->legals()->attach($privacy);

        foreach (['de', 'en'] as $locale) {
            foreach (['', '/'.LegalType::PrivacyPolicy->canonicalPath()] as $suffix) {
                $this->withHeader('Accept-Language', $locale)->get('/'.$this->page->slug.$suffix)
                    ->assertOk()
                    ->assertHeaderMissing('Set-Cookie')
                    ->assertSee('class="privacy-policy"', false)
                    ->assertDontSee('privacy-policy__title', false)
                    ->assertSee('class="privacy-service__details"', false)
                    ->assertSeeInOrder(['&lt;script&gt;First Provider&lt;/script&gt;', 'First Street 1', 'Second Provider', 'Second Street 2'], false)
                    ->assertDontSee('<script>First Provider</script>', false)
                    ->assertDontSee('PRIVATE-FIRST', false)
                    ->assertDontSee('PRIVATE-SECOND', false);
            }
        }
    }
}
