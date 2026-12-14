<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\GradientValue;
use App\Services\LegalService;
use App\Services\PageViewDataService;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\PageDisplay;
use App\Theming\Rendering\ThemeRenderer;
use App\Theming\Rendering\ThemeRenderScope;
use App\Theming\ThemeRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemeContractRenderTest extends TestCase
{
    use RefreshDatabase;

    private string $fixtureRoot;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureRoot = storage_path('framework/testing/contract-render-'.Str::ulid());
        File::makeDirectory($this->fixtureRoot.'/pages/themes', 0o755, true);
        View::getFinder()->prependLocation($this->fixtureRoot);
        $this->fixture('contract-buttons');
        $this->fixture('renamed-buttons', requiresAlpine: true);
        $this->fixture('renamed-tiles', tile: true);
        $registry = new ThemeRegistry($this->fixtureRoot.'/pages/themes', watch: false);
        $registry->scan();
        $this->app->instance(ThemeRegistry::class, $registry);
        $this->assertCount(3, $registry->all(), json_encode($registry->withFaulty(), JSON_THROW_ON_ERROR));
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtureRoot);
        parent::tearDown();
    }

    public function test_context_is_closed_and_isolated_from_shared_variables_composers_and_shell_data(): void
    {
        $foreign = User::factory()->owner()->create(['email' => 'foreign-account-sentinel@example.org']);
        $page = Page::factory()->create([
            'theme' => 'contract-buttons',
            'title' => '<script>Title</script>',
            'seo_title' => 'PRIVATE SEO SENTINEL',
            'seo_description' => 'PRIVATE DESCRIPTION',
            'custom_css' => '.safe-user-rule { color: #123456; }',
            'theme_config' => ['qr_code' => 'hide', 'computed_accent_color' => '#abcdef', 'secret' => $foreign->email],
        ]);
        $page->setRelation('owner', $foreign);
        $link = Link::factory()->for($page)->create(['title' => 'One link', 'custom_css' => 'color: #123456;']);
        View::share(['privateSentinel' => $foreign, 'request' => request()]);
        View::composer('themes::*', static fn ($view) => $view->with('composerSentinel', 'PRIVATE COMPOSER'));
        $data = app(PageViewDataService::class)->viewData(request(), $page, collect([$link]), false);
        $context = $data['themeContext'];

        $this->assertSame(ThemeRenderer::CONTEXT_KEYS, array_keys($context));
        $this->assertInstanceOf(PageDisplay::class, $context['page']);
        $this->assertInstanceOf(LinkDisplay::class, $context['links'][0]);
        $this->assertPlainValues($context);
        $this->assertStringNotContainsString('foreign-account-sentinel', json_encode($context, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('PRIVATE', $data['themeHtml'].$data['themeCss']);
        $this->assertStringNotContainsString('LEAKED', $data['themeHtml'].$data['themeCss']);
        $this->assertStringContainsString('closed-main', $data['themeHtml']);
        $this->assertStringContainsString('closed-partial', $data['themeHtml']);
        $this->assertStringContainsString('closed-css', $data['themeCss']);
        $this->assertStringContainsString('&lt;script&gt;Title&lt;/script&gt;', $data['themeHtml']);
        $this->assertSame('PRIVATE SEO SENTINEL', $data['seoTitle']);
        $this->assertStringContainsString('.safe-user-rule', $data['safePageCss']);
        $this->assertSame(
            ['key', 'family', 'url', 'fixedWeight', 'style', 'weight'],
            array_keys($context['fontConfig']['head']),
        );
        $this->assertFalse($data['requiresAlpine']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $rendered = app(ThemeRenderer::class)->render($data['theme'], $context);
        $this->assertSame([], DB::getQueryLog(), 'Prepared themes and core components must not query the database.');
        DB::disableQueryLog();
        $this->assertSame($data['themeHtml'], $rendered['themeHtml']);
        $this->assertSame(
            $foreign,
            View::shared('privateSentinel'),
            'Isolation must not mutate the application view factory.',
        );
    }

    public function test_public_render_keeps_core_filtering_order_utm_and_tile_capability_under_a_new_slug(): void
    {
        $page = Page::factory()->create([
            'theme' => 'renamed-tiles',
            'forward_utms' => true,
            'theme_config' => ['qr_code' => 'hide'],
        ]);
        $ordinary = Link::factory()->for($page)->create([
            'title' => 'Ordinary first',
            'sort_order' => 1,
            'url' => 'https://example.org/path#anchor',
        ]);
        $top = Link::factory()->for($page)->create(['title' => 'Top second', 'sort_order' => 2, 'is_top' => true]);
        Link::factory()->for($page)->create(['title' => 'Future hidden', 'schedule_start' => now()->addDay()]);
        Link::factory()->for($page)->create(['title' => 'Expired hidden', 'schedule_end' => now()->subDay()]);
        Link::factory()->for($page)->create(['title' => 'Invisible hidden', 'is_visible' => false]);

        $response = $this->get('/'.$page->slug.'?utm_source=contract&utm_campaign=launch')->assertOk();
        $response
            ->assertSeeInOrder(['Ordinary first', 'Top second'])
            ->assertDontSee('Future hidden')
            ->assertDontSee('Expired hidden')
            ->assertDontSee('Invisible hidden')
            ->assertSee('madlink-renamed-tiles')
            ->assertSee('data-preview-link-type="link_tile"', false)
            ->assertSee('https://example.org/path?utm_source=contract&amp;utm_campaign=launch#anchor', false)
            ->assertSee('data-preview-link-id="'.$ordinary->id.'"', false)
            ->assertSee('data-preview-link-id="'.$top->id.'"', false)
            ->assertSee('data-preview-link-variant="top"', false);
    }

    public function test_local_public_visits_and_refreshes_record_analytics(): void
    {
        $page = Page::factory()->create(['theme' => 'contract-buttons', 'theme_config' => ['qr_code' => 'hide']]);
        $this->app['env'] = 'local';

        $this->get('/'.$page->slug)->assertOk();
        $this->get('/'.$page->slug, ['X-Madlink-Theme-Refresh' => '1'])->assertOk();
        $this->assertDatabaseCount('page_views', 2);
    }

    public function test_render_failure_is_neutral_and_keeps_authorized_preview_recoverable(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'theme' => 'contract-buttons']);
        File::put(
            $this->fixtureRoot.'/pages/themes/contract-buttons/theme.blade.php',
            '@php throw new \\RuntimeException("PRIVATE RENDER FAILURE"); @endphp',
        );

        $this
            ->get('/'.$page->slug)
            ->assertServiceUnavailable()
            ->assertDontSee('PRIVATE RENDER FAILURE');
        $this
            ->actingAs($owner)
            ->get('/preview/'.$page->slug)
            ->assertServiceUnavailable()
            ->assertDontSee('PRIVATE RENDER FAILURE')
            ->assertSee('data-preview-bridge', false);
        $this
            ->actingAs($owner)
            ->postJson('/api/v1/pages/'.$page->slug.'/preview/render', ['revision' => 1])
            ->assertServiceUnavailable()
            ->assertJsonPath('data.revision', 1)
            ->assertDontSee('PRIVATE RENDER FAILURE');
        $this->assertSame('contract-buttons', $page->fresh()?->theme);
    }

    public function test_preview_preserves_stable_new_keys_order_schedule_policy_and_never_writes(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme' => 'renamed-buttons',
            'theme_config' => ['qr_code' => 'hide'],
        ]);
        $future = Link::factory()->for($page)->create([
            'title' => 'Future preview link',
            'schedule_start' => now()->addDay(),
        ]);
        $originalPage = $page->fresh()->getRawOriginal();
        $originalLink = $future->fresh()->getRawOriginal();
        $payload = [
            'revision' => 1,
            'page' => ['title' => 'Unsaved page title'],
            'link_delta' => [
                'base_revision' => 0,
                'creates' => [[
                    'client_key' => 'draft-stable-42',
                    'title' => 'Unsaved link',
                    'url' => 'https://example.org',
                    'is_visible' => true,
                ]],
                'order' => ['draft-stable-42', $future->id],
            ],
        ];

        foreach ([1, 2] as $revision) {
            $payload['revision'] = $revision;
            $html = $this
                ->actingAs($owner)
                ->postJson('/api/v1/pages/'.$page->slug.'/preview/render', $payload)
                ->assertOk()
                ->json('data.html');
            $this->assertStringContainsString('data-preview-link-id="draft-stable-42"', $html);
            $this->assertStringContainsString('data-contract-id="draft-stable-42:null"', $html);
            $this->assertStringContainsString('data-preview-link-template="default"', $html);
            $this->assertLessThan(strpos($html, 'Future preview link'), strpos($html, 'Unsaved link'));
            $this->assertStringNotContainsString('navigator.sendBeacon', $html);
            $this->assertStringContainsString('Unsaved page title', $html);
            $this->assertDoesNotMatchRegularExpression('/<style[^>]*>\s*<style/i', $html);
            $this->assertStringContainsString('gap: var(--preview-link-gap, 14px)', $html);
        }
        $this->assertSame($originalPage, $page->fresh()->getRawOriginal());
        $this->assertSame($originalLink, $future->fresh()->getRawOriginal());
        $this->assertSame(1, $page->links()->count());
    }

    public function test_media_is_resolved_without_foreign_paths_and_explicit_preview_null_clears_it(): void
    {
        $owner = User::factory()->owner()->create();
        $foreign = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme' => 'contract-buttons',
            'theme_config' => ['background' => 'profile_pic', 'qr_code' => 'hide'],
        ]);
        $ownMedia = $this->media($owner, 'uploads/own-image.png');
        $foreignMedia = $this->media($foreign, 'uploads/foreign-private-sentinel.png');
        $page->image_path = $foreignMedia->path;
        $page->background_path = $foreignMedia->path;
        $page->og_image_path = $foreignMedia->path;
        $data = app(PageViewDataService::class)->viewData(request(), $page, collect(), false);
        $this->assertNull($data['profileImageUrl']);
        $this->assertNull($data['backgroundUrl']);
        $this->assertNull($data['backgroundMimeType']);
        $this->assertNull($data['ogImageUrl']);
        $this->assertStringNotContainsString(
            $foreignMedia->public_access_id,
            json_encode($data['themeContext'], JSON_THROW_ON_ERROR),
        );

        $page->image_path = $ownMedia->path;
        $page->background_path = null;
        $page->og_image_path = null;
        $page->save();
        $this->actingAs($owner);
        $previewRequest = Request::create('/preview/'.$page->slug);
        $previewRequest->setUserResolver(fn () => $owner);
        $this->app->instance('request', $previewRequest);
        $data = app(PageViewDataService::class)->viewData($previewRequest, $page, collect(), true, false);
        $this->assertSame(route('api.media.file', [$page->slug, $ownMedia->id], false), $data['profileImageUrl']);
        $this->assertSame($data['profileImageUrl'], $data['backgroundUrl']);
        $this->assertSame('image/png', $data['backgroundMimeType']);
        $this->get($data['profileImageUrl'])->assertOk();

        $page->setAttribute('preview_image_url', null);
        $cleared = app(PageViewDataService::class)->viewData($previewRequest, $page, collect(), true, false);
        $this->assertNull($cleared['profileImageUrl']);
        $this->assertNull($cleared['backgroundUrl']);
        $this->assertNull($cleared['backgroundMimeType']);
    }

    public function test_legals_are_ordered_localized_display_maps_and_imprint_html_is_prepared(): void
    {
        $page = Page::factory()->create(['theme' => 'contract-buttons', 'theme_config' => ['qr_code' => 'hide']]);
        $terms = app(LegalService::class)->createLegal([
            'type' => LegalType::TermsOfService,
            'name' => 'ADMIN NAME SENTINEL',
            'content_markdown' => "# Terms\n<script>bad()</script>",
        ]);
        $privacy = Legal::query()->create([
            'type' => LegalType::PrivacyPolicy,
            'name' => 'Internal admin name',
            'external_url' => 'https://example.org/privacy',
        ]);
        $imprint = Legal::query()->create([
            'type' => LegalType::Imprint,
            'name' => 'PRIVATE ADMIN',
            'company' => '<b>Company</b>',
            'address' => 'Public street',
            'email' => 'public@example.org',
        ]);
        $page->legals()->attach([$terms->id, $privacy->id, $imprint->id]);
        $request = Request::create('/'.$page->slug, server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        $data = app(PageViewDataService::class)->viewData($request, $page, collect(), false);

        $this->assertSame(['imprint', 'privacy_policy', 'terms_of_service'], array_column($data['legals'], 'type'));
        $this->assertSame(['Impressum', 'Datenschutz', 'AGB'], array_column($data['legals'], 'title'));
        foreach ($data['legals'] as $legal) {
            $this->assertSame(['type', 'title', 'url', 'is_external', 'content_html'], array_keys($legal));
        }
        $this->assertStringContainsString('&lt;b&gt;Company&lt;/b&gt;', $data['legals'][0]['content_html']);
        $this->assertSame('https://example.org/privacy', $data['legals'][1]['url']);
        $this->assertNull($data['legals'][1]['content_html']);
        $this->assertStringNotContainsString('<script>', $data['legals'][2]['content_html']);
        $this->assertStringNotContainsString('ADMIN', json_encode($data['legals'], JSON_THROW_ON_ERROR));
        $this->assertTrue($data['requiresAlpine']);
        $this->assertStringContainsString($page->slug.'/imprint', $data['themeHtml']);
        $this->assertNotEmpty($data['legalSheetHtml']);
    }

    public function test_declared_alpine_and_component_placement_are_scoped_to_each_render(): void
    {
        $page = Page::factory()->create(['theme' => 'renamed-buttons', 'theme_config' => ['qr_code' => 'hide']]);
        $data = app(PageViewDataService::class)->viewData(request(), $page, collect(), false);
        $this->assertTrue($data['requiresAlpine']);
        $this->assertSame('', $data['backgroundHtml'], 'The fixture explicitly placed its one background.');
        $this->assertSame(1, substr_count($data['themeHtml'], 'data-preview-background-slot'));
        $this->assertFalse(app(ThemeRenderScope::class)->requiresAlpine());
        $this->assertFalse(app(ThemeRenderScope::class)->claimed('page-background'));

        $page->theme = 'contract-buttons';
        $data = app(PageViewDataService::class)->viewData(request(), $page, collect(), false);
        $this->assertFalse($data['requiresAlpine']);
        $this->assertStringContainsString('data-preview-background-slot', $data['backgroundHtml']);
        $this->assertStringNotContainsString('data-preview-background-slot', $data['themeHtml']);
    }

    public function test_duplicate_component_placement_throws_and_the_next_render_recovers(): void
    {
        $path = $this->fixtureRoot.'/pages/themes/renamed-buttons/theme.blade.php';
        File::append(
            $path,
            "@include('pages.components.page-background', ['page' => \$page, 'gradient' => \$gradient, 'profileImageUrl' => \$profileImageUrl, 'backgroundUrl' => \$backgroundUrl, 'backgroundMimeType' => \$backgroundMimeType, 'isPreview' => \$isPreview])",
        );
        app(ThemeRegistry::class)->scan();
        $page = Page::factory()->create(['theme' => 'renamed-buttons', 'theme_config' => ['qr_code' => 'hide']]);

        try {
            app(PageViewDataService::class)->viewData(request(), $page, collect(), false);
            $this->fail('A second explicit component must not render silently.');
        } catch (ViewException $error) {
            $this->assertStringContainsString('duplicate placement of page-background', $error->getMessage());
        }

        $page->theme = 'contract-buttons';
        $data = app(PageViewDataService::class)->viewData(request(), $page, collect(), false);
        $this->assertStringContainsString('data-preview-background-slot', $data['backgroundHtml']);
        $this->assertFalse($data['requiresAlpine']);

        $this
            ->get('/'.$page->slug)
            ->assertServiceUnavailable()
            ->assertDontSee('duplicate placement')
            ->assertDontSee($this->fixtureRoot);
    }

    public function test_effective_fonts_colors_and_input_design_remain_separate_without_writes(): void
    {
        $page = Page::factory()->create([
            'theme' => 'contract-buttons',
            'theme_config' => [
                'gradient' => 'egg-shell',
                'qr_code' => 'hide',
                'accent_color_active' => true,
                'accent_color' => '#cc2211',
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'quanticoItalic', 'weight' => 900],
                    'body' => ['family' => 'habibi', 'weight' => 700],
                ],
                'link_button' => [
                    'color_custom' => true,
                    'default_color' => '#123456',
                    'text_color_custom' => true,
                    'default_text_color' => '#fedcba',
                    'shadow_color_custom' => true,
                    'shadow_color' => '#abcdef',
                ],
            ],
        ]);
        $before = $page->fresh()->getRawOriginal();

        foreach ([false, true] as $preview) {
            $data = app(PageViewDataService::class)->viewData(request(), $page, collect(), $preview, false);
            $this->assertSame('#cc2211', $data['accentColor']);
            $this->assertSame('#123456', $data['linkButtonConfig']['background_color']);
            $this->assertSame('#fedcba', $data['linkButtonConfig']['text_color']);
            $this->assertSame('#abcdef', $data['linkButtonConfig']['effective_shadow_color']);
            $this->assertSame(900, $data['page']->theme_config['font']['head']['weight']);
            $this->assertSame(400, $data['fontConfig']['head']['weight']);
            $this->assertSame(400, $data['fontConfig']['body']['weight']);
            $this->assertSame('italic', $data['fontConfig']['head']['style']);
            $this->assertStringEndsWith('/fonts/Quantico/Quantico-Italic.woff2', $data['fontConfig']['head']['url']);
            $this->assertArrayNotHasKey('file', $data['fontConfig']['head']);
        }
        $this->assertSame($before, $page->fresh()->getRawOriginal());
    }

    public function test_strict_mode_requires_alpine_and_preferences_without_theme_or_legal_sheets(): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => 'true']);
        foreach (['contract-buttons', 'renamed-buttons'] as $theme) {
            $page = Page::factory()->create(['theme' => $theme, 'support_links' => [], 'theme_config' => ['qr_code' => 'hide']]);
            foreach (['', '?utm_source=newsletter'] as $query) {
                $this->get('/'.$page->slug.$query)->assertOk()->assertHeaderMissing('Set-Cookie')
                    ->assertSee('data-requires-alpine="true"', false)
                    ->assertSee('data-marketing-preferences', false)
                    ->assertSee('marketingPreferences', false);
            }
        }
    }

    public function test_consent_text_speaks_for_the_page_and_names_browser_storage_in_both_languages(): void
    {
        $german = view('pages.components.marketing-choice', ['locale' => 'de'])->render();
        $this->assertStringContainsString('Diese Seite setzt keine Cookies', $german);
        $this->assertStringContainsString('Deine Auswahl wird in deinem Browser gespeichert.', $german);
        $this->assertStringNotContainsString('jederzeit jederzeit', $german);
        $this->assertStringContainsString('utm_content)', $german);

        $english = view('pages.components.marketing-choice', ['locale' => 'en'])->render();
        $this->assertStringContainsString('This page sets no cookies', $english);
        $this->assertStringContainsString('Your choice is stored in your browser.', $english);
    }

    private function fixture(string $slug, bool $requiresAlpine = false, bool $tile = false): void
    {
        $path = $this->fixtureRoot.'/pages/themes/'.$slug;
        File::makeDirectory($path.'/partials', 0o755, true);
        File::put($path.'/theme.toml', TomlManifest::encode([
            'slug' => $slug,
            'name' => ucfirst($slug),
            'preview_gradient' => 'brand-default',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.0.0',
            'link_type' => $tile ? 'link_tile' : 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
            'requires_alpine' => $requiresAlpine,
        ]));
        $probe = <<<'BLADE'
            @if(isset($app) || isset($errors) || isset($request) || isset($privateSentinel) || isset($composerSentinel) || isset($theme) || isset($themeContext) || isset($seoTitle) || isset($safePageCss)) LEAKED @else closed-LOCATION @endif
            BLADE;
        File::put($path.'/partials/check.blade.php', str_replace('LOCATION', 'partial', $probe));
        File::put($path.'/css.blade.php', '/* '.str_replace('LOCATION', 'css', $probe).' */');
        $markup = <<<'BLADE'
            <main class="madlink-page madlink-{{ $page->theme }}" data-preview-root>
                PROBE
                @include('themes::SLUG.partials.check')
                BACKGROUND
                <h1 data-preview-title>{{ $page->title }}</h1>
                <p data-preview-bio>{{ $page->bio }}</p>
                <div data-preview-links data-preview-link-type="LINKTYPE">
                    @foreach($links as $link)
                        @include('pages.components.LINKCOMPONENT', ['link' => $link, 'isPreview' => $isPreview])
                    @endforeach
                </div>
                @foreach($links as $link)<span hidden data-contract-id="{{ $link->key }}:{{ $link->id ?? 'null' }}"></span>@endforeach
                @if($isPreview)<template data-preview-link-template="default">@include('pages.components.DEFAULTCOMPONENT', ['link' => $previewTemplateLink, 'isPreview' => true])</template>@endif
                <x-legal.footer :page="$page" :legals="$legals" :locale="$locale" :is-preview="$isPreview" />
            </main>
            BLADE;
        if ($tile) {
            $markup = str_replace(
                "@include('pages.components.LINKCOMPONENT', ['link' => \$link, 'isPreview' => \$isPreview])",
                "@if(\$link->is_top) @include('pages.components.link-tile-top', ['link' => \$link, 'isPreview' => \$isPreview]) @else @include('pages.components.link-tile', ['link' => \$link, 'isPreview' => \$isPreview]) @endif",
                $markup,
            );
        }
        File::put($path.'/theme.blade.php', str_replace(
            ['PROBE', 'SLUG', 'BACKGROUND', 'LINKTYPE', 'LINKCOMPONENT', 'DEFAULTCOMPONENT'],
            [
                str_replace('LOCATION', 'main', $probe),
                $slug,
                $requiresAlpine
                    ? "@include('pages.components.page-background', ['page' => \$page, 'gradient' => \$gradient, 'profileImageUrl' => \$profileImageUrl, 'backgroundUrl' => \$backgroundUrl, 'backgroundMimeType' => \$backgroundMimeType, 'isPreview' => \$isPreview])"
                    : '',
                $tile ? 'link_tile' : 'link_button',
                'link-button',
                $tile ? 'link-tile' : 'link-button',
            ],
            $markup,
        ));
    }

    private function media(User $owner, string $path): Media
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        Storage::disk('local')->put($path, $contents);

        return Media::query()->create([
            'account_owner_id' => $owner->id,
            'uploader_id' => $owner->id,
            'disk' => 'local',
            'path' => $path,
            'display_name' => basename($path),
            'mime_type' => 'image/png',
            'bytes' => \strlen($contents),
            'width' => 4,
            'height' => 4,
        ]);
    }

    private function assertPlainValues(mixed $value): void
    {
        $this->assertNotInstanceOf(Model::class, $value);
        $this->assertNotInstanceOf(Request::class, $value);
        if (\is_object($value)) {
            $this->assertContains($value::class, [PageDisplay::class, LinkDisplay::class, GradientValue::class]);
            $value = get_object_vars($value);
        }
        if (\is_array($value)) {
            foreach ($value as $nested) {
                $this->assertPlainValues($nested);
            }
        } else {
            $this->assertTrue(\is_scalar($value) || $value === null);
        }
    }
}
