<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Services\ColorService;
use App\Theming\Manifest\DesignConfigRules;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ThemeCustomConfigTest extends TestCase
{
    public function test_switched_off_fields_render_core_values_and_keep_saved_custom_values(): void
    {
        $theme = app(ThemeRegistry::class)->get('aura');
        $page = new Page()->forceFill([
            'theme' => 'aura',
            'theme_config' => [
                'link_button' => [
                    'color_custom' => false,
                    'default_color' => '#123456',
                    'shadow_custom' => false,
                    'shadow_type' => 'drop_left',
                ],
            ],
        ]);
        $factory = app(DisplayDataFactory::class);
        $design = $factory->design($page, $theme);
        $this->assertNull($design['link_button']['default_color']);
        $this->assertSame('none', $design['link_button']['shadow_type']);
        $this->assertSame('#123456', $page->theme_config['link_button']['default_color']);
        $this->assertSame('drop_left', $page->theme_config['link_button']['shadow_type']);
        $page->theme_config = ['link_button' => [
            'color_custom' => true,
            'default_color' => null,
            'shadow_custom' => true,
            'shadow_type' => 'drop_left',
            'gap_x_custom' => true,
            'gap_x' => 0,
        ]];
        $design = $factory->design($page, $theme);
        $this->assertNull($design['link_button']['default_color']);
        $this->assertSame('drop_left', $design['link_button']['shadow_type']);
        $this->assertSame(0, $design['link_button']['gap_x']);
    }

    public function test_empty_config_renders_the_same_core_values_on_every_theme_except_the_avatar(): void
    {
        $factory = app(DisplayDataFactory::class);
        $designs = [];
        foreach (['humilis', 'aura'] as $slug) {
            $page = new Page()->forceFill(['theme' => $slug, 'theme_config' => []]);
            $designs[$slug] = $factory->design($page, app(ThemeRegistry::class)->get($slug));
        }

        $this->assertSame([
            'head' => ['family' => 'geist', 'weight' => 700],
            'body' => ['family' => 'geist', 'weight' => 500],
        ], $designs['humilis']['font']);
        $this->assertSame([
            'gap_x' => 0,
            'gap_y' => 14,
            'form' => 'rounded',
            'shadow_type' => 'none',
            'type' => 'filled',
            'default_color' => null,
            'default_text_color' => null,
            'shadow_color' => null,
        ], $designs['humilis']['link_button']);
        $this->assertSame('brand-default', $designs['humilis']['gradient']);
        $this->assertSame('toggle', $designs['humilis']['qr_code']);
        $this->assertNull($designs['humilis']['accent_color']);
        $this->assertFalse($designs['humilis']['accent_color_active']);
        $this->assertSame(
            ['border-radius' => '50%', 'breakpoints' => [['x' => 7680, 'max-width' => 168, 'max-height' => 168]]],
            $designs['humilis']['avatar'],
        );
        $this->assertSame(
            ['border-radius' => '10%', 'breakpoints' => [['x' => 1000, 'max-width' => 200, 'max-height' => 200]]],
            $designs['aura']['avatar'],
        );
        $this->assertSame(
            array_diff_key($designs['humilis'], ['avatar' => true]),
            array_diff_key($designs['aura'], ['avatar' => true]),
        );
    }

    public function test_auto_accent_ignores_manifest_accent_but_keeps_static_accent(): void
    {
        $colors = app(ColorService::class);
        $factory = app(DisplayDataFactory::class);
        $accent = function (string $slug) use ($colors, $factory): string {
            $page = new Page()->forceFill(['theme' => $slug, 'theme_config' => []]);
            $page->theme_config = $factory->design($page, app(ThemeRegistry::class)->get($slug));

            return $colors->resolveAccentColor($page, false);
        };

        $this->assertSame(ColorService::resolveAccentColorFromGradient(['gradient' => 'brand-default']), $accent('aura'));
        $this->assertNotSame('#ffdaa3', $accent('aura'));
        $this->assertSame(ColorService::LIGHT, $accent('aviditas'));
    }

    public function test_invalid_switched_on_values_fall_back_to_core_and_avatar_to_theme(): void
    {
        $theme = app(ThemeRegistry::class)->get('humilis');
        $page = new Page()->forceFill(['theme' => 'humilis', 'theme_config' => [
            'link_button' => ['gap_y_custom' => true, 'gap_y' => 999],
            'avatar' => ['custom' => true, 'border-radius' => '12%', 'breakpoints' => [['x' => 'wide']]],
        ]]);
        $design = app(DisplayDataFactory::class)->design($page, $theme);

        $this->assertSame(14, $design['link_button']['gap_y']);
        $this->assertSame('12%', $design['avatar']['border-radius']);
        $this->assertSame([['x' => 7680, 'max-width' => 168, 'max-height' => 168]], $design['avatar']['breakpoints']);
    }

    public function test_switches_are_rejected_in_manifests(): void
    {
        foreach ([
            'font' => ['custom' => false],
            'avatar' => ['custom' => true],
            'link_button' => ['color_custom' => true],
            'accent_color_active' => true,
        ] as $group => $value) {
            $validator = Validator::make(['default_config' => [
                $group => $value,
            ]], DesignConfigRules::manifestRules('default_config'));
            $this->assertTrue($validator->fails());
        }
    }
}
