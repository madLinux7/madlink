<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Theming\Manifest\DesignConfigRules;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ThemeDefaultsResetTest extends TestCase
{
    use RefreshDatabase;

    private string $themeRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->themeRoot = storage_path('framework/testing/theme-reset-'.Str::ulid());
        File::ensureDirectoryExists($this->themeRoot.'/pages/themes/reset-fixture');
        View::getFinder()->prependLocation($this->themeRoot);
        File::put(
            $this->themeRoot.'/pages/themes/reset-fixture/theme.blade.php',
            '<main>{{ json_encode($page->theme_config, JSON_THROW_ON_ERROR) }}</main>',
        );
        File::put($this->themeRoot.'/pages/themes/reset-fixture/css.blade.php', '');
        $this->writeDefaults([]);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->themeRoot.'/pages/themes'));
        $this->actingAs(User::factory()->superadmin()->create());
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->themeRoot);

        parent::tearDown();
    }

    public function test_gap_defaults_toggle_independently_and_preserve_saved_custom_values(): void
    {
        $this->writeDefaults(['link_button' => ['gap_x' => 12, 'gap_y' => 24]]);
        $page = Page::factory()->create(['theme' => 'reset-fixture']);
        $button = ['gap_x' => 30, 'gap_y' => 40, 'gap_x_custom' => false, 'gap_y_custom' => true];
        $this->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => $button]])->assertOk();
        $page->refresh();
        $this->assertSame(30, $page->theme_config['link_button']['gap_x']);
        $theme = app(ThemeRegistry::class)->get('reset-fixture');
        $factory = app(DisplayDataFactory::class);
        $design = $factory->design($page, $theme);
        $this->assertSame(12, $design['link_button']['gap_x']);
        $this->assertSame(40, $design['link_button']['gap_y']);

        $button['gap_x_custom'] = true;
        $button['gap_y_custom'] = false;
        $this->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => $button]])->assertOk();
        $design = $factory->design($page->refresh(), $theme);
        $this->assertSame(30, $design['link_button']['gap_x']);
        $this->assertSame(24, $design['link_button']['gap_y']);

        $this
            ->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => ['gap_x_custom' => 'true']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_config.link_button.gap_x_custom');
    }

    public function test_shadow_defaults_preserve_custom_shadow_including_none(): void
    {
        $page = Page::factory()->create(['theme' => 'reset-fixture']);
        foreach (['drop_right', 'drop_left', 'none'] as $default) {
            $this->writeDefaults(['link_button' => ['shadow_type' => $default]]);
            app(ThemeRegistry::class)->scan();
            $theme = app(ThemeRegistry::class)->get('reset-fixture');
            foreach (['none', 'glossy'] as $custom) {
                foreach ([true, false] as $useDefaults) {
                    $this->putJson('/api/v1/pages/'.$page->slug, [
                        'theme_config' => ['link_button' => [
                            'shadow_type' => $custom,
                            'shadow_custom' => ! $useDefaults,
                        ]],
                    ])->assertOk();
                    $page->refresh();
                    $this->assertSame($custom, $page->theme_config['link_button']['shadow_type']);
                    $design = app(DisplayDataFactory::class)->design($page, $theme);
                    $this->assertSame($useDefaults ? $default : $custom, $design['link_button']['shadow_type']);
                }
            }
        }
        $this
            ->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => ['shadow_custom' => 'true']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_config.link_button.shadow_custom');
    }

    public function test_empty_author_defaults_expose_a_complete_reset_without_changing_raw_metadata(): void
    {
        $response = $this->getJson('/api/v1/themes')->assertOk();
        $entry = $response->json('data.0');

        $this->assertSame('{}', json_encode(json_decode($response->getContent())->data[0]->default_config));
        $this->assertArrayHasKey('reset_config', $entry);
        $reset = $entry['reset_config'];
        $this->assertSame('gradient', $reset['background']);
        $this->assertSame('brand-default', $reset['gradient']);
        $this->assertNull($reset['custom_gradient']);
        $this->assertNull($reset['accent_color']);
        $this->assertFalse($reset['accent_color_active']);
        $this->assertSame('toggle', $reset['qr_code']);
        $this->assertSame(
            [
                'custom' => false,
                'head' => ['family' => 'geist', 'weight' => 700],
                'body' => ['family' => 'geist', 'weight' => 500],
            ],
            $reset['font'],
        );
        $this->assertSame(['custom' => false, 'border-radius' => '50%', 'breakpoints' => []], $reset['avatar']);
        $this->assertSame(
            [
                'gap_x_custom' => false,
                'gap_y_custom' => false,
                'shadow_custom' => false,
                'gap_x' => 0,
                'gap_y' => 14,
                'form' => 'rounded',
                'shadow_type' => 'drop_right',
                'type' => 'filled',
                'color_custom' => false,
                'default_color' => null,
                'text_color_custom' => false,
                'default_text_color' => null,
                'shadow_color_custom' => false,
                'shadow_color' => null,
            ],
            $reset['link_button'],
        );
        $this->assertArrayNotHasKey('computed_accent_color', $reset);
    }

    public function test_partial_author_defaults_fill_each_nested_field_without_expanding_raw_metadata(): void
    {
        $this->writeDefaults([
            'font' => ['head' => ['family' => 'inter'], 'body' => []],
            'link_button' => ['gap_y' => 24, 'default_color' => null],
            'avatar' => ['border-radius' => '12%', 'breakpoints' => []],
        ], true);

        $response = $this->getJson('/api/v1/themes')->assertOk();
        $raw = json_decode($response->getContent())->data[0]->default_config;
        $this->assertSame('{}', json_encode($raw->font->body));
        $this->assertFalse(property_exists($raw->font, 'custom'));
        $this->assertFalse(property_exists($raw->font->head, 'weight'));
        $this->assertFalse(property_exists($raw->link_button, 'form'));
        $response
            ->assertJsonPath('data.0.reset_config.font.head', ['family' => 'inter', 'weight' => 700])
            ->assertJsonPath('data.0.reset_config.font.body', ['family' => 'geist', 'weight' => 500])
            ->assertJsonPath('data.0.reset_config.font.custom', false)
            ->assertJsonPath('data.0.reset_config.link_button.gap_y', 24)
            ->assertJsonPath('data.0.reset_config.link_button.form', 'rounded')
            ->assertJsonPath('data.0.reset_config.link_button.default_color', null)
            ->assertJsonPath('data.0.reset_config.avatar.custom', false)
            ->assertJsonPath('data.0.reset_config.avatar.border-radius', '12%')
            ->assertJsonPath('data.0.reset_config.avatar.breakpoints', []);
    }

    /** @param array<string, mixed> $defaults */
    #[DataProvider('themeDefaults')]
    public function test_saved_reset_disables_custom_and_preserves_values_and_increments_only_the_design_revision(
        array $defaults,
        bool $avatarCustomizable,
    ): void {
        $this->writeDefaults($defaults, $avatarCustomizable);
        $page = $this->customizedPage();
        $reset = $this->getJson('/api/v1/themes')->assertOk()->json('data.0.reset_config');

        $expected = [...$page->theme_config, ...$reset];
        $expected['font'] = [...$page->theme_config['font'], 'custom' => false];
        $expected['avatar'] = [...$page->theme_config['avatar'], 'custom' => false];
        $expected['link_button'] = [
            ...$page->theme_config['link_button'],
            'form' => $reset['link_button']['form'],
            'type' => $reset['link_button']['type'],
        ];
        foreach ([
            'gap_x_custom',
            'gap_y_custom',
            'shadow_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $flag) {
            $expected['link_button'][$flag] = false;
        }
        $this
            ->postJson("/api/v1/pages/{$page->slug}/theme/reset", ['theme' => 'reset-fixture'])
            ->assertOk()
            ->assertJsonPath('data.theme_config', $expected)
            ->assertJsonPath('data.revisions.design', 1)
            ->assertJsonPath('data.revisions.profile', 0);

        $page->refresh();
        $this->assertSame($expected, $page->theme_config);
        $this->assertSame('Keep title', $page->title);
        $this->assertSame('main { color: red; }', $page->custom_css);
        $this->assertNull($page->background_path);
    }

    /** @param array<string, mixed> $defaults */
    #[DataProvider('themeDefaults')]
    public function test_complete_reset_payload_previews_without_writes_then_saves_through_revision_checks(
        array $defaults,
        bool $avatarCustomizable,
    ): void {
        $this->writeDefaults($defaults, $avatarCustomizable);
        $page = $this->customizedPage();
        $original = $page->refresh()->getAttributes();
        $reset = $this->getJson('/api/v1/themes')->assertOk()->json('data.0.reset_config');
        $display = [...$reset, 'avatar' => $avatarCustomizable ? $reset['avatar'] : null];
        unset($display['font']['custom']);
        if ($display['avatar'] !== null) {
            unset($display['avatar']['custom']);
        }
        foreach ([
            'gap_x_custom',
            'gap_y_custom',
            'shadow_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $flag) {
            unset($display['link_button'][$flag]);
        }

        $preview = $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 8,
                'page' => ['theme' => 'reset-fixture', 'theme_config' => $reset],
            ])
            ->assertOk()
            ->assertJsonPath('data.revision', 8);
        $this->assertStringContainsString(e(json_encode($display, JSON_THROW_ON_ERROR)), $preview->json('data.html'));
        $this->assertSame($original, $page->fresh()->getAttributes());

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['design' => 0],
                'design' => ['theme' => 'reset-fixture', 'theme_config' => $reset],
            ])
            ->assertOk()
            ->assertJsonPath('data.revisions.design', 1);
        $saved = $page->fresh();
        foreach ($reset as $key => $expected) {
            $this->assertEquals($expected, $saved?->theme_config[$key], $key);
        }
        $this->assertEquals($display, app(DisplayDataFactory::class)->design(
            $saved,
            app(ThemeRegistry::class)->get('reset-fixture'),
        ));

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['design' => 0],
                'design' => ['theme_config' => $reset],
            ])
            ->assertConflict()
            ->assertJsonPath('errors.conflicting_domains', ['design']);
    }

    public function test_sparse_patches_and_metadata_refresh_preserve_existing_overrides(): void
    {
        $page = $this->customizedPage();
        $original = $page->refresh()->getAttributes();
        $this->getJson('/api/v1/themes')->assertOk()->assertJsonPath('data.0.reset_config.gradient', 'brand-default');
        $this->writeDefaults(['gradient' => 'pure-dark', 'qr_code' => 'toggle']);
        $this->getJson('/api/v1/themes')->assertOk()->assertJsonPath('data.0.reset_config.gradient', 'pure-dark');
        $this->assertSame($original, $page->fresh()->getAttributes());

        $expected = $page->theme_config;
        $expected['link_button'] = [
            'gap_x_custom' => true,
            'gap_y_custom' => true,
            'shadow_custom' => true,
            ...$expected['link_button'],
        ];
        $expected['link_button']['gap_y'] = 26;
        unset($expected['computed_accent_color']);
        $expected['avatar'] = null;
        unset($expected['font']['custom']);
        foreach ([
            'gap_x_custom',
            'gap_y_custom',
            'shadow_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $flag) {
            unset($expected['link_button'][$flag]);
        }
        $preview = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
            'page' => ['theme_config' => ['link_button' => ['gap_y' => 26]]],
        ])->assertOk();
        $this->assertStringContainsString(e(json_encode($expected, JSON_THROW_ON_ERROR)), $preview->json('data.html'));
        $this->assertSame($original, $page->fresh()->getAttributes());

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['design' => 0],
                'design' => ['theme_config' => ['link_button' => ['gap_y' => 26]]],
            ])
            ->assertOk();
        $expected = $page->theme_config;
        $expected['link_button']['gap_y'] = 26;
        $this->assertSame($expected, $page->fresh()?->theme_config);
    }

    public function test_rendering_uses_current_author_defaults_for_missing_values(): void
    {
        $this->writeDefaults(['gradient' => 'pure-dark', 'qr_code' => 'hide', 'link_button' => ['gap_y' => 42]]);
        $page = Page::factory()->create(['theme' => 'reset-fixture', 'theme_config' => []]);
        $design = app(DisplayDataFactory::class)->design($page, app(ThemeRegistry::class)->get('reset-fixture'));
        $this->assertSame('pure-dark', $design['gradient']);
        $this->assertSame('hide', $design['qr_code']);
        $this->assertSame(42, $design['link_button']['gap_y']);
        $this->assertSame([], $page->fresh()?->theme_config);
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function themeDefaults(): array
    {
        return [
            'empty' => [[], false],
            'partial' => [
                [
                    'gradient' => 'pure-dark',
                    'qr_code' => 'always',
                    'font' => ['head' => ['family' => 'inter']],
                    'link_button' => ['gap_y' => 24],
                ],
                false,
            ],
            'customizable avatar with empty breakpoints' => [
                [
                    'avatar' => ['border-radius' => '12%', 'breakpoints' => []],
                ],
                true,
            ],
            'active custom defaults and explicit false flags' => [
                [
                    'gradient' => 'custom',
                    'custom_gradient' => 'linear-gradient(90deg, black, white)',
                    'accent_color' => '#123456',
                    'accent_color_active' => true,
                    'font' => ['body' => ['family' => 'habibi']],
                    'avatar' => ['border-radius' => '10%', 'breakpoints' => []],
                    'link_button' => ['default_color' => 'red'],
                ],
                true,
            ],
        ];
    }

    private function customizedPage(): Page
    {
        return Page::factory()->create([
            'theme' => 'reset-fixture',
            'title' => 'Keep title',
            'custom_css' => 'main { color: red; }',
            'theme_config' => [
                'background' => 'gradient',
                'gradient' => 'custom',
                'custom_gradient' => 'linear-gradient(45deg, red, blue)',
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'inter', 'weight' => 900],
                    'body' => ['family' => 'inter', 'weight' => 300],
                ],
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '0%',
                    'breakpoints' => [['x' => 600, 'max-width' => 200, 'max-height' => 200]],
                ],
                'link_button' => [
                    'gap_x_custom' => true,
                    'gap_y_custom' => true,
                    'shadow_custom' => true,
                    'gap_x' => 50,
                    'gap_y' => 40,
                    'form' => 'rect',
                    'shadow_type' => 'inset',
                    'type' => 'outlined',
                    'color_custom' => true,
                    'default_color' => '#ff0000',
                    'text_color_custom' => true,
                    'default_text_color' => '#0000ff',
                    'shadow_color_custom' => true,
                    'shadow_color' => '#00ff00',
                ],
                'qr_code' => 'hide',
                'accent_color' => '#abcdef',
                'accent_color_active' => true,
                'computed_accent_color' => '#ffffff',
            ],
        ]);
    }

    /** @param array<string, mixed> $defaults */
    private function writeDefaults(array $defaults, bool $avatarCustomizable = false): void
    {
        File::put($this->themeRoot.'/pages/themes/reset-fixture/theme.toml', TomlManifest::encode([
            'slug' => 'reset-fixture',
            'name' => 'Reset fixture',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => $avatarCustomizable,
            'avatar_breakpoint_class' => $avatarCustomizable ? 'reset-fixture-avatar' : null,
            'default_config' => DesignConfigRules::toObject($defaults),
        ]));
    }
}
