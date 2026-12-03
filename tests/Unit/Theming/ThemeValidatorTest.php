<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Enums\LinkType;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeValidator;
use Tests\TestCase;

final class ThemeValidatorTest extends TestCase
{
    private string $tempRoot;

    private ThemeValidator $validator;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-themes-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
        $this->validator = new ThemeValidator;
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_valid_theme_directory_produces_valid_theme(): void
    {
        $this->makeTheme('example', [
            'slug' => 'example',
            'name' => 'Aura',
            'preview_gradient' => 'sunset-lavender',
            'builtin' => true,
            'default_config' => ['background' => 'gradient'],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/example');

        $this->assertTrue($theme->valid);
        $this->assertSame([], $theme->faults);
        $this->assertSame('example', $theme->slug);
        $this->assertSame('Aura', $theme->name);
        $this->assertSame('sunset-lavender', $theme->previewGradient);
        $this->assertFalse($theme->builtin, 'Manifest claims cannot grant built-in identity.');
        $this->assertSame(LinkType::LinkButton, $theme->linkType);
        $this->assertFalse($theme->avatarCustomizable);
        $this->assertSame(['background' => 'gradient'], $theme->defaultConfig);
        $this->assertSame('themes::example.theme', $theme->viewName);
        $this->assertSame('themes::example.css', $theme->cssViewName);
    }

    public function test_builtin_defaults_to_false_when_omitted(): void
    {
        $this->makeTheme('custom', [
            'slug' => 'custom',
            'name' => 'Custom',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/custom');

        $this->assertTrue($theme->valid);
        $this->assertFalse($theme->builtin);
    }

    public function test_name_falls_back_to_capitalized_slug_when_missing(): void
    {
        $this->makeTheme('neon', [
            'slug' => 'neon',
            'name' => null,
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/neon');

        $this->assertSame('Neon', $theme->name);
        $this->assertFalse($theme->valid);
    }

    public function test_missing_theme_toml_is_invalid(): void
    {
        mkdir($this->tempRoot.'/broken', 0o777, true);
        file_put_contents($this->tempRoot.'/broken/theme.blade.php', '<div></div>');
        file_put_contents($this->tempRoot.'/broken/css.blade.php', '<style></style>');

        $theme = $this->validator->validate($this->tempRoot.'/broken');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('theme.toml', implode(' | ', $theme->faults));
    }

    public function test_missing_required_blade_files_are_flagged(): void
    {
        mkdir($this->tempRoot.'/incomplete', 0o777, true);
        file_put_contents($this->tempRoot.'/incomplete/theme.toml', TomlManifest::encode([
            'slug' => 'incomplete',
            'default_config' => [],
        ]));

        $theme = $this->validator->validate($this->tempRoot.'/incomplete');

        $this->assertFalse($theme->valid);
        $faults = implode(' | ', $theme->faults);
        $this->assertStringContainsString('theme.blade.php', $faults);
        $this->assertStringContainsString('css.blade.php', $faults);
    }

    public function test_invalid_toml_is_flagged(): void
    {
        mkdir($this->tempRoot.'/badjson', 0o777, true);
        file_put_contents($this->tempRoot.'/badjson/theme.blade.php', '<div></div>');
        file_put_contents($this->tempRoot.'/badjson/css.blade.php', '<style></style>');
        file_put_contents($this->tempRoot.'/badjson/theme.toml', '{not valid json');

        $theme = $this->validator->validate($this->tempRoot.'/badjson');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('theme.toml', implode(' | ', $theme->faults));
    }

    public function test_slug_mismatch_with_directory_is_flagged(): void
    {
        $this->makeTheme('dir-a', [
            'slug' => 'slug-b',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/dir-a');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('does not match directory', implode(' | ', $theme->faults));
    }

    public function test_slug_with_dot_is_rejected(): void
    {
        $this->makeTheme('my.theme', [
            'slug' => 'my.theme',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/my.theme');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('dots are not allowed', implode(' | ', $theme->faults));
    }

    public function test_static_accent_light_is_accepted(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'default_config' => [],
            'static_accent' => 'light',
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertSame('light', $theme->staticAccent);
    }

    public function test_static_accent_dark_is_accepted(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'default_config' => [],
            'static_accent' => 'dark',
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertSame('dark', $theme->staticAccent);
    }

    public function test_static_accent_omitted_defaults_to_null(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertNull($theme->staticAccent);
    }

    public function test_static_accent_invalid_value_is_flagged(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'default_config' => [],
            'static_accent' => 'purple',
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('static_accent', implode(' | ', $theme->faults));
    }

    public function test_slug_with_uppercase_is_rejected(): void
    {
        $this->makeTheme('MyTheme', [
            'slug' => 'MyTheme',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/MyTheme');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('Invalid slug', implode(' | ', $theme->faults));
    }

    public function test_missing_default_config_is_flagged(): void
    {
        $this->makeTheme('nocfg', [
            'slug' => 'nocfg',
            'name' => 'NoCfg',
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/nocfg');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('default_config', implode(' | ', $theme->faults));
    }

    public function test_missing_preview_gradient_is_invalid(): void
    {
        $this->makeTheme('nogradient', [
            'slug' => 'nogradient',
            'preview_gradient' => null,
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/nogradient');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('preview_gradient', implode(' | ', $theme->faults));
    }

    public function test_invalid_link_type_is_flagged(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'link_type' => 'unknown',
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('link_type', implode(' | ', $theme->faults));
    }

    public function test_customizable_avatar_requires_valid_defaults(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'avatar_customizable' => true,
            'default_config' => [
                'avatar' => [
                    'border-radius' => '51%',
                ],
            ],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('border-radius', implode(' | ', $theme->faults));
    }

    public function test_non_customizable_avatar_does_not_require_avatar_defaults(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'avatar_customizable' => false,
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
    }

    public function test_customizable_avatar_accepts_selector_and_empty_breakpoints(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'avatar_customizable' => true,
            'avatar_breakpoint_class' => 'alpha-avatar_2',
            'default_config' => [
                'avatar' => [
                    'border-radius' => '50%',
                    'breakpoints' => [],
                ],
            ],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertSame('alpha-avatar_2', $theme->avatarBreakpointClass);
    }

    public function test_customizable_avatar_accepts_populated_default_breakpoints(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'avatar_customizable' => true,
            'avatar_breakpoint_class' => 'alpha-avatar',
            'default_config' => [
                'avatar' => [
                    'border-radius' => '50%',
                    'breakpoints' => [
                        ['max-height' => 200, 'x' => 640, 'max-width' => 200],
                    ],
                ],
            ],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
    }

    public function test_non_customizable_avatar_accepts_null_selector(): void
    {
        $this->makeTheme('alpha', [
            'slug' => 'alpha',
            'avatar_customizable' => false,
            'avatar_breakpoint_class' => null,
            'default_config' => [],
        ]);

        $theme = $this->validator->validate($this->tempRoot.'/alpha');

        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertNull($theme->avatarBreakpointClass);
    }

    public function test_avatar_breakpoint_selector_rejects_unsafe_or_missing_values(): void
    {
        foreach ([null, '', 'two classes', '.alpha', 'alpha:hover', 'alpha{color:red}'] as $selector) {
            $this->makeTheme('alpha', [
                'slug' => 'alpha',
                'avatar_customizable' => true,
                'avatar_breakpoint_class' => $selector,
                'default_config' => [
                    'avatar' => [
                        'border-radius' => '50%',
                        'breakpoints' => [],
                    ],
                ],
            ]);

            $theme = $this->validator->validate($this->tempRoot.'/alpha');
            $this->assertFalse($theme->valid, 'Selector unexpectedly accepted: '.var_export($selector, true));
            $this->removeDirectory($this->tempRoot.'/alpha');
        }
    }

    public function test_avatar_default_breakpoints_reject_malformed_entries(): void
    {
        $invalidBreakpoints = [
            [['x' => 640, 'max-width' => 200]],
            [['x' => 640, 'max-width' => 200, 'max-height' => 200, 'extra' => 1]],
            [['x' => 0, 'max-width' => 200, 'max-height' => 200]],
            [['x' => 7681, 'max-width' => 200, 'max-height' => 200]],
            [['x' => 640, 'max-width' => 0, 'max-height' => 200]],
            [['x' => 640, 'max-width' => 200, 'max-height' => 4097]],
            [
                ['x' => 640, 'max-width' => 200, 'max-height' => 200],
                ['x' => 640, 'max-width' => 100, 'max-height' => 100],
            ],
            array_map(
                static fn (int $x): array => ['x' => $x, 'max-width' => 200, 'max-height' => 200],
                range(1, 11),
            ),
        ];

        foreach ($invalidBreakpoints as $breakpoints) {
            $this->makeTheme('alpha', [
                'slug' => 'alpha',
                'avatar_customizable' => true,
                'avatar_breakpoint_class' => 'alpha-avatar',
                'default_config' => ['avatar' => [
                    'border-radius' => '50%',
                    'breakpoints' => $breakpoints,
                ]],
            ]);

            $theme = $this->validator->validate($this->tempRoot.'/alpha');
            $this->assertFalse($theme->valid, 'Breakpoints unexpectedly accepted: '.json_encode($breakpoints));
            $this->removeDirectory($this->tempRoot.'/alpha');
        }
    }

    /**
     * Create a complete theme directory with the given manifest.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function makeTheme(string $slug, array $manifest): void
    {
        $manifest = array_replace([
            'name' => ucfirst($slug),
            'preview_gradient' => 'brand-default',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'link_type' => 'link_button',
            'avatar_customizable' => false,
        ], $manifest);
        if (isset($manifest['default_config']) && is_array($manifest['default_config'])) {
            $manifest['default_config'] = (object) $manifest['default_config'];
        }
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);
        file_put_contents($dir.'/theme.blade.php', '<div></div>');
        file_put_contents($dir.'/css.blade.php', '<style></style>');
        file_put_contents($dir.'/theme.toml', TomlManifest::encode($manifest));
    }

    private function removeDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $entries = scandir($path) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path.'/'.$entry;
            is_dir($full) ? $this->removeDirectory($full) : unlink($full);
        }
        rmdir($path);
    }
}
