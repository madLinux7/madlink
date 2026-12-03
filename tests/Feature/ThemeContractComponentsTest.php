<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\GradientValue;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\PageDisplay;
use App\Theming\Rendering\ThemeRenderScope;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;
use Tests\TestCase;

class ThemeContractComponentsTest extends TestCase
{
    public function test_built_ins_render_display_values_and_semantic_hooks_without_database_queries(): void
    {
        DB::connection()->enableQueryLog();

        foreach (['aviditas', 'humilis', 'aura'] as $theme) {
            foreach ([false, true] as $preview) {
                $context = $this->context($theme, $preview);
                $context['links'] = [
                    new LinkDisplay(null, 'draft-first', '<First>', 'https://first.example.test'),
                    new LinkDisplay(
                        '01K00000000000000000000002',
                        '01K00000000000000000000002',
                        'Second',
                        'https://second.example.test',
                        is_top: true,
                    ),
                ];
                $html = view('themes::'.$theme.'.theme', $context)->render();
                $dom = $this->dom($html);
                $root = $dom->query('//*[@data-preview-root]');
                $this->assertCount(1, $root);
                $this->assertStringContainsString('madlink-page madlink-'.$theme, $this->attribute(
                    $root->item(0),
                    'class',
                ));
                $this->assertSame('canonical', $this->attribute($root->item(0), 'data-preview-render'));
                $this->assertCount(1, $dom->query('//*[@data-preview-links]'));
                $this->assertSame(
                    $theme === 'aviditas' ? 'link_tile' : 'link_button',
                    $this->attribute($dom->query('//*[@data-preview-links]')->item(0), 'data-preview-link-type'),
                );
                $children = $dom->query('//*[@data-preview-links]/*[@data-preview-link-id]');
                $this->assertCount(2, $children);
                $this->assertSame('draft-first', $this->attribute($children->item(0), 'data-preview-link-id'));
                $this->assertSame('01K00000000000000000000002', $this->attribute(
                    $children->item(1),
                    'data-preview-link-id',
                ));
                $this->assertSame(
                    $theme === 'aviditas' ? 'top' : 'default',
                    $this->attribute($children->item(1), 'data-preview-link-variant'),
                );
                $this->assertStringContainsString('&lt;First&gt;', $html);
                $this->assertStringContainsString('&lt;Page&gt;', $html);
                $this->assertStringNotContainsString('<script', $html);
                $this->assertStringNotContainsString('navigator.sendBeacon', $html);
                $this->assertStringNotContainsString('x-init="init()"', $html);
                $this->assertCount(
                    $preview ? ($theme === 'aviditas' ? 2 : 1) : 0,
                    $dom->query('//template[@data-preview-link-template]'),
                );
                $this->assertCount($preview ? 0 : 1, $dom->query('//*[@data-link-id]'));
                $this->assertCount(0, $dom->query('//img[@src=""]'));
                if ($preview) {
                    $this->assertCount(1, $dom->query('//*[@data-preview-bio and @hidden]'));
                    $this->assertGreaterThanOrEqual(
                        1,
                        $dom->query('//img[@data-preview-profile-image and @hidden and not(@src)]')->length,
                    );
                }
                if ($theme === 'aviditas') {
                    $this->assertCount(1, $dom->query('//*[@data-preview-sticky-header]'));
                    $this->assertStringContainsString('madlink-sticky-header', $html);
                }
            }
            $css = view('themes::'.$theme.'.css', $this->context($theme, true))->render();
            $this->assertStringNotContainsString('<style', $css);
            $this->assertStringNotContainsString('.madlink-body', $css);
            $this->assertStringContainsString('.madlink-'.$theme, $css);
        }

        $this->assertSame([], DB::connection()->getQueryLog());
    }

    public function test_empty_lists_bio_zero_and_verified_status_survive_rendering(): void
    {
        foreach (['aviditas', 'humilis', 'aura'] as $theme) {
            $context = $this->context($theme, true);
            $html = view('themes::'.$theme.'.theme', $context)->render();
            $dom = $this->dom($html);
            $this->assertCount(1, $dom->query('//*[@data-preview-links]'));
            $this->assertCount(0, $dom->query('//*[@data-preview-links]/*'));
            $this->assertStringNotContainsString('madlink-verified-badge', $html);

            $context['page'] = $this->page($theme, bio: '0', verified: true);
            $context['profileImageUrl'] = '/media/profile.webp';
            $dom = $this->dom(view('themes::'.$theme.'.theme', $context)->render());
            $this->assertCount(1, $dom->query('//*[@data-preview-bio and not(@hidden)]'));
            $this->assertSame('0', trim($dom->query('//*[@data-preview-bio]')->item(0)->textContent));
            $this->assertCount(1, $dom->query('//*[contains(@class, "madlink-verified-badge")]'));
            $this->assertGreaterThanOrEqual(
                1,
                $dom->query('//img[@data-preview-profile-image and @src="/media/profile.webp"]')->length,
            );
        }
    }

    public function test_link_components_use_prepared_urls_keys_css_and_preview_slots(): void
    {
        $link = new LinkDisplay(
            null,
            'draft-key',
            'Mail <me>',
            'mailto:hello@example.test',
            '/private/thumb.webp',
            '/icons/site.png',
            'right',
            'rounded',
            'none',
            'bottom',
            true,
            custom_css: 'color: #123456;',
        );
        foreach (['link-button', 'link-tile', 'link-tile-top'] as $component) {
            $html = view('pages.components.'.$component, ['link' => $link, 'isPreview' => false])->render();
            $dom = $this->dom($html);
            $this->assertCount(
                1,
                $dom->query('//a[@href="mailto:hello@example.test" and not(@target) and not(@data-link-id)]'),
            );
            $this->assertCount(1, $dom->query('//img[@data-preview-link-thumbnail and @src="/private/thumb.webp"]'));
            $this->assertCount(0, $dom->query('//img[@data-preview-link-favicon]'));
            $this->assertStringContainsString('data-preview-link-id="draft-key"', $html);
            $this->assertStringContainsString('style="color: #123456;"', $html);
            $this->assertStringNotContainsString('aviditas-label', $html);

            $template = view('pages.components.'.$component, [
                'link' => new LinkDisplay(null, '__preview_link__', '', '#'),
                'isPreview' => true,
            ])->render();
            $dom = $this->dom($template);
            $this->assertCount(1, $dom->query('//img[@data-preview-link-thumbnail and @hidden and not(@src)]'));
            $this->assertCount(1, $dom->query('//img[@data-preview-link-favicon and @hidden and not(@src)]'));
            $this->assertCount(0, $dom->query('//*[@data-link-id]'));
            $this->assertStringNotContainsString('sendBeacon', $template);
        }
    }

    public function test_background_has_one_persistent_slot_and_mime_based_media_with_gradient_fallback(): void
    {
        foreach (['gradient', 'profile_pic', 'custom'] as $mode) {
            foreach ([null, 'image/webp', 'video/webm'] as $mime) {
                $context = $this->context('aura', true);
                $context['page'] = $this->page('aura', background: $mode);
                $context['backgroundMimeType'] = $mime;
                $context['backgroundUrl'] = $mime === null ? null : '/private/media-without-extension';
                $context['profileImageUrl'] = '/private/profile.webp';
                $dom = $this->dom(view('pages.components.page-background', $context)->render());
                $this->assertCount(1, $dom->query('//*[@data-preview-background-slot]'));
                $this->assertCount(1, $dom->query('//template[@data-preview-background-template="image"]'));
                $this->assertCount(1, $dom->query('//template[@data-preview-background-template="video"]'));
                $media = $mode !== 'gradient' && $mime !== null;
                $this->assertCount(
                    $media ? 1 : 0,
                    $dom->query('//*[@data-preview-background-container and not(ancestor::template)]'),
                );
                $this->assertCount($media ? 0 : 1, $dom->query('//*[@data-preview-gradient]'));
                if ($media) {
                    $tag = $mime === 'video/webm' ? 'video' : 'img';
                    $this->assertCount(
                        1,
                        $dom->query('//'.$tag.'[@data-preview-background-media and not(ancestor::template)]'),
                    );
                }
            }
        }
    }

    public function test_component_claims_are_scoped_even_when_components_are_disabled(): void
    {
        $scope = app(ThemeRenderScope::class);
        $context = $this->context('humilis', false);
        $scope->run(function () use ($scope, $context): void {
            view('pages.components.page-background', $context)->render();
            view('pages.components.qr-code', $context)->render();
            view('pages.components.legal-sheet', $context)->render();
            foreach (['page-background', 'qr-code', 'legal-sheet'] as $component) {
                $this->assertTrue($scope->claimed($component));
            }
            $this->assertFalse($scope->requiresAlpine());
            try {
                view('pages.components.page-background', $context)->render();
                $this->fail('A second explicit background must fail.');
            } catch (ViewException $exception) {
                $this->assertStringContainsString('duplicate placement of page-background', $exception->getMessage());
            }
        });
        $this->assertFalse($scope->claimed('page-background'));
        $this->assertFalse($scope->requiresAlpine());

        foreach (['toggle', 'always', 'hide'] as $setting) {
            $scope->run(function () use ($scope, $setting, $context): void {
                $html = view('pages.components.qr-code', [
                    ...$context,
                    'page' => $this->page('humilis', qr: $setting),
                    'qrCodeUrl' => '/qr.svg',
                ])->render();
                $this->assertSame($setting !== 'hide', $scope->requiresAlpine());
                $this->assertSame($setting !== 'hide', str_contains($html, 'madlink-qr-popup'));
            });
        }
    }

    public function test_support_is_readable_without_javascript_and_has_explicit_wallet_actions(): void
    {
        $scope = app(ThemeRenderScope::class);
        $support = [
            ['platform' => 'paypal', 'url' => 'https://paypal.me/example'],
            ['platform' => 'bitcoin', 'url' => 'wallet-value'],
        ];
        foreach ([false, true] as $preview) {
            $scope->run(function () use ($scope, $support, $preview): void {
                $html = view('pages.components.support-button', [
                    'supportLinks' => $support,
                    'locale' => 'de',
                    'isPreview' => $preview,
                ])->render();
                $dom = $this->dom($html);
                $this->assertTrue($scope->requiresAlpine());
                $this->assertCount(1, $dom->query('//details//code[text()="wallet-value"]'));
                $this->assertCount(
                    1,
                    $dom->query('//details//a[@href="'.($preview ? '#' : 'https://paypal.me/example').'"]'),
                );
                $this->assertCount(0, $dom->query('//a[@href="wallet-value"]'));
                $this->assertCount(1, $dom->query('//a[@class="support-item"]/div[@class="support-item-action"]/svg[@aria-hidden="true"]'));
                $this->assertCount(1, $dom->query('//button[@class="support-item"]//svg[@class="support-copy-icon"]'));
                $this->assertStringContainsString('Wallet-Adresse kopieren', $html);
                $this->assertStringContainsString('<h3 class="bs-title">Support Me!</h3>', $html);
                $this->assertStringNotContainsString('Unterstütze mich!', $html);
                $this->assertStringContainsString('x-data="supportDialog()"', $html);
                $this->assertStringContainsString('x-ref="dialog" role="dialog"', $html);
                $this->assertStringNotContainsString('<script', $html);
                $this->assertStringNotContainsString('<style', $html);
            });
        }
        $scope->run(function () use ($scope): void {
            $this->assertSame(
                '',
                trim(
                    view('pages.components.support-button', [
                        'supportLinks' => [],
                        'locale' => 'en',
                        'isPreview' => false,
                    ])->render(),
                ),
            );
            $this->assertFalse($scope->requiresAlpine());
        });
    }

    public function test_legal_footer_and_sheet_use_prepared_links_titles_and_sanitized_bodies(): void
    {
        $legals = [
            [
                'type' => 'imprint',
                'title' => 'Impressum',
                'url' => '/prepared/imprint',
                'is_external' => false,
                'content_html' => '<p>Prepared imprint</p>',
            ],
            [
                'type' => 'privacy_policy',
                'title' => 'Privacy',
                'url' => 'https://example.test/privacy',
                'is_external' => true,
                'content_html' => null,
            ],
            [
                'type' => 'terms_of_service',
                'title' => 'Terms',
                'url' => '/prepared/terms',
                'is_external' => false,
                'content_html' => null,
            ],
        ];
        foreach ([false, true] as $preview) {
            $context = [...$this->context('humilis', $preview), 'legals' => $legals];
            $html = Blade::render(
                '<x-legal.footer :page="$page" :legals="$legals" :locale="$locale" :is-preview="$isPreview" />',
                $context,
            );
            $dom = $this->dom($html);
            $this->assertCount(
                1,
                $dom->query('//a[@href="'.($preview ? '#' : '/prepared/imprint').'" and text()="Impressum"]'),
            );
            $this->assertCount(
                $preview ? 0 : 1,
                $dom->query('//a[@href="https://example.test/privacy" and @target="_blank"]'),
            );
            $scope = app(ThemeRenderScope::class);
            $scope->run(function () use ($scope, $context): void {
                $html = view('pages.components.legal-sheet', $context)->render();
                $dom = $this->dom($html);
                $this->assertTrue($scope->requiresAlpine());
                $this->assertCount(1, $dom->query('//div[@role="dialog"]//h2[@class="bs-title"]'));
                $this->assertCount(0, $dom->query('//div[@role="dialog"]//h3[@class="bs-title"]'));
                $this->assertCount(2, $dom->query('//template[@data-legal-type]'));
                $this->assertCount(
                    1,
                    $dom->query('//template[@data-legal-type="imprint"]/p[text()="Prepared imprint"]'),
                );
                $this->assertStringContainsString('data-empty-content="No content provided."', $html);
                $this->assertStringContainsString('x-data="legalSheet()"', $html);
                $this->assertStringNotContainsString('<script', $html);
                $this->assertStringNotContainsString('<style', $html);
            });
        }
    }

    public function test_badges_and_donation_icons_have_collision_safe_ids_and_bounded_svg(): void
    {
        $this->assertSame(
            '',
            trim(
                view('pages.components.verified-badge', [
                    'verified' => false,
                    'style' => 'flower',
                    'locale' => 'en',
                ])->render(),
            ),
        );
        $html = '';
        foreach (['primary', 'flower'] as $style) {
            for ($instance = 0; $instance < 2; $instance++) {
                $html .= view('pages.components.verified-badge', [
                    'verified' => true,
                    'style' => $style,
                    'locale' => 'de',
                ])->render();
            }
        }
        foreach ([
            'kofi',
            'paypal',
            'patreon',
            'buymeacoffee',
            'bitcoin',
            'ethereum',
            'litecoin',
            'dogecoin',
            'tron',
            'solana',
            'monero',
            'xrp',
            'xlm',
            'cardano',
            'polkadot',
            'polygon',
        ] as $style) {
            for ($instance = 0; $instance < 2; $instance++) {
                $html .= view('pages.components.donation-icons', ['style' => $style])->render();
            }
        }
        $dom = $this->dom($html);
        $ids = [];
        foreach ($dom->query('//*[@id]') as $node) {
            $ids[] = $this->attribute($node, 'id');
        }
        $this->assertSame([], array_keys(array_filter(array_count_values($ids), fn (int $count): bool => $count > 1)));
        foreach ($dom->query('//svg') as $svg) {
            $this->assertStringContainsString('width: 24px', $this->attribute($svg, 'style'));
            $this->assertStringContainsString('height: 24px', $this->attribute($svg, 'style'));
            $this->assertStringContainsString('overflow: hidden', $this->attribute($svg, 'style'));
        }
        preg_match_all('/url\(#([^\)]+)\)/', $html, $references);
        foreach ($references[1] as $id) {
            $this->assertContains($id, $ids);
        }
        $this->assertStringContainsString('aria-label="Verifiziert"', $html);
    }

    public function test_social_icons_localize_accessible_labels_and_disable_preview_navigation(): void
    {
        $socialLinks = [
            ['platform' => 'website', 'url' => 'https://example.test'],
            ['platform' => 'email', 'url' => 'mailto:hello@example.test'],
        ];
        foreach ([false, true] as $preview) {
            $html = view('pages.components.social-icons', [
                'socialLinks' => $socialLinks,
                'locale' => 'de',
                'isPreview' => $preview,
            ])->render();
            $dom = $this->dom($html);
            $this->assertCount(1, $dom->query('//nav[@aria-label="Soziale Netzwerke"]'));
            $this->assertCount(1, $dom->query('//a[@aria-label="Webseite"]'));
            $this->assertCount(1, $dom->query('//a[@aria-label="E-Mail"]'));
            $this->assertCount(2, $dom->query('//svg[@aria-hidden="true" and @focusable="false"]'));
            $this->assertCount($preview ? 2 : 0, $dom->query('//a[@href="#"]'));
            $this->assertCount(
                $preview ? 0 : 1,
                $dom->query('//a[@href="mailto:hello@example.test" and not(@target)]'),
            );
            $this->assertCount(
                $preview ? 0 : 1,
                $dom->query('//a[@href="https://example.test" and @target="_blank" and @rel="noopener"]'),
            );
        }
    }

    public function test_shared_styles_accept_only_their_explicit_prepared_inputs(): void
    {
        $context = $this->context('humilis', false);
        $html = view('pages.components.style.font-faces', ['fontConfig' => $context['fontConfig']])->render();
        $this->assertSame(1, substr_count($html, '@font-face'));
        $this->assertStringContainsString("url('/fonts/prepared.woff2')", $html);
        $css = view('pages.components.style.link-button-css', [
            'linkButtonConfig' => $context['linkButtonConfig'],
        ])->render();
        $this->assertStringContainsString('background: #123456;', $css);
        $this->assertStringContainsString('color: #ffffff;', $css);
        $this->assertStringContainsString('--btn-shadow-color: #654321;', $css);
        $this->assertStringContainsString('[data-preview-link-type="link_button"]', $css);
    }

    public function test_button_shadow_styles_keep_their_fallbacks_for_resolved_auto_color(): void
    {
        $config = $this->context('humilis', false)['linkButtonConfig'];
        $fallbacks = [
            'drop_right' => '4px 4px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9))',
            'drop_left' => '-4px 4px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9))',
            'plain' => 'var(--btn-shadow-color, rgba(6, 24, 44, 0.4))',
            'inset' => 'var(--btn-shadow-color, rgb(50, 50, 93))',
            'glossy' => 'var(--btn-shadow-color, #000)',
        ];

        foreach ($fallbacks as $style => $fallback) {
            foreach ([false, true] as $global) {
                $css = view('pages.components.style.link-button-css', ['linkButtonConfig' => [
                    ...$config,
                    'shadow_type' => $style,
                    'effective_shadow_color' => $global ? '#654321' : null,
                ]])->render();

                $this->assertStringContainsString($fallback, $css, $style);
                if ($global) {
                    $this->assertStringContainsString('--btn-shadow-color: #654321;', $css, $style);
                } else {
                    $this->assertStringNotContainsString('--btn-shadow-color:', $css, $style);
                }
            }
        }
    }

    private function page(
        string $theme,
        ?string $bio = null,
        bool $verified = false,
        string $background = 'gradient',
        string $qr = 'hide',
    ): PageDisplay {
        return new PageDisplay(
            '01K00000000000000000000001',
            'display-only',
            '<Page>',
            $bio,
            $theme,
            ['background' => $background, 'qr_code' => $qr],
            [],
            [],
            $verified,
            'https://example.test/display-only',
            marketing_preferences: false,
        );
    }

    /** @return array<string, mixed> */
    private function context(string $theme, bool $preview): array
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
            'page' => $this->page($theme),
            'links' => [],
            'profileImageUrl' => null,
            'backgroundUrl' => null,
            'backgroundMimeType' => null,
            'qrCodeUrl' => null,
            'gradient' => new GradientValue('custom', 'Custom', 'linear-gradient(45deg, #000000, #ffffff)'),
            'accentColor' => '#ffffff',
            'fontConfig' => ['head' => $font, 'body' => $font],
            'linkButtonConfig' => [
                'margin_x' => 0,
                'gap' => 14,
                'form' => 'rounded',
                'shadow_type' => 'drop_right',
                'type' => 'filled',
                'color_custom' => true,
                'default_color' => '#123456',
                'text_color_custom' => true,
                'default_text_color' => '#ffffff',
                'shadow_color_custom' => true,
                'shadow_color' => '#654321',
                'background_color' => '#123456',
                'text_color' => '#ffffff',
                'effective_shadow_color' => '#654321',
            ],
            'avatarBorderRadius' => $theme === 'aviditas' ? null : '50%',
            'avatarBreakpointClass' => match ($theme) {
                'aura' => 'aura-avatar-wrapper',
                'humilis' => 'humilis-avatar',
                default => null,
            },
            'avatarBreakpoints' => [],
            'legals' => [],
            'locale' => 'en',
            'isPreview' => $preview,
            'previewTemplateLink' => $preview ? new LinkDisplay(null, '__preview_link__', '', '#') : null,
            'themeAssets' => [],
        ];
    }

    private function attribute(?DOMNode $node, string $name): string
    {
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node->getAttribute($name);
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML(
                '<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }
}
