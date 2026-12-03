<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaCatalogService;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalOnepagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_imprint_is_rendered_on_its_canonical_onepager(): void
    {
        $user = User::factory()->create(['locale' => 'de']);
        $page = Page::factory()->create([
            'slug' => 'privacy-first',
            'title' => 'Privacy First',
            'theme' => 'missing-theme',
            'theme_config' => ['background' => 'gradient', 'gradient' => 'brand-default'],
        ]);
        $this->catalogFixture($page, 'avatars/privacy-first.jpg', 'image/jpeg');
        $page->update(['image_path' => 'avatars/privacy-first.jpg']);
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Example GmbH',
            'address' => "Musterstraße 1\n10115 Berlin",
            'email' => 'hello@example.com',
        ]);
        $page->legals()->attach($imprint);

        $response = $this->withHeader('Accept-Language', 'de-DE')->get('/privacy-first/imprint');

        $response
            ->assertOk()
            ->assertSee('<main', false)
            ->assertSee('<article', false)
            ->assertSee('class="legal-profile"', false)
            ->assertSee('href="'.url('/privacy-first').'?utm_source=legal-imprint"', false)
            ->assertSee('class="legal-title"', false)
            ->assertSee('<a class="legal-title-link" href="'.url('/privacy-first').'?utm_source=legal-imprint"', false)
            ->assertSee('.legal-avatar', false)
            ->assertDontSee('hu-', false)
            ->assertSeeTextInOrder(['Privacy First', 'Impressum'])
            ->assertSeeText('Example GmbH')
            ->assertSeeText('Musterstraße 1')
            ->assertSee('name="robots" content="noindex, follow"', false)
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_legal_onepager_uses_prepared_font_urls_and_defaults_for_sparse_design(): void
    {
        $page = Page::factory()->create([
            'theme' => 'missing-theme',
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'quanticoItalic', 'weight' => 900],
                    'body' => ['family' => 'quanticoItalic', 'weight' => 700],
                ],
            ],
        ]);
        $terms = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_html' => '<p>Readable without a theme or JavaScript.</p>',
        ]);
        $page->legals()->attach($terms);
        $storedConfig = $page->theme_config;

        $response = $this
            ->get("/{$page->slug}/tos")
            ->assertOk()
            ->assertSee("url('/fonts/Quantico/Quantico-Italic.woff2')", false)
            ->assertSee('--font-head-weight: 400;', false)
            ->assertSee('--font-body-weight: 400;', false)
            ->assertSee('--font-head-style: italic;', false)
            ->assertSee('data-preview-gradient', false)
            ->assertDontSee('data-preview-background-template', false)
            ->assertDontSee('data-preview-background-media', false)
            ->assertHeaderMissing('Set-Cookie');

        $this->assertSame(1, substr_count($response->getContent(), '@font-face'));
        $this->assertSame($storedConfig, $page->fresh()?->theme_config);
    }

    public function test_german_aliases_permanently_redirect_to_canonical_paths(): void
    {
        $page = Page::factory()->create(['slug' => 'aliases']);

        foreach ([
            'impressum' => 'imprint',
            'datenschutz' => 'data-privacy',
            'agb' => 'tos',
            'widerruf' => 'cancellation-policy',
        ] as $alias => $canonicalPath) {
            $this
                ->get("/{$page->slug}/{$alias}")
                ->assertRedirect(url("/{$page->slug}/{$canonicalPath}"))
                ->assertMovedPermanently();
        }
    }

    public function test_external_legal_redirects_from_canonical_url(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['slug' => 'external-legal']);
        $privacy = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'external_url' => 'https://legal.example/privacy',
        ]);
        $page->legals()->attach($privacy);

        $this
            ->get('/external-legal/data-privacy')
            ->assertRedirect('https://legal.example/privacy')
            ->assertFound();
    }

    public function test_incomplete_and_unassigned_legal_remain_accessible_without_redirects(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['slug' => 'inactive-legal']);
        $incompleteImprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Incomplete GmbH',
        ]);
        $page->legals()->attach($incompleteImprint);

        $this
            ->get('/inactive-legal/imprint')
            ->assertOk()
            ->assertHeaderMissing('Location');
        $this
            ->get('/inactive-legal/tos')
            ->assertOk()
            ->assertHeaderMissing('Location');
    }

    public function test_unpublished_page_returns_not_found_for_legal_route(): void
    {
        $page = Page::factory()->unpublished()->create(['slug' => 'private-legal']);

        $this->get("/{$page->slug}/imprint")->assertNotFound();
        $this->get("/{$page->slug}/impressum")->assertNotFound();
    }

    public function test_internal_html_background_video_and_reduced_motion_fallback_are_rendered_without_tracking(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        $page = Page::factory()->create([
            'slug' => 'legal-video',
            'theme_config' => [
                'background' => 'custom',
                'gradient' => 'brand-default',
            ],
        ]);
        $this->catalogFixture($page, 'backgrounds/legal.webm', 'video/webm');
        $page->update(['background_path' => 'backgrounds/legal.webm']);
        $terms = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_html' => '<h3>Scope</h3><p>These terms apply.</p>',
        ]);
        $page->legals()->attach($terms);

        $response = $this->get('/legal-video/tos');

        $response
            ->assertOk()
            ->assertSeeText('Terms of Service')
            ->assertSee('<h3>Scope</h3>', false)
            ->assertSee('legal-background__video', false)
            ->assertSee('<video data-preview-background-media', false)
            ->assertSee('preload="metadata"', false)
            ->assertDontSee('data-preview-background-template', false)
            ->assertSee('prefers-reduced-motion: reduce', false)
            ->assertSee('.legal-background__video { display: none; }', false)
            ->assertSee('linear-gradient', false);
        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_privacy_and_cancellation_content_are_rendered(): void
    {
        $user = User::factory()->create(['locale' => 'de']);
        $page = Page::factory()->create(['slug' => 'legal-documents']);
        $privacy = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'content_html' => '<p>Datenschutzinhalt</p>',
        ]);
        $cancellation = Legal::create([
            'type' => LegalType::CancellationPolicy,
            'content_html' => '<p>Widerrufsinhalt</p>',
        ]);
        $page->legals()->attach([$privacy->id, $cancellation->id]);

        $this
            ->get('/legal-documents/data-privacy')
            ->assertOk()
            ->assertSeeText('Datenschutzinhalt');
        $this
            ->get('/legal-documents/cancellation-policy')
            ->assertOk()
            ->assertSeeText('Widerrufsinhalt');
    }

    public function test_profile_picture_and_custom_image_backgrounds_are_inherited(): void
    {
        $user = User::factory()->create(['locale' => 'zz']);
        $page = Page::factory()->create([
            'slug' => 'image-backgrounds',
            'theme_config' => ['background' => 'profile_pic'],
        ]);
        $this->catalogFixture($page, 'profiles/avatar.webp');
        $page->update(['image_path' => 'profiles/avatar.webp']);
        $terms = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_html' => '<p>Terms</p>',
        ]);
        $page->legals()->attach($terms);

        $this
            ->get('/image-backgrounds/tos')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('class="legal-background legal-background--blurred" data-preview-background-container', false)
            ->assertSee('<img data-preview-background-media', false)
            ->assertSee(
                '/media/'.Media::query()->where('path', 'profiles/avatar.webp')->value('public_access_id'),
                false,
            );

        $this->catalogFixture($page, 'backgrounds/custom.webp');
        $page->update([
            'background_path' => 'backgrounds/custom.webp',
            'theme_config' => ['background' => 'custom'],
        ]);

        $this
            ->get('/image-backgrounds/tos')
            ->assertOk()
            ->assertSee('<img data-preview-background-media', false)
            ->assertDontSee('class="legal-background legal-background--blurred"', false)
            ->assertSee(
                '/media/'
                    .Media::query()->where('path', 'backgrounds/custom.webp')->value('public_access_id'),
                false,
            );
    }

    public function test_missing_legal_page_media_falls_back_without_empty_sources(): void
    {
        $page = Page::factory()->create();
        $page->updateQuietly([
            'image_path' => 'profiles/missing.webp',
            'background_path' => 'backgrounds/missing.webm',
        ]);
        $terms = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_html' => '<p>Terms remain available.</p>',
        ]);
        $page->legals()->attach($terms);

        foreach (['profile_pic', 'custom', 'gradient'] as $background) {
            $page->updateQuietly(['theme_config' => ['background' => $background]]);
            $this
                ->get("/{$page->slug}/tos")
                ->assertOk()
                ->assertSeeText('Terms remain available.')
                ->assertSee('data-preview-gradient', false)
                ->assertDontSee('data-preview-background-media', false)
                ->assertDontSee('<img', false)
                ->assertDontSee('src=""', false)
                ->assertDontSee('data-preview-background-template', false);
        }
    }

    public function test_browser_language_takes_precedence_over_page_owner_locale(): void
    {
        $user = User::factory()->create(['locale' => 'en']);
        $page = Page::factory()->create(['slug' => 'browser-language']);
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Example GmbH',
            'address' => 'Berlin',
            'email' => 'hello@example.com',
        ]);
        $page->legals()->attach($imprint);

        $this
            ->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8')
            ->get('/browser-language/imprint')
            ->assertOk()
            ->assertSee('<html lang="de">', false)
            ->assertSeeText('Impressum');
    }

    private function catalogFixture(Page $page, string $path, string $mimeType = 'image/webp'): void
    {
        Storage::disk('local')->put($path, 'fixture');
        app(MediaCatalogService::class)
            ->register($page->owner_user_id, 'local', $path)
            ->update(['mime_type' => $mimeType]);
    }
}
