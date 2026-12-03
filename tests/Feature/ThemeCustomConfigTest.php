<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\ThemeRegistry;
use Tests\TestCase;

class ThemeCustomConfigTest extends TestCase
{
    public function test_standard_uses_manifest_and_custom_null_means_auto_without_mutating_saved_values(): void
    {
        $theme = app(ThemeRegistry::class)->get('aura');
        $page = new Page()->forceFill([
            'theme' => 'aura',
            'theme_config' => [
                'link_button' => [
                    'color_custom' => false,
                    'default_color' => '#123456',
                    'shadow_custom' => false,
                    'shadow_type' => 'none',
                ],
            ],
        ]);
        $factory = app(DisplayDataFactory::class);
        $design = $factory->design($page, $theme);
        $this->assertSame(
            $theme?->defaultConfig['link_button']['default_color'],
            $design['link_button']['default_color'],
        );
        $this->assertSame('drop_left', $design['link_button']['shadow_type']);
        $this->assertSame('#123456', $page->theme_config['link_button']['default_color']);
        $page->theme_config = ['link_button' => [
            'color_custom' => true,
            'default_color' => null,
            'shadow_custom' => true,
            'shadow_type' => 'none',
            'gap_x_custom' => true,
            'gap_x' => 0,
        ]];
        $design = $factory->design($page, $theme);
        $this->assertNull($design['link_button']['default_color']);
        $this->assertSame('none', $design['link_button']['shadow_type']);
        $this->assertSame(0, $design['link_button']['gap_x']);
    }

    public function test_switches_are_rejected_in_manifests(): void
    {
        foreach ([
            'font' => ['custom' => false],
            'avatar' => ['custom' => true],
            'link_button' => ['color_custom' => true],
        ] as $group => $value) {
            $validator = \Illuminate\Support\Facades\Validator::make(['default_config' => [
                $group => $value,
            ]], \App\Theming\Manifest\DesignConfigRules::manifestRules('default_config'));
            $this->assertTrue($validator->fails());
        }
    }
}
