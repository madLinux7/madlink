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
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ThemeDefaultsResetTest extends TestCase
{
    use RefreshDatabase;

    private string $themeRoot;

    #[Override]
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

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->themeRoot);

        parent::tearDown();
    }

    public function test_gap_switches_toggle_independently_render_core_values_when_off_and_preserve_saved_values(): void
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
        $this->assertSame(0, $design['link_button']['gap_x']);
        $this->assertSame(40, $design['link_button']['gap_y']);

        $button['gap_x_custom'] = true;
        $button['gap_y_custom'] = false;
        $this->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => $button]])->assertOk();
        $design = $factory->design($page->refresh(), $theme);
        $this->assertSame(30, $design['link_button']['gap_x']);
        $this->assertSame(14, $design['link_button']['gap_y']);

        $this
            ->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => ['gap_x_custom' => 'true']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_config.link_button.gap_x_custom');
    }

    public function test_switched_off_shadow_is_none_on_every_theme_and_keeps_the_custom_shadow(): void
    {
        $page = Page::factory()->create(['theme' => 'reset-fixture']);
        foreach (['drop_right', 'drop_left', 'none'] as $default) {
            $this->writeDefaults(['link_button' => ['shadow_type' => $default]]);
            app(ThemeRegistry::class)->scan();
            $theme = app(ThemeRegistry::class)->get('reset-fixture');
            foreach (['none', 'glossy'] as $custom) {
                foreach ([true, false] as $switchedOff) {
                    $this->putJson('/api/v1/pages/'.$page->slug, [
                        'theme_config' => ['link_button' => [
                            'shadow_type' => $custom,
                            'shadow_custom' => ! $switchedOff,
                        ]],
                    ])->assertOk();
                    $page->refresh();
                    $this->assertSame($custom, $page->theme_config['link_button']['shadow_type']);
                    $design = app(DisplayDataFactory::class)->design($page, $theme);
                    $this->assertSame($switchedOff ? 'none' : $custom, $design['link_button']['shadow_type']);
                }
            }
        }
        $this
            ->putJson('/api/v1/pages/'.$page->slug, ['theme_config' => ['link_button' => ['shadow_custom' => 'true']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_config.link_button.shadow_custom');
    }

    public function test_empty_author_defaults_switch_everything_off_except_the_avatar(): void
    {
        $response = $this->getJson('/api/v1/themes')->assertOk();

        $this->assertSame('{}', json_encode(json_decode($response->getContent())->data[0]->default_config));
        $this->assertSame([
            'background' => 'gradient',
            'gradient' => 'brand-default',
            'custom_gradient' => null,
            'qr_code' => 'toggle',
            'accent_color_active' => false,
            'font' => ['custom' => false],
            'avatar' => ['custom' => true, 'border-radius' => '50%', 'breakpoints' => []],
            'link_button' => [
                'form' => 'rounded',
                'type' => 'filled',
                'gap_x_custom' => false,
                'gap_y_custom' => false,
                'shadow_custom' => false,
                'color_custom' => false,
                'text_color_custom' => false,
                'shadow_color_custom' => false,
            ],
        ], $response->json('data.0.reset_config'));
    }

    public function test_supplied_author_values_turn_their_switches_on_without_expanding_raw_metadata(): void
    {
        $this->writeDefaults([
            'accent_color' => '#123456',
            'font' => ['head' => ['family' => 'inter'], 'body' => []],
            'link_button' => ['gap_y' => 24, 'shadow_type' => 'glossy'],
            'avatar' => ['border-radius' => '12%', 'breakpoints' => []],
        ], true);

        $response = $this->getJson('/api/v1/themes')->assertOk();
        $raw = json_decode($response->getContent())->data[0]->default_config;
        $this->assertSame('{}', json_encode($raw->font->body));
        $this->assertFalse(property_exists($raw->font, 'custom'));
        $this->assertFalse(property_exists($raw->font->head, 'weight'));
        $this->assertFalse(property_exists($raw->link_button, 'form'));
        $this->assertFalse(property_exists($raw, 'accent_color_active'));
        $response
            ->assertJsonPath('data.0.reset_config.accent_color_active', true)
            ->assertJsonPath('data.0.reset_config.accent_color', '#123456')
            ->assertJsonPath('data.0.reset_config.font', [
                'custom' => true,
                'head' => ['family' => 'inter', 'weight' => 700],
                'body' => ['family' => 'geist', 'weight' => 500],
            ])
            ->assertJsonPath('data.0.reset_config.link_button.gap_y_custom', true)
            ->assertJsonPath('data.0.reset_config.link_button.gap_y', 24)
            ->assertJsonPath('data.0.reset_config.link_button.shadow_custom', true)
            ->assertJsonPath('data.0.reset_config.link_button.shadow_type', 'glossy')
            ->assertJsonPath('data.0.reset_config.link_button.gap_x_custom', false)
            ->assertJsonPath('data.0.reset_config.link_button.form', 'rounded')
            ->assertJsonPath('data.0.reset_config.avatar', ['custom' => true, 'border-radius' => '12%', 'breakpoints' => []]);
        $this->assertArrayNotHasKey('gap_x', $response->json('data.0.reset_config.link_button'));
    }

    public function test_a_manifest_with_only_one_font_channel_still_turns_the_font_switch_on(): void
    {
        $this->writeDefaults(['font' => ['head' => ['family' => 'inter', 'weight' => 600]]]);

        $this->getJson('/api/v1/themes')->assertOk()->assertJsonPath('data.0.reset_config.font', [
            'custom' => true,
            'head' => ['family' => 'inter', 'weight' => 600],
            'body' => ['family' => 'geist', 'weight' => 500],
        ]);
    }

    /** @param array<string, mixed> $defaults */
    #[DataProvider('themeDefaults')]
    public function test_saved_reset_merges_the_standard_values_keeps_custom_values_and_increments_only_the_design_revision(
        array $defaults,
        bool $avatarCustomizable,
    ): void {
        $this->writeDefaults($defaults, $avatarCustomizable);
        $page = $this->customizedPage();
        $reset = $this->getJson('/api/v1/themes')->assertOk()->json('data.0.reset_config');

        $expected = array_replace_recursive($page->theme_config, $reset);
        $expected['avatar']['breakpoints'] = $reset['avatar']['breakpoints'];
        $this
            ->postJson("/api/v1/pages/{$page->slug}/theme/reset", ['theme' => 'reset-fixture'])
            ->assertOk()
            ->assertJsonPath('data.theme_config', $expected)
            ->assertJsonPath('data.revisions.design', 1)
            ->assertJsonPath('data.revisions.profile', 0);

        $page->refresh();
        $this->assertSame($expected, $page->theme_config);
        $suppliesColor = \array_key_exists('default_color', $defaults['link_button'] ?? []);
        $this->assertSame($suppliesColor, $page->theme_config['link_button']['color_custom']);
        $this->assertSame($suppliesColor ? 'red' : '#ff0000', $page->theme_config['link_button']['default_color']);
        $this->assertSame('inset', $page->theme_config['link_button']['shadow_type']);
        $this->assertFalse($page->theme_config['link_button']['shadow_custom']);
        $this->assertSame('Keep title', $page->title);
        $this->assertSame('main { color: red; }', $page->custom_css);
        $this->assertNull($page->background_path);
    }

    /** @param array<string, mixed> $defaults */
    #[DataProvider('themeDefaults')]
    public function test_reset_payload_previews_without_writes_then_saves_through_revision_checks(
        array $defaults,
        bool $avatarCustomizable,
    ): void {
        $this->writeDefaults($defaults, $avatarCustomizable);
        $page = $this->customizedPage();
        $original = $page->refresh()->getAttributes();
        $reset = $this->getJson('/api/v1/themes')->assertOk()->json('data.0.reset_config');
        $display = $this->expectedDisplay($defaults, $avatarCustomizable);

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
        $this->assertSame(
            \array_key_exists('default_color', $defaults['link_button'] ?? []) ? 'red' : '#ff0000',
            $saved?->theme_config['link_button']['default_color'],
        );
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

    public function test_switching_the_theme_changes_no_design_value(): void
    {
        $this->writeTheme('other-fixture', [
            'gradient' => 'pure-dark',
            'accent_color' => '#123456',
            'font' => ['head' => ['family' => 'inter']],
            'link_button' => ['gap_y' => 42, 'shadow_type' => 'glossy'],
        ]);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->themeRoot.'/pages/themes'));
        $page = $this->customizedPage();
        $saved = $page->refresh()->theme_config;
        $expected = app(DisplayDataFactory::class)->design($page, app(ThemeRegistry::class)->get('reset-fixture'));

        $preview = $this->postJson("/api/v1/pages/{$page->slug}/preview/render", [
            'revision' => 1,
            'page' => ['theme' => 'other-fixture'],
        ])->assertOk();
        $this->assertStringContainsString(e(json_encode($expected, JSON_THROW_ON_ERROR)), $preview->json('data.html'));

        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", [
                'revisions' => ['design' => 0],
                'design' => ['theme' => 'other-fixture'],
            ])
            ->assertOk();
        $this->assertSame('other-fixture', $page->fresh()?->theme);
        $this->assertSame($saved, $page->fresh()?->theme_config);
    }

    public function test_missing_values_render_core_values_regardless_of_author_defaults(): void
    {
        $this->writeDefaults(['gradient' => 'pure-dark', 'qr_code' => 'hide', 'link_button' => ['gap_y' => 42]]);
        $page = Page::factory()->create(['theme' => 'reset-fixture', 'theme_config' => []]);
        $design = app(DisplayDataFactory::class)->design($page, app(ThemeRegistry::class)->get('reset-fixture'));
        $this->assertSame('brand-default', $design['gradient']);
        $this->assertSame('toggle', $design['qr_code']);
        $this->assertSame(14, $design['link_button']['gap_y']);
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
            'custom values including an accent' => [
                [
                    'gradient' => 'custom',
                    'custom_gradient' => 'linear-gradient(90deg, black, white)',
                    'accent_color' => '#123456',
                    'font' => ['body' => ['family' => 'habibi']],
                    'avatar' => ['border-radius' => '10%', 'breakpoints' => []],
                    'link_button' => ['default_color' => 'red'],
                ],
                true,
            ],
        ];
    }

    /**
     * Core values everywhere, the author's values where supplied, and the page's saved accent kept
     * but switched off when the author supplies none.
     *
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function expectedDisplay(array $defaults, bool $avatarCustomizable): array
    {
        $display = array_replace_recursive([
            'background' => 'gradient',
            'gradient' => 'brand-default',
            'custom_gradient' => null,
            'font' => [
                'head' => ['family' => 'geist', 'weight' => 700],
                'body' => ['family' => 'geist', 'weight' => 500],
            ],
            'avatar' => ['border-radius' => '50%', 'breakpoints' => []],
            'link_button' => [
                'gap_x' => 0,
                'gap_y' => 14,
                'form' => 'rounded',
                'shadow_type' => 'none',
                'type' => 'filled',
                'default_color' => null,
                'default_text_color' => null,
                'shadow_color' => null,
            ],
            'qr_code' => 'toggle',
            'accent_color' => '#abcdef',
            'accent_color_active' => false,
        ], $defaults);
        $display['accent_color_active'] = \array_key_exists('accent_color', $defaults);
        if (! $avatarCustomizable) {
            $display['avatar'] = null;
        }

        return $display;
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
        $this->writeTheme('reset-fixture', $defaults, $avatarCustomizable);
    }

    /** @param array<string, mixed> $defaults */
    private function writeTheme(string $slug, array $defaults, bool $avatarCustomizable = false): void
    {
        $dir = $this->themeRoot.'/pages/themes/'.$slug;
        if (! File::exists($dir.'/theme.blade.php')) {
            File::copyDirectory($this->themeRoot.'/pages/themes/reset-fixture', $dir);
        }
        File::put($dir.'/theme.toml', TomlManifest::encode([
            'slug' => $slug,
            'name' => Str::headline($slug),
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => $avatarCustomizable,
            'avatar_breakpoint_class' => $avatarCustomizable ? $slug.'-avatar' : null,
            'default_config' => DesignConfigRules::toObject($defaults),
        ]));
    }
}
