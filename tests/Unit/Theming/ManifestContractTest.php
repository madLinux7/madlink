<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Enums\GradientPreset;
use App\Http\Resources\ThemeResource;
use App\Services\FontService;
use App\Theming\DesignConfigDefaults;
use App\Theming\Manifest\DesignConfigRules;
use App\Theming\Manifest\ManifestSchema;
use App\Theming\Manifest\SafeColor;
use App\Theming\Manifest\SemVersion;
use App\Theming\Manifest\SpdxExpression;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Theme;
use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\TestCase;

final class ManifestContractTest extends TestCase
{
    private string $path;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->path = storage_path('framework/testing/theme-contract-'.uniqid().'/example');
        File::ensureDirectoryExists($this->path);
        file_put_contents($this->path.'/theme.blade.php', '<main>Example</main>');
        file_put_contents($this->path.'/css.blade.php', '.example { color: white; }');
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory(\dirname($this->path));
        parent::tearDown();
    }

    #[DataProvider('invalidManifestFields')]
    public function test_known_fields_have_strict_types_and_values(string $field, mixed $value): void
    {
        $manifest = $this->manifest();
        $manifest[$field] = $value;
        $theme = $this->validate($manifest);
        $this->assertFalse($theme->valid, $field.' unexpectedly accepted '.json_encode($value));
        $this->assertStringContainsString($field, implode(' | ', $theme->faults));
    }

    public static function invalidManifestFields(): array
    {
        $cases = [];
        foreach ([
            'slug' => ['different', 1, null],
            'name' => ['', '  ', 42, null, str_repeat('a', 256)],
            'contract_version' => [null, '1', 1.0, true, 2],
            'theme_version' => [null, 0, -1, 1.0, true, '1', '0.1.0', 'v1.0.0', '1.0', '01.0.0', '1.0.0-01'],
            'madlink_min_version' => [null, 'latest', '^0.1.0', '<1.0.0', '>=0.2.0', '0.2.0', '>=0.0.1 <0.1.0'],
            'author' => ['', false, str_repeat('a', 256)],
            'license' => ['', true, 'Not-A-License', 'MIT OR', 'MIT WITH Invented'],
            'repository_url' => [
                'https://gitlab.com/group/theme',
                'https://gitlab.com/group/subgroup/theme',
                'http://github.com/a/b',
                'https://github.com/a/b.git',
                'https://github.com/a/b/',
                'https://a@github.com/a/b',
                'https://github.com/a/b?q=1',
                'https://github.com/a/b#readme',
            ],
            'preview_gradient' => [null, 'custom', 'https://example.org/preview', true],
            'link_type' => [null, 'unknown', true],
            'avatar_customizable' => [null, 1, 'true'],
            'avatar_breakpoint_class' => [42, 'other-avatar', 'two classes'],
            'static_accent' => [false, '', 'purple'],
            'requires_alpine' => [1, 'false'],
            'default_config' => [null, [], true, 'text'],
            'assets' => [
                [],
                true,
                (object) ['extra' => []],
                (object) ['styles' => (object) []],
                (object) ['scripts' => 'assets/a.js'],
            ],
        ] as $field => $values) {
            foreach ($values as $index => $value) {
                $cases[$field.'-'.$index] = [$field, $value];
            }
        }

        return $cases;
    }

    public function test_removed_fields_are_rejected_even_with_valid_new_contract(): void
    {
        foreach (['version' => 1, 'madlink_version' => '>=0.1.0', 'short' => 'ex'] as $field => $value) {
            $theme = $this->validate([...$this->manifest(), $field => $value]);
            $this->assertFalse($theme->valid, $field);
            $this->assertStringContainsString($field, implode(' | ', $theme->faults));
        }
    }

    public function test_minimum_uses_semver_precedence_and_accepts_reordered_fields(): void
    {
        config(['madlink.version' => '1.0.0-rc.2']);
        foreach (['0.9.9', '1.0.0-rc.1', '1.0.0-rc.2+build'] as $minimum) {
            $theme = $this->validate(array_reverse([...$this->manifest(), 'madlink_min_version' => $minimum], true));
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        }
        foreach (['1.0.0', '1.0.0-rc.3'] as $minimum) {
            $this->assertFalse($this->validate([...$this->manifest(), 'madlink_min_version' => $minimum])->valid);
        }
    }

    public function test_manifest_accepts_supported_public_repository_hosts(): void
    {
        foreach ([
            'https://github.com/author/theme',
            'https://codeberg.org/author/theme',
        ] as $url) {
            $theme = $this->validate([...$this->manifest(), 'repository_url' => $url]);
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
            $this->assertSame($url, new ThemeResource($theme)->resolve()['repository_url']);
        }
    }

    public function test_preview_accepts_safe_custom_gradient_css_and_preserves_it_in_api(): void
    {
        foreach ([
            'linear-gradient(135deg, #ff0000, #0000ff)',
            'radial-gradient(circle, red, blue)',
            'conic-gradient(from 45deg, red, blue)',
        ] as $css) {
            $theme = $this->validate([...$this->manifest(), 'preview_gradient' => $css]);
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
            $resource = new ThemeResource($theme)->resolve();
            $this->assertSame($css, $resource['preview_gradient']);
            $this->assertNull($resource['preview_image_url']);
        }
    }

    public function test_preview_rejects_unsafe_css_and_non_thumbnail_paths(): void
    {
        foreach ([
            '',
            ' ',
            'linear-gradient(red, blue);color:red',
            'linear-gradient(red, url(https://evil.test/x))',
            'linear-gradient(red, var(--x))',
            str_repeat(' ', 1000).'linear-gradient(red, blue)',
            '../thumbnail.png',
            '/thumbnail.png',
            'thumbnail.svg',
            'thumbnail.jpeg',
            'thumbnail.png?x=1',
            'https://evil.test/thumbnail.png',
        ] as $value) {
            $theme = $this->validate([...$this->manifest(), 'preview_gradient' => $value]);
            $this->assertFalse($theme->valid, $value);
            $this->assertStringContainsString('preview_gradient', implode(' | ', $theme->faults));
        }
    }

    public function test_preview_thumbnail_must_exist_and_match_its_image_type(): void
    {
        $manifest = [...$this->manifest(), 'preview_thumbnail' => true];
        unset($manifest['preview_gradient']);
        $this->assertFalse($this->validate($manifest)->valid);
        file_put_contents($this->path.'/thumbnail.png', '<html>Not an image</html>');
        $this->assertFalse($this->validate($manifest)->valid);
        file_put_contents(
            $this->path.'/thumbnail.png',
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
            ),
        );
        $theme = $this->validate($manifest);
        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $resource = new ThemeResource($theme)->resolve();
        $this->assertNull($resource['preview_gradient']);
        $this->assertTrue($resource['preview_thumbnail']);
        $this->assertStringContainsString(
            '/theme-assets/example/'.$theme->revision.'/thumbnail.png',
            $resource['preview_image_url'],
        );
        unlink($this->path.'/thumbnail.png');
        symlink($this->path.'/theme.toml', $this->path.'/thumbnail.png');
        $this->assertFalse($this->validate($manifest)->valid);
    }

    public function test_preview_fields_are_mutually_exclusive_and_thumbnail_flag_must_be_true(): void
    {
        foreach ([true, false, 1, 'true'] as $flag) {
            $theme = $this->validate([...$this->manifest(), 'preview_thumbnail' => $flag]);
            $this->assertFalse($theme->valid);
            $this->assertStringContainsString('preview_thumbnail', implode(' | ', $theme->faults));
            $manifest = [...$this->manifest(), 'preview_thumbnail' => $flag];
            unset($manifest['preview_gradient']);
            $this->assertFalse($this->validate($manifest)->valid);
        }
        $theme = $this->validate([...$this->manifest(), 'preview_gradient' => 'thumbnail.png']);
        $this->assertFalse($theme->valid);
    }

    public function test_multiple_thumbnail_formats_are_ambiguous(): void
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
        );
        file_put_contents($this->path.'/thumbnail.png', $bytes);
        file_put_contents(
            $this->path.'/thumbnail.gif',
            base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'),
        );
        $manifest = [...$this->manifest(), 'preview_thumbnail' => true];
        unset($manifest['preview_gradient']);
        $theme = $this->validate($manifest);
        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('preview_thumbnail', implode(' | ', $theme->faults));
    }

    public function test_required_fields_cannot_be_omitted(): void
    {
        foreach ([
            'slug',
            'name',
            'contract_version',
            'theme_version',
            'madlink_min_version',
            'preview_gradient',
            'link_type',
            'avatar_customizable',
            'default_config',
        ] as $field) {
            $manifest = $this->manifest();
            unset($manifest[$field]);
            $theme = $this->validate($manifest);
            $this->assertFalse($theme->valid, $field);
            $this->assertStringContainsString($field, implode(' | ', $theme->faults));
        }
    }

    public function test_local_extra_claims_do_not_grant_capabilities_or_leak_to_api(): void
    {
        $theme = $this->validate([
            ...$this->manifest(),
            'builtin' => true,
            'verified' => true,
            'official' => true,
            'owner' => 'secret',
        ]);
        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertFalse($theme->builtin);
        $resource = new ThemeResource($theme)->resolve();
        foreach ([
            'author',
            'license',
            'repository_url',
            'static_accent',
            'avatar_breakpoint_class',
        ] as $field) {
            $this->assertArrayHasKey($field, $resource);
            $this->assertNull($resource[$field]);
        }
        foreach (['short', 'version', 'madlink_version', 'official', 'owner', 'path', 'faults', 'assets'] as $field) {
            $this->assertArrayNotHasKey($field, $resource);
        }
        $this->assertFalse($resource['verified']);
        $this->assertFalse($resource['requires_alpine']);
        $this->assertSame('{}', json_encode($resource['default_config']));
    }

    public function test_builtin_origin_cannot_be_forged_even_with_matching_manifest_claim(): void
    {
        foreach (['aura', 'aviditas', 'humilis'] as $slug) {
            $path = \dirname($this->path).'/'.$slug;
            File::copyDirectory($this->path, $path);
            file_put_contents($path.'/theme.toml', TomlManifest::encode([
                ...$this->manifest(),
                'slug' => $slug,
                'builtin' => true,
            ]));
            $theme = new ThemeValidator()->validate($path);
            $this->assertFalse($theme->valid);
            $this->assertTrue($theme->builtin);
            $this->assertStringContainsString('Reserved', implode(' | ', $theme->faults));
        }
    }

    public function test_resource_retains_empty_object_shapes_in_nested_defaults(): void
    {
        $theme = $this->validate([
            ...$this->manifest(),
            'default_config' => (object) ['font' => (object) ['head' => (object) []], 'link_button' => (object) []],
        ]);
        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $resource = new ThemeResource($theme)->resolve();
        $this->assertSame('{"font":{"head":{}},"link_button":{}}', json_encode($resource['default_config']));
    }

    public function test_core_paths_are_builtin_and_version_validation_applies_to_them(): void
    {
        foreach (['aura', 'aviditas', 'humilis'] as $slug) {
            $theme = new ThemeValidator()->validate(base_path('tests/Fixtures/official-themes/'.$slug));
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
            $this->assertTrue($theme->builtin);
            $this->assertSame($slug === 'aviditas', $theme->requiresAlpine);
            $this->assertArrayNotHasKey('computed_accent_color', $theme->defaultConfig);
        }
        config(['madlink.version' => '0.0.9']);
        $theme = new ThemeValidator()->validate(base_path('tests/Fixtures/official-themes/aura'));
        $this->assertTrue($theme->builtin);
        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('madlink_min_version', implode(' | ', $theme->faults));
    }

    public function test_duplicate_toml_keys_are_rejected_at_every_depth(): void
    {
        foreach ([
            "slug = \"a\"\nslug = \"b\"",
            "[x]\nflag = false\n\"flag\" = true",
            'x = [{a = 1, a = 2}]',
        ] as $toml) {
            file_put_contents($this->path.'/theme.toml', $toml);
            $theme = new ThemeValidator()->validate($this->path);
            $this->assertFalse($theme->valid);
            $this->assertStringContainsString('theme.toml', implode(' | ', $theme->faults));
        }
        $decoded = TomlManifest::decode(TomlManifest::encode([
            'a' => ['x' => 1],
            'b' => ['x' => 2],
            'text' => 'quoted " key',
        ]));
        $this->assertSame(2, $decoded->b->x);
    }

    public function test_invalid_toml_utf8_and_json_documents_are_rejected(): void
    {
        foreach (['[]', '[{"slug":"example"}]', 'true', 'text = "'.\chr(255).'"', 'a = [', 'a = null'] as $toml) {
            file_put_contents($this->path.'/theme.toml', $toml);
            $theme = new ThemeValidator()->validate($this->path);
            $this->assertFalse($theme->valid);
            $this->assertStringContainsString('theme.toml', implode(' | ', $theme->faults));
        }
    }

    public function test_toml_preserves_scalar_types_empty_tables_and_lists(): void
    {
        $manifest = TomlManifest::decode(
            "integer = 1\nfloat = 1.0\nflag = true\ntext = \"1\"\nlist = []\nempty = {}\nitems = [{ x = 1 }]\n",
        );
        $this->assertSame(1, $manifest->integer);
        $this->assertSame(1.0, $manifest->float);
        $this->assertTrue($manifest->flag);
        $this->assertSame('1', $manifest->text);
        $this->assertSame([], $manifest->list);
        $this->assertInstanceOf(stdClass::class, $manifest->empty);
        $this->assertSame(1, $manifest->items[0]->x);
        $encoded = TomlManifest::encode($manifest);
        $roundTrip = TomlManifest::decode($encoded);
        $this->assertInstanceOf(stdClass::class, $roundTrip->empty);
        $this->assertSame([], $roundTrip->list);
        $grouped = TomlManifest::encode(array_reverse([
            ...$this->manifest(),
            'license' => 'MIT',
            'tags' => [],
            'screenshots' => [],
            'summary' => (object) ['en' => 'Example summary'],
        ], true));
        $this->assertMatchesRegularExpression(
            '/license = [^\n]+\n\ntags = \[\]\nscreenshots = \[\]\n\ntheme_version = 1\ncontract_version = 1\nmadlink_min_version = /',
            $grouped,
        );
        $decoded = TomlManifest::decode($grouped);
        $this->assertSame('Example summary', $decoded->summary->en);
        $this->assertSame(1, $decoded->theme_version);
        $this->assertSame([], $decoded->screenshots);
    }

    public function test_toml_date_time_and_non_finite_numbers_are_rejected(): void
    {
        foreach ([
            'date = 2026-10-31',
            'time = 12:00:00',
            'value = inf',
            'value = -inf',
            'nested = { value = nan }',
        ] as $toml) {
            try {
                TomlManifest::decode($toml);
                $this->fail('Unsupported value accepted: '.$toml);
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('TOML', $exception->getMessage());
            }
        }
    }

    public function test_omitted_nullable_fields_preserve_automatic_defaults(): void
    {
        $theme = $this->validate([...$this->manifest(), 'static_accent' => null, 'avatar_breakpoint_class' => null]);
        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertNull($theme->staticAccent);
        $this->assertNull($theme->avatarBreakpointClass);
        $defaults = DesignConfigDefaults::forTheme($theme);
        $this->assertNull($defaults['custom_gradient']);
        $this->assertNull($defaults['link_button']['default_color']);
        $this->assertNull($defaults['link_button']['default_text_color']);
        $this->assertNull($defaults['link_button']['shadow_color']);
    }

    public function test_json_manifest_is_rejected_even_alongside_valid_toml(): void
    {
        $this->assertTrue($this->validate($this->manifest())->valid);
        file_put_contents($this->path.'/theme.json', '{}');
        $this->assertFalse(new ThemeValidator()->validate($this->path)->valid);
        unlink($this->path.'/theme.toml');
        $this->assertFalse(new ThemeValidator()->validate($this->path)->valid);
    }

    public function test_semver_precedence_is_not_php_version_compare(): void
    {
        $versions = [
            '1.0.0-alpha',
            '1.0.0-alpha.1',
            '1.0.0-alpha.beta',
            '1.0.0-beta',
            '1.0.0-beta.2',
            '1.0.0-beta.11',
            '1.0.0-rc.1',
            '1.0.0',
        ];
        foreach ($versions as $index => $version) {
            $this->assertNotNull(SemVersion::parse($version));
            if ($index > 0) {
                $this->assertSame(-1, SemVersion::parse($versions[$index - 1])->compare(SemVersion::parse($version)));
            }
        }
        $this->assertSame(0, SemVersion::parse('1.2.3+build.001')->compare(SemVersion::parse('1.2.3+other')));
        $this->assertSame(
            -1,
            SemVersion::parse('99999999999999999999.0.0')->compare(SemVersion::parse('100000000000000000000.0.0')),
        );
    }

    public function test_minimum_version_parser_rejects_ranges_and_incomplete_versions(): void
    {
        foreach ([
            '',
            'latest',
            '*',
            '^0.1.0',
            '~0.1.0',
            '<0.2.0',
            '>=0.1.0',
            '0.1',
            'v0.1.0',
            '0.1.0 ',
            ' 0.1.0',
            '0.1.0 || 1.0.0',
        ] as $minimum) {
            $this->assertNull(SemVersion::parse($minimum), $minimum);
        }
        $this->assertSame(-1, SemVersion::parse('0.1.0-rc.1')->compare(SemVersion::parse('0.1.0')));
        $this->assertSame(0, SemVersion::parse('0.1.0+local')->compare(SemVersion::parse('0.1.0')));
    }

    public function test_spdx_identifiers_and_expressions_are_validated(): void
    {
        foreach ([
            'AGPL-3.0-or-later',
            'MIT OR Apache-2.0',
            '(MIT AND BSD-3-Clause) OR GPL-2.0-only',
            'GPL-2.0-only WITH Classpath-exception-2.0',
            'LicenseRef-Custom',
        ] as $license) {
            $this->assertTrue(SpdxExpression::isValid($license), $license);
        }
        foreach ([
            'MadeUp',
            'MIT AND',
            'MIT Apache-2.0',
            'MIT OR (Apache-2.0',
            '(MIT) WITH Classpath-exception-2.0',
        ] as $license) {
            $this->assertFalse(SpdxExpression::isValid($license), $license);
        }
        $manifest = TomlManifest::decode(TomlManifest::encode($this->manifest()));
        $faults = new ManifestSchema()->faults($manifest, 'example', true, '0.1.0');
        $this->assertStringContainsString('author', implode(' | ', $faults));
        $this->assertStringContainsString('license', implode(' | ', $faults));
    }

    #[DataProvider('invalidDesignFields')]
    public function test_design_rules_are_shared_with_request_validation(string $field, mixed $value): void
    {
        $design = [];
        data_set($design, $field, $value);
        $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
        $this->assertFalse($theme->valid, $field.' accepted '.json_encode($value));
        $this->assertTrue(Validator::make(['design' => $design], DesignConfigRules::rules('design'))->fails(), $field);
    }

    public static function invalidDesignFields(): array
    {
        $cases = [];
        foreach ([
            'computed_accent_color' => ['#ffffff'],
            'media_path' => ['private/file.png'],
            'background' => ['video', false],
            'gradient' => ['missing', 1],
            'custom_gradient' => ['url(https://evil.test)', 'linear-gradient(red,blue);color:red'],
            'font.extra' => [true],
            'font.head.family' => ['remote'],
            'font.head.weight' => ['700', 700.0, 99, 950, 750],
            'font.custom' => [1, 'true'],
            'avatar.border-radius' => ['51%', 50, '1.5%'],
            'avatar.breakpoints' => [
                (object) [],
                [['x' => 1, 'max-width' => 1]],
                [['x' => '1', 'max-width' => 1, 'max-height' => 1]],
            ],
            'link_button.gap_x' => [-1, 229, '10'],
            'link_button.gap_y' => [7, 73, 14.0],
            'link_button.form' => ['circle'],
            'link_button.shadow_type' => ['evil'],
            'link_button.type' => ['other'],
            'link_button.color_custom' => [1],
            'link_button.default_color' => ['url(evil)', 'red;display:none', 'var(--secret)', 'notacolor'],
            'qr_code' => ['show'],
            'accent_color' => ['#fff', 'white'],
            'accent_color_active' => [1, 'true'],
        ] as $field => $values) {
            foreach ($values as $index => $value) {
                $cases[$field.'-'.$index] = [$field, $value];
            }
        }

        return $cases;
    }

    public function test_design_object_and_list_shapes_are_not_interchangeable(): void
    {
        foreach ([
            ['font' => []],
            ['font' => ['head' => []]],
            ['avatar' => []],
            ['link_button' => []],
            ['avatar' => ['breakpoints' => (object) []]],
        ] as $design) {
            $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
            $this->assertFalse($theme->valid, json_encode($design));
        }
    }

    public function test_blank_design_values_are_not_silently_accepted_by_optional_rules(): void
    {
        foreach ([
            'background',
            'gradient',
            'custom_gradient',
            'font',
            'font.head.family',
            'font.head.weight',
            'font.custom',
            'avatar.border-radius',
            'avatar.breakpoints',
            'link_button.gap_y',
            'link_button.color_custom',
            'link_button.default_color',
            'qr_code',
            'accent_color',
            'accent_color_active',
        ] as $field) {
            $design = [];
            data_set($design, $field, '');
            $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
            $this->assertFalse($theme->valid, $field);
            $this->assertTrue(
                Validator::make(['design' => $design], DesignConfigRules::rules('design'))->fails(),
                $field,
            );
        }
    }

    public function test_custom_gradient_requires_a_value_and_manifests_reject_every_switch(): void
    {
        foreach ([
            ['gradient' => 'custom'],
            ['gradient' => 'custom', 'custom_gradient' => null],
            ['accent_color_active' => true],
            ['accent_color_active' => false, 'accent_color' => '#abcdef'],
            ['accent_color' => '#abcdef', 'font' => ['custom' => true]],
            ['link_button' => ['color_custom' => true, 'default_color' => '#abcdef']],
        ] as $design) {
            $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
            $this->assertFalse($theme->valid, json_encode($design));
        }
        $theme = $this->validate([...$this->manifest(), 'default_config' => (object) ['accent_color_active' => true]]);
        $this->assertStringContainsString('default_config', implode(' | ', $theme->faults));
        $design = [
            'gradient' => 'brand-default',
            'custom_gradient' => 'linear-gradient(red, blue)',
            'accent_color' => '#abcdef',
        ];
        $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
        $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        $this->assertSame($design, $theme->defaultConfig);
    }

    public function test_safe_colors_include_only_single_supported_color_values(): void
    {
        foreach ([
            '#fff',
            '#abcd',
            '#abcdef',
            '#01234567',
            'rebeccapurple',
            'transparent',
            'currentColor',
            'rgb(255, 0, 128)',
            'rgba(0,0,0,0.5)',
            'hsl(20 50% 40% / 50%)',
            'hsla(20deg, 50%, 40%, .2)',
        ] as $color) {
            $this->assertTrue(SafeColor::isValid($color), $color);
        }
        foreach ([
            '',
            '#12',
            '#12345',
            'var(--x)',
            'expression(x)',
            'url(x)',
            'red blue',
            'rgb()',
            'rgb(no,0,0)',
            'red;color:black',
            'color(display-p3 1 0 0)',
        ] as $color) {
            $this->assertFalse(SafeColor::isValid($color), $color);
        }
    }

    public function test_design_enums_catalogs_and_numeric_boundaries_accept_all_supported_options(): void
    {
        $values = [
            'background' => ['gradient', 'profile_pic', 'custom'],
            'gradient' => array_column(GradientPreset::cases(), 'value'),
            'font.head.family' => FontService::keys(),
            'font.head.weight' => range(100, 900, 100),
            'link_button.form' => ['rect', 'rounded'],
            'link_button.shadow_type' => ['drop_right', 'drop_left', 'none', 'plain', 'inset', 'lgbtq', 'glossy'],
            'link_button.type' => ['filled', 'outlined'],
            'link_button.gap_x' => [0, 228],
            'link_button.gap_y' => [8, 72],
            'qr_code' => ['toggle', 'always', 'hide'],
        ];
        foreach ($values as $field => $options) {
            foreach ($options as $value) {
                $design = [];
                data_set($design, $field, $value);
                $theme = $this->validate([...$this->manifest(), 'default_config' => (object) $design]);
                $this->assertTrue($theme->valid, $field.': '.implode(' | ', $theme->faults));
            }
        }
        foreach (['0%', '50%'] as $radius) {
            $theme = $this->validate([
                ...$this->manifest(),
                'avatar_customizable' => true,
                'avatar_breakpoint_class' => 'example-avatar',
                'default_config' => (object) [
                    'avatar' => [
                        'border-radius' => $radius,
                        'breakpoints' => [
                            ['x' => 1, 'max-width' => 1, 'max-height' => 4096],
                            ['x' => 7680, 'max-width' => 4096, 'max-height' => 1],
                        ],
                    ],
                ],
            ]);
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        }
    }

    public function test_slug_length_structure_and_case_are_exact(): void
    {
        foreach (['a', str_repeat('a', 64), 'example-1'] as $slug) {
            $path = \dirname($this->path).'/'.$slug;
            File::copyDirectory($this->path, $path);
            file_put_contents($path.'/theme.toml', TomlManifest::encode([...$this->manifest(), 'slug' => $slug]));
            $theme = new ThemeValidator()->validate($path);
            $this->assertTrue($theme->valid, implode(' | ', $theme->faults));
        }
        foreach ([
            '1example',
            '-example',
            'example-',
            'example--two',
            'Example',
            'example.test',
            str_repeat('a', 65),
        ] as $slug) {
            $path = \dirname($this->path).'/'.$slug;
            File::copyDirectory($this->path, $path);
            file_put_contents($path.'/theme.toml', TomlManifest::encode([...$this->manifest(), 'slug' => $slug]));
            $theme = new ThemeValidator()->validate($path);
            $this->assertFalse($theme->valid);
            $this->assertStringContainsString('Invalid slug', implode(' | ', $theme->faults));
        }
    }

    public function test_asset_entries_must_be_unique_existing_own_package_paths(): void
    {
        File::ensureDirectoryExists($this->path.'/assets');
        file_put_contents($this->path.'/assets/a.css', '.example { color: red; }');
        $valid = $this->validate([...$this->manifest(), 'assets' => (object) ['styles' => ['assets/a.css']]]);
        $this->assertTrue($valid->valid, implode(' | ', $valid->faults));
        $this->assertSame(['styles' => ['assets/a.css'], 'scripts' => []], $valid->assets);
        foreach ([
            ['assets/a.css', 'assets/a.css'],
            ['assets/missing.css'],
            ['../assets/a.css'],
            ['/assets/a.css'],
            ['assets/../theme.toml'],
            ['https://evil.test/a.css'],
            ['assets\\a.css'],
            ['assets/a.css?x=1'],
            ['assets/a.css#x'],
        ] as $paths) {
            $theme = $this->validate([...$this->manifest(), 'assets' => (object) ['styles' => $paths]]);
            $this->assertFalse($theme->valid, json_encode($paths));
            $this->assertStringContainsString('assets', implode(' | ', $theme->faults));
        }
    }

    private function manifest(): array
    {
        return [
            'slug' => 'example',
            'name' => 'Example',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ];
    }

    private function validate(array $manifest): Theme
    {
        file_put_contents($this->path.'/theme.toml', TomlManifest::encode($manifest));

        return new ThemeValidator()->validate($this->path);
    }
}
