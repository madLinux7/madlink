<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GlobalSetting;
use App\Enums\LinkType;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Services\GlobalSettingsService;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\PageDisplay;
use App\Theming\Rendering\ThemeRenderScope;
use App\Theming\Theme;
use Error;
use LogicException;
use Tests\TestCase;

final class ThemeDisplayBoundaryTest extends TestCase
{
    public function test_display_projection_has_exact_readonly_properties_and_no_model_capabilities(): void
    {
        $this->mock(GlobalSettingsService::class)
            ->shouldReceive('enabled')
            ->with(GlobalSetting::StrictEuComplianceMode)
            ->andReturn(false);

        $page = new Page()->forceFill([
            'id' => '01K00000000000000000000001',
            'slug' => 'display-only',
            'title' => '<b>Plain text</b>',
            'theme' => 'fixture',
            'bio' => null,
            'is_verified' => true,
            'owner_user_id' => 'PRIVATE_OWNER',
            'custom_css' => 'PRIVATE_CSS',
            'seo_title' => 'PRIVATE_SEO',
            'image_path' => 'uploads/PRIVATE_PATH',
            'social_links' => [
                ['platform' => 'x', 'url' => 'https://x.com/example', 'secret' => 'HIDDEN'],
                ['platform' => 'github', 'url' => 'https://foreign.example/profile'],
                ['platform' => 'website', 'url' => 'javascript:alert(1)'],
                ['platform' => 'email', 'url' => 'mailto:hello@example.org'],
            ],
            'support_links' => [
                ['platform' => 'bitcoin', 'url' => 'bc1-wallet', 'secret' => 'HIDDEN'],
                ['platform' => 'paypal', 'url' => 'javascript:alert(1)'],
            ],
        ]);
        $page->setRelation('owner', new User()->forceFill(['email' => 'FOREIGN_ACCOUNT_SENTINEL']));
        $factory = app(DisplayDataFactory::class);
        $display = $factory->page($page, $factory->design($page, $this->theme()));

        $this->assertInstanceOf(PageDisplay::class, $display);
        $this->assertFalse($display->marketing_preferences);
        $this->assertSame(
            [
                'id',
                'slug',
                'title',
                'bio',
                'theme',
                'theme_config',
                'social_links',
                'support_links',
                'is_verified',
                'public_url',
                'marketing_preferences',
            ],
            array_keys(get_object_vars($display)),
        );
        $this->assertSame(['__construct', 'publicUrl'], get_class_methods($display));
        $this->assertSame($page->publicUrl(), $display->publicUrl());
        $this->assertSame('<b>Plain text</b>', $display->title);
        $this->assertSame(
            [
                ['platform' => 'twitter', 'url' => 'https://x.com/example'],
                ['platform' => 'email', 'url' => 'mailto:hello@example.org'],
            ],
            $display->social_links,
        );
        $this->assertSame([['platform' => 'bitcoin', 'url' => 'bc1-wallet']], $display->support_links);
        $this->assertStringNotContainsString('PRIVATE', json_encode($display, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('FOREIGN_ACCOUNT', json_encode($display, JSON_THROW_ON_ERROR));

        $this->expectException(Error::class);
        $display->theme_config['background'] = 'custom';
    }

    public function test_design_projection_uses_shared_validation_and_removes_unknown_nested_values(): void
    {
        $page = new Page()->forceFill([
            'theme_config' => [
                'background' => 'invalid',
                'gradient' => 'custom',
                'custom_gradient' => 'url(https://remote.test)',
                'computed_accent_color' => '#abcdef',
                'media_path' => 'PRIVATE_PATH',
                'accent_color_active' => true,
                'accent_color' => '#fff; color:red',
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'inter', 'weight' => 725, 'file' => 'PRIVATE_FILE'],
                ],
                'avatar' => [
                    'breakpoints' => [['x' => 800, 'max-width' => 20, 'max-height' => 30, 'path' => 'PRIVATE_PATH']],
                ],
                'link_button' => [
                    'gap_x_custom' => true,
                    'gap_y_custom' => true,
                    'color_custom' => true,
                    'gap_x' => 999,
                    'gap_y' => 20,
                    'default_color' => 'red;display:none',
                    'unknown' => 'PRIVATE',
                ],
            ],
        ]);
        $design = app(DisplayDataFactory::class)->design($page, $this->theme());

        $this->assertSame('gradient', $design['background']);
        $this->assertSame('brand-default', $design['gradient']);
        $this->assertNull($design['custom_gradient']);
        $this->assertFalse($design['accent_color_active']);
        $this->assertNull($design['accent_color']);
        $this->assertSame(['family' => 'inter', 'weight' => 700], $design['font']['head']);
        $this->assertNull($design['avatar']);
        $this->assertSame(0, $design['link_button']['gap_x']);
        $this->assertSame(20, $design['link_button']['gap_y']);
        $this->assertNull($design['link_button']['default_color']);
        $this->assertStringNotContainsString('PRIVATE', json_encode($design, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('computed_accent_color', $design);
    }

    public function test_link_projection_preserves_draft_keys_and_strips_model_fields(): void
    {
        $link = new Link()->forceFill([
            'id' => null,
            'preview_client_key' => 'draft-editor-42',
            'title' => 'Draft',
            'url' => 'https://example.org/?utm_source=prepared#anchor',
            'thumbnail_path' => 'PRIVATE_PATH',
            'preview_favicon_path' => null,
            'thumbnail_position' => null,
            'thumbnail_type' => 'invalid',
            'title_position' => null,
            'favicon_position' => null,
            'is_visible' => true,
            'schedule_start' => '2099-01-01',
            'custom_css' => 'background: url(https://remote.example/track);',
            'design_presets' => ['private' => 'SECRET'],
            'sort_order' => -1,
        ]);
        $display = app(DisplayDataFactory::class)->link($link, '/api/authorized-thumbnail');

        $this->assertInstanceOf(LinkDisplay::class, $display);
        $this->assertNull($display->id);
        $this->assertSame('draft-editor-42', $display->key);
        $this->assertSame($link->url, $display->url);
        $this->assertSame('/api/authorized-thumbnail', $display->thumbnail_url);
        $this->assertSame('left', $display->thumbnail_position);
        $this->assertSame('rect', $display->thumbnail_type);
        $this->assertSame('top-left', $display->favicon_position);
        $this->assertSame('center', $display->title_position);
        $this->assertSame(0, $display->sort_order);
        $this->assertNull($display->custom_css);
        $this->assertSame(['__construct'], get_class_methods($display));
        $this->assertSame(
            [
                'id',
                'key',
                'title',
                'url',
                'thumbnail_url',
                'favicon_url',
                'thumbnail_position',
                'thumbnail_type',
                'favicon_position',
                'title_position',
                'hide_title',
                'is_top',
                'sort_order',
                'custom_css',
            ],
            array_keys(get_object_vars($display)),
        );
        $this->assertStringNotContainsString('PRIVATE', json_encode($display, JSON_THROW_ON_ERROR));

        $this->expectException(Error::class);
        $display->title = 'Changed';
    }

    public function test_safe_link_css_is_prepared_instead_of_discarded(): void
    {
        $link = new Link()->forceFill([
            'id' => '01K00000000000000000000002',
            'title' => 'Safe styling',
            'url' => 'https://example.org',
            'custom_css' => 'color: #123456;',
        ]);
        $display = app(DisplayDataFactory::class)->link($link, null);

        $this->assertNotNull($display->custom_css);
        $this->assertStringContainsString('#123456', $display->custom_css);
        foreach (['link-button', 'link-tile', 'link-tile-top'] as $component) {
            foreach ([false, true] as $preview) {
                $html = view('pages.components.'.$component, ['link' => $display, 'isPreview' => $preview])->render();
                $this->assertStringContainsString('style="color:#123456"', $html);
            }
        }
    }

    public function test_scope_restores_parent_state_and_cleans_up_after_exceptions(): void
    {
        $scope = app(ThemeRenderScope::class);
        $this->assertTrue($scope->claim('page-background'));
        $this->assertFalse($scope->claimed('page-background'));
        $scope->run(function () use ($scope): void {
            $scope->claim('page-background');
            $scope->requireAlpine();
            try {
                $scope->run(function () use ($scope): void {
                    $this->assertFalse($scope->requiresAlpine());
                    $scope->claim('page-background');
                    $scope->claim('page-background');
                });
                $this->fail('Duplicate placement must raise a diagnostic.');
            } catch (LogicException $error) {
                $this->assertStringContainsString('duplicate placement of page-background', $error->getMessage());
            }
            $this->assertTrue($scope->claimed('page-background'));
            $this->assertTrue($scope->requiresAlpine());
            $this->assertFalse($scope->claimed('qr-code'));
        });
        $this->assertFalse($scope->claimed('page-background'));
        $this->assertFalse($scope->requiresAlpine());
    }

    public function test_prepared_button_colors_keep_contrast_for_supported_color_forms(): void
    {
        $factory = app(DisplayDataFactory::class);
        foreach ([
            ['black',                       '#ffffff'],
            ['white',                       '#1a1a2e'],
            ['rebeccapurple',               '#ffffff'],
            ['#000f',                       '#ffffff'],
            ['#ffffffff',                   '#1a1a2e'],
            ['rgb(0 0 0)',                  '#ffffff'],
            ['rgba(100%, 100%, 100%, 0.8)', '#1a1a2e'],
            ['hsl(240deg 100% 50%)',        '#ffffff'],
            ['hsl(0turn 0% 100%)',          '#1a1a2e'],
        ] as [$color, $expected]) {
            $page = new Page()->forceFill([
                'theme_config' => ['link_button' => ['color_custom' => true, 'default_color' => $color]],
            ]);
            $design = $factory->design($page, $this->theme());
            $buttons = $factory->buttons($design, '#ffffff', '#ffffff');

            $this->assertSame($color, $buttons['background_color']);
            $this->assertSame($expected, $buttons['text_color'], $color);
        }
    }

    private function theme(): Theme
    {
        return new Theme(
            slug: 'fixture',
            name: 'Fixture',
            previewGradient: 'brand-default',
            builtin: false,
            linkType: LinkType::LinkButton,
            avatarCustomizable: false,
            avatarBreakpointClass: null,
            defaultConfig: [],
            viewName: 'fixture',
            cssViewName: 'fixture-css',
            path: '',
            valid: true,
            faults: [],
        );
    }
}
