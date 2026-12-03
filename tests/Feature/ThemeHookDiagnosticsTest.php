<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\GradientValue;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\PageDisplay;
use App\Theming\Rendering\ThemeRenderer;
use App\Theming\Theme;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ThemeHookDiagnosticsTest extends TestCase
{
    private string $fixtureRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureRoot = storage_path('framework/testing/hook-diagnostics-'.Str::ulid());
        File::makeDirectory($this->fixtureRoot.'/pages/themes', 0o755, true);
        View::getFinder()->prependLocation($this->fixtureRoot);
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtureRoot);
        parent::tearDown();
    }

    public function test_missing_hooks_diagnose_conformance_without_rejecting_loadable_ssr(): void
    {
        $html = '<article><h1>Meaningful content</h1><a href="https://example.test">Working link</a></article>';
        $theme = $this->fixture('unhooked-content', $html);

        foreach ([false, true] as $preview) {
            $result = $this->renderPrepared($theme, $this->context($theme, $preview));

            $this->assertSame($html, $result['themeHtml']);
            $this->assertSame('/* fixture CSS */', $result['themeCss']);
            $this->assertContains(
                'Theme contract: expected exactly one live data-preview-root.',
                $result['themeDiagnostics'],
            );
            $this->assertStringContainsString('data-preview-background-slot', $result['backgroundHtml']);
            $this->assertTrue($theme->valid);
            $this->assertSame([], $theme->faults);
            $this->assertStringNotContainsString($this->fixtureRoot, implode(' ', $result['themeDiagnostics']));
        }
    }

    #[DataProvider('structuralHooks')]
    public function test_root_and_link_capability_are_checked_without_slug_inference(
        string $html,
        string $diagnostic,
    ): void {
        $theme = $this->fixture('hook-structure', $html);
        $result = $this->renderPrepared($theme, $this->context($theme, false));

        $this->assertSame($html, $result['themeHtml']);
        $this->assertStringContainsString($diagnostic, implode(' ', $result['themeDiagnostics']));
        $this->assertTrue($theme->valid);
    }

    /** @return array<string, array{string, string}> */
    public static function structuralHooks(): array
    {
        $root = '<main class="madlink-page madlink-hook-structure" data-preview-root>';
        $title = '<h1 data-preview-title>Readable title</h1>';
        $list = '<div data-preview-links data-preview-link-type="link_button"></div>';

        return [
            'multiple roots' => [$root.$title.$list.'</main>'.$root.'</main>', 'exactly one live data-preview-root'],
            'wrong slug class' => [
                str_replace('madlink-hook-structure', 'madlink-unrelated', $root).$title.$list.'</main>',
                'declared theme class',
            ],
            'partial class name' => [
                str_replace('madlink-page ', 'madlink-page-extra ', $root).$title.$list.'</main>',
                'declared theme class',
            ],
            'second page class' => [
                $root.$title.$list.'</main><div class="madlink-page"></div>',
                'single .madlink-page root',
            ],
            'missing list' => [$root.$title.'</main>', 'exactly one live data-preview-links'],
            'duplicate list' => [$root.$title.$list.$list.'</main>', 'exactly one live data-preview-links'],
            'list outside root' => [$root.$title.'</main>'.$list, 'inside data-preview-root'],
            'missing capability' => [$root.$title.'<div data-preview-links></div></main>', 'data-preview-link-type'],
            'wrong capability' => [
                $root.$title.str_replace('link_button', 'link_tile', $list).'</main>',
                'match manifest link_type',
            ],
            'nonliteral capability' => [
                $root.$title.str_replace('link_button', ':link-type', $list).'</main>',
                'match manifest link_type',
            ],
            'capability outside list' => [
                $root.$title.$list.'<span data-preview-link-type="link_button"></span></main>',
                'exactly one data-preview-link-type',
            ],
        ];
    }

    #[DataProvider('missingPreviewHooks')]
    public function test_preview_hooks_are_root_scoped_and_templates_have_capability_multiplicities(
        string $find,
        string $replace,
        string $diagnostic,
        string $linkType = 'link_button',
    ): void {
        $html = str_replace($find, $replace, $this->markup('preview-slots', $linkType));
        $theme = $this->fixture('preview-slots', $html, $linkType);
        $result = $this->renderPrepared($theme, $this->context($theme, true));

        $this->assertStringContainsString('Prepared title', $result['themeHtml']);
        $this->assertStringContainsString($diagnostic, implode(' ', $result['themeDiagnostics']));
    }

    /** @return array<string, array{string, string, string, string?}> */
    public static function missingPreviewHooks(): array
    {
        return [
            'missing title' => ['data-preview-title', 'data-other-title', 'data-preview-title'],
            'title only outside root' => [
                '<h1 data-preview-title>{{ $page->title }}</h1>',
                '</main><h1 data-preview-title>{{ $page->title }}</h1>',
                'data-preview-title',
            ],
            'missing bio' => ['data-preview-bio', 'data-other-bio', 'data-preview-bio'],
            'bio only in inert content' => [
                '<p data-preview-bio hidden></p>',
                '<template><p data-preview-bio></p></template>',
                'data-preview-bio',
            ],
            'missing profile' => ['data-preview-profile-image', 'data-other-image', 'data-preview-profile-image'],
            'profile is not image' => [
                '<img data-preview-profile-image hidden alt="">',
                '<span data-preview-profile-image></span>',
                'data-preview-profile-image',
            ],
            'duplicate sticky header' => [
                '</h1>',
                '</h1><div data-preview-sticky-header></div><div data-preview-sticky-header></div>',
                'data-preview-sticky-header',
            ],
            'missing default template' => [
                'data-preview-link-template="default"',
                'data-other-template="default"',
                'data-preview-link-template="default"',
            ],
            'duplicate default template' => [
                '</main>',
                '<template data-preview-link-template="default"></template></main>',
                'data-preview-link-template="default"',
            ],
            'template is a div' => [
                '<template data-preview-link-template="default">',
                '<div data-preview-link-template="default">',
                'inert template',
            ],
            'template inside list' => ["</div>\n    @if", '@if', 'outside data-preview-links'],
            'template outside root' => [
                '<template data-preview-link-template="default">',
                '</main><template data-preview-link-template="default">',
                'inside data-preview-root',
            ],
            'button has top template' => [
                '</main>',
                '<template data-preview-link-template="top"></template></main>',
                'data-preview-link-template="top"',
            ],
            'tile missing top template' => [
                'data-preview-link-template="top"',
                'data-other-template="top"',
                'data-preview-link-template="top"',
                'link_tile',
            ],
            'tile duplicate top template' => [
                '</main>',
                '<template data-preview-link-template="top"></template></main>',
                'data-preview-link-template="top"',
                'link_tile',
            ],
            'unknown template variant' => [
                '</main>',
                '<template data-preview-link-template="other"></template></main>',
                'unsupported data-preview-link-template',
            ],
        ];
    }

    public function test_valid_new_capabilities_and_built_ins_have_no_diagnostics_in_public_or_preview(): void
    {
        $themes = [
            $this->fixture('fresh-buttons', $this->markup('fresh-buttons')),
            $this->fixture('fresh-tiles', $this->markup('fresh-tiles', 'link_tile'), 'link_tile'),
        ];
        foreach (['humilis', 'aura', 'aviditas'] as $slug) {
            $themes[] = app(ThemeRegistry::class)->get($slug);
        }
        foreach ($themes as $theme) {
            $this->assertInstanceOf(Theme::class, $theme);
            foreach ([false, true] as $preview) {
                foreach ([
                    [],
                    [
                        new LinkDisplay(null, 'draft-first', 'First', 'https://example.test/first'),
                        new LinkDisplay(null, 'draft-second', 'Second', 'https://example.test/second', is_top: true),
                    ],
                ] as $links) {
                    $context = $this->context($theme, $preview);
                    $context['links'] = $links;
                    $result = $this->renderPrepared($theme, $context);

                    $this->assertSame(
                        [],
                        $result['themeDiagnostics'],
                        $theme->slug.': '.implode(' ', $result['themeDiagnostics']),
                    );
                    $this->assertStringContainsString('data-preview-background-slot', $result['backgroundHtml']);
                    $this->assertStringNotContainsString('data-preview-background-slot', $result['themeHtml']);
                }
            }
        }
    }

    #[DataProvider('invalidLiveLinks')]
    public function test_live_link_hooks_preserve_direct_unique_ordered_keys_and_component_shape(
        string $linksHtml,
        string $diagnostic,
    ): void {
        $html = preg_replace('/@foreach.*?@endforeach/s', $linksHtml, $this->markup('live-links'));
        $theme = $this->fixture('live-links', $html);
        foreach ([false, true] as $preview) {
            $context = $this->context($theme, $preview);
            $context['links'] = [new LinkDisplay(null, 'draft-first', 'First', 'https://example.test/first')];
            $result = $this->renderPrepared($theme, $context);

            $this->assertStringContainsString('Prepared title', $result['themeHtml']);
            $this->assertStringContainsString($diagnostic, implode(' ', $result['themeDiagnostics']));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function invalidLiveLinks(): array
    {
        $link = '<a data-preview-link-id="draft-first" data-preview-link-variant="default"><span data-preview-link-title>First</span></a>';

        return [
            'missing link' => ['', 'data-preview-link-id'],
            'missing key' => [str_replace('data-preview-link-id', 'data-other-id', $link), 'data-preview-link-id'],
            'duplicate keys' => [$link.$link, 'data-preview-link-id'],
            'wrong key' => [str_replace('draft-first', 'foreign-key', $link), 'data-preview-link-id'],
            'nested link' => ['<div>'.$link.'</div>', 'direct children'],
            'missing title' => [
                str_replace('data-preview-link-title', 'data-other-title', $link),
                'data-preview-link-title',
            ],
            'duplicate title' => [
                str_replace('</a>', '<span data-preview-link-title>Again</span></a>', $link),
                'data-preview-link-title',
            ],
            'missing variant' => [
                str_replace('data-preview-link-variant', 'data-other-variant', $link),
                'data-preview-link-variant',
            ],
            'wrong button variant' => [str_replace('="default"', '="top"', $link), 'data-preview-link-variant'],
            'variant on child' => [
                str_replace(
                    '</a>',
                    '<i data-preview-link-variant="default"></i></a>',
                    str_replace(' data-preview-link-variant="default"', '', $link),
                ),
                'data-preview-link-variant',
            ],
            'duplicate thumbnails' => [
                str_replace('</a>', '<img data-preview-link-thumbnail><img data-preview-link-thumbnail></a>', $link),
                'data-preview-link-thumbnail',
            ],
            'duplicate favicons' => [
                str_replace('</a>', '<img data-preview-link-favicon><img data-preview-link-favicon></a>', $link),
                'data-preview-link-favicon',
            ],
            'duplicate decoration' => [
                str_replace('</a>', '<i data-preview-link-overlay></i><i data-preview-link-overlay></i></a>', $link),
                'data-preview-link-overlay',
            ],
        ];
    }

    #[DataProvider('invalidTemplateContents')]
    public function test_inert_link_templates_require_one_complete_component_root(
        string $contents,
        string $diagnostic,
    ): void {
        $html = preg_replace(
            '/(<template data-preview-link-template="default">).*?(<\/template>)/s',
            '$1'.$contents.'$2',
            $this->markup('template-content'),
        );
        $theme = $this->fixture('template-content', $html);
        $result = $this->renderPrepared($theme, $this->context($theme, true));

        $this->assertStringContainsString('Prepared title', $result['themeHtml']);
        $this->assertStringContainsString($diagnostic, implode(' ', $result['themeDiagnostics']));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidTemplateContents(): array
    {
        $link = '<a data-preview-link-id="__preview_link__" data-preview-link-variant="default"><span data-preview-link-title></span><img data-preview-link-thumbnail hidden><img data-preview-link-favicon hidden></a>';

        return [
            'empty template' => ['', 'one link component root'],
            'two component roots' => [$link.$link, 'one link component root'],
            'wrapper around component' => ['<div>'.$link.'</div>', 'one link component root'],
            'noninert key' => [str_replace('__preview_link__', 'real-key', $link), '__preview_link__'],
            'missing title slot' => [
                str_replace('data-preview-link-title', 'data-other-title', $link),
                'data-preview-link-title',
            ],
            'title in nested template only' => [
                str_replace(
                    '<span data-preview-link-title></span>',
                    '<template><span data-preview-link-title></span></template>',
                    $link,
                ),
                'data-preview-link-title',
            ],
            'wrong variant' => [str_replace('="default"', '="top"', $link), 'data-preview-link-variant'],
            'missing thumbnail slot' => [
                str_replace('data-preview-link-thumbnail', 'data-other-thumbnail', $link),
                'data-preview-link-thumbnail',
            ],
            'missing favicon slot' => [
                str_replace('data-preview-link-favicon', 'data-other-favicon', $link),
                'data-preview-link-favicon',
            ],
        ];
    }

    public function test_inert_contents_do_not_count_as_live_hooks_or_duplicate_templates(): void
    {
        $inert = <<<'HTML'
            <template>
                <main class="madlink-page madlink-inert-content" data-preview-root>
                    <div data-preview-links data-preview-link-type="link_tile"><a data-preview-link-id="not-live"></a></div>
                    <template data-preview-link-template="default"></template>
                    <template data-preview-link-template="top"></template>
                </main>
            </template>
            HTML;
        $html = str_replace('</main>', $inert.'</main>', $this->markup('inert-content'));
        $theme = $this->fixture('inert-content', $html);
        foreach ([false, true] as $preview) {
            $result = $this->renderPrepared($theme, $this->context($theme, $preview));
            $this->assertSame([], $result['themeDiagnostics']);
        }
    }

    public function test_empty_public_content_may_omit_bio_image_and_preview_templates(): void
    {
        $html = '<main class="madlink-page madlink-public-slots" data-preview-root><h1 data-preview-title>Prepared title</h1><div data-preview-links data-preview-link-type="link_button"></div></main>';
        $theme = $this->fixture('public-slots', $html);
        $context = $this->context($theme, false);
        $this->assertSame([], $this->renderPrepared($theme, $context)['themeDiagnostics']);

        $context['page'] = new PageDisplay(
            '01K00000000000000000000001',
            'display-only',
            'Prepared title',
            '0',
            $theme->slug,
            ['background' => 'gradient', 'qr_code' => 'hide'],
            [],
            [],
            false,
            'https://example.test/display-only',
            false,
        );
        $context['profileImageUrl'] = '/media/prepared.webp';
        $diagnostics = $this->renderPrepared($theme, $context)['themeDiagnostics'];
        $this->assertStringContainsString('data-preview-bio', implode(' ', $diagnostics));
        $this->assertStringContainsString('data-preview-profile-image', implode(' ', $diagnostics));
    }

    public function test_link_order_and_top_tile_variant_follow_prepared_data(): void
    {
        $theme = $this->fixture('ordered-tiles', $this->markup('ordered-tiles', 'link_tile'), 'link_tile');
        $context = $this->context($theme, true);
        $context['links'] = [
            new LinkDisplay(null, 'draft-first', 'First', 'https://example.test/first', is_top: true),
            new LinkDisplay(null, 'draft-second', 'Second', 'https://example.test/second'),
        ];
        $valid = $this->renderPrepared($theme, $context);
        $this->assertSame([], $valid['themeDiagnostics']);

        $reordered = strtr($valid['themeHtml'], [
            'data-preview-link-id="draft-first"' => 'data-preview-link-id="draft-second"',
            'data-preview-link-id="draft-second"' => 'data-preview-link-id="draft-first"',
        ]);
        $badTheme = $this->fixture(
            'reordered-tiles',
            str_replace('madlink-ordered-tiles', 'madlink-reordered-tiles', $reordered),
            'link_tile',
        );
        $badContext = [...$this->context($badTheme, true), 'links' => $context['links']];
        $this->assertStringContainsString('prepared link order', implode(
            ' ',
            $this->renderPrepared($badTheme, $badContext)['themeDiagnostics'],
        ));

        $wrongVariant = str_replace(
            'data-preview-link-id="draft-first" data-preview-link-variant="top"',
            'data-preview-link-id="draft-first" data-preview-link-variant="default"',
            $valid['themeHtml'],
        );
        $badTheme = $this->fixture(
            'wrong-tile-variant',
            str_replace('madlink-ordered-tiles', 'madlink-wrong-tile-variant', $wrongVariant),
            'link_tile',
        );
        $badContext = [...$this->context($badTheme, true), 'links' => $context['links']];
        $this->assertStringContainsString('data-preview-link-variant', implode(
            ' ',
            $this->renderPrepared($badTheme, $badContext)['themeDiagnostics'],
        ));
    }

    public function test_diagnostics_remain_shell_private_and_do_not_leak_between_renders(): void
    {
        $broken = $this->fixture('broken-isolation', '<h1>Readable even without hooks</h1>');
        $valid = $this->fixture(
            'valid-isolation',
            $this->markup('valid-isolation').'@if(isset($themeDiagnostics)) LEAKED @endif',
        );
        $previous = libxml_use_internal_errors(false);
        try {
            $this->assertNotEmpty($this->renderPrepared($broken, $this->context($broken, true))['themeDiagnostics']);
            $this->assertFalse(libxml_use_internal_errors());
            $result = $this->renderPrepared($valid, $this->context($valid, true));
            $this->assertSame([], $result['themeDiagnostics']);
            $this->assertStringNotContainsString('LEAKED', $result['themeHtml']);
            $this->assertFalse(libxml_use_internal_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    private function markup(string $slug, string $linkType = 'link_button'): string
    {
        $markup = <<<'BLADE'
            <main class="madlink-page madlink-SLUG" data-preview-root>
                <h1 data-preview-title>{{ $page->title }}</h1>
                <p data-preview-bio hidden></p>
                <img data-preview-profile-image hidden alt="">
                <div data-preview-links data-preview-link-type="LINKTYPE">
                    @foreach($links as $link)
                        @if($link->is_top && 'LINKTYPE' === 'link_tile')
                            @include('pages.components.link-tile-top', ['link' => $link, 'isPreview' => $isPreview])
                        @else
                            @include('pages.components.COMPONENT', ['link' => $link, 'isPreview' => $isPreview])
                        @endif
                    @endforeach
                </div>
                @if($isPreview)
                    <template data-preview-link-template="default">@include('pages.components.COMPONENT', ['link' => $previewTemplateLink, 'isPreview' => true])</template>
                    TOPTEMPLATE
                @endif
            </main>
            BLADE;

        return str_replace(
            ['SLUG', 'LINKTYPE', 'COMPONENT', 'TOPTEMPLATE'],
            [
                $slug,
                $linkType,
                $linkType === 'link_tile' ? 'link-tile' : 'link-button',
                $linkType === 'link_tile'
                    ? '<template data-preview-link-template="top">@include(\'pages.components.link-tile-top\', [\'link\' => $previewTemplateLink, \'isPreview\' => true])</template>'
                    : '',
            ],
            $markup,
        );
    }

    private function fixture(string $slug, string $html, string $linkType = 'link_button'): Theme
    {
        $path = $this->fixtureRoot.'/pages/themes/'.$slug;
        File::makeDirectory($path, 0o755, true);
        File::put($path.'/theme.toml', TomlManifest::encode([
            'slug' => $slug,
            'name' => 'Hook fixture',
            'preview_gradient' => 'brand-default',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.0.0',
            'link_type' => $linkType,
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ]));
        File::put($path.'/theme.blade.php', $html);
        File::put($path.'/css.blade.php', '/* fixture CSS */');
        $registry = new ThemeRegistry($this->fixtureRoot.'/pages/themes', watch: false);
        $registry->scan();
        $theme = $registry->get($slug);
        $this->assertNotNull($theme);
        $this->assertTrue($theme->valid, implode(', ', $theme->faults));

        return $theme;
    }

    /** @return array<string, mixed> */
    private function context(Theme $theme, bool $preview): array
    {
        $font = [
            'key' => 'geist',
            'family' => 'Geist',
            'url' => '/fonts/prepared.woff2',
            'fixedWeight' => null,
            'style' => 'normal',
            'weight' => 500,
        ];

        return [
            'page' => new PageDisplay(
                '01K00000000000000000000001',
                'display-only',
                'Prepared title',
                null,
                $theme->slug,
                ['background' => 'gradient', 'qr_code' => 'hide'],
                [],
                [],
                false,
                'https://example.test/display-only',
                false,
            ),
            'links' => [],
            'profileImageUrl' => null,
            'backgroundUrl' => null,
            'backgroundMimeType' => null,
            'qrCodeUrl' => null,
            'gradient' => new GradientValue('brand-default', 'Brand', 'linear-gradient(45deg, #000000, #ffffff)'),
            'accentColor' => '#ffffff',
            'fontConfig' => ['head' => $font, 'body' => $font],
            'linkButtonConfig' => [],
            'avatarBorderRadius' => $theme->avatarCustomizable ? '50%' : null,
            'avatarBreakpointClass' => $theme->avatarBreakpointClass,
            'avatarBreakpoints' => [],
            'legals' => [],
            'locale' => 'en',
            'isPreview' => $preview,
            'previewTemplateLink' => $preview ? new LinkDisplay(null, '__preview_link__', '', '#') : null,
            'themeAssets' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function renderPrepared(Theme $theme, array $context): array
    {
        $renderer = app(ThemeRenderer::class);
        $connection = DB::connection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();
        $rendering = true;
        $this->app->beforeResolving('request', function () use (&$rendering): void {
            if ($rendering) {
                $this->fail('Rendering prepared display data must not resolve the request.');
            }
        });

        try {
            $result = $renderer->render($theme, $context);
            $this->assertSame([], $connection->getQueryLog());
            $this->assertSame(ThemeRenderer::CONTEXT_KEYS, array_keys($context));
            $this->assertArrayNotHasKey('themeDiagnostics', $context);

            return $result;
        } finally {
            $rendering = false;
            $connection->disableQueryLog();
        }
    }
}
