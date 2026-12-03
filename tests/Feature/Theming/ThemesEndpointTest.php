<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Http\Resources\ThemeDiagnosticResource;
use App\Models\User;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\File;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ThemesEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_themes_endpoint_returns_manifest_shape(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('dashboard')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/themes');

        $response->assertOk();
        $payload = $response->json('data');
        $this->assertTrue(array_is_list($payload), 'Themes API data must be a JSON list.');
        $payload = array_values(array_filter($payload, static fn (array $theme): bool => $theme['builtin']));
        $this->assertCount(3, $payload);

        // Built-in slugs are present.
        $slugs = array_column($payload, 'slug');
        $this->assertEqualsCanonicalizing(['aviditas', 'aura', 'humilis'], $slugs);

        // Every entry carries the new manifest fields.
        foreach ($payload as $entry) {
            $this->assertArrayHasKey('slug', $entry);
            $this->assertArrayHasKey('name', $entry);
            $this->assertArrayHasKey('builtin', $entry);
            $this->assertArrayHasKey('link_type', $entry);
            $this->assertArrayHasKey('avatar_customizable', $entry);
            $this->assertArrayHasKey('avatar_breakpoint_class', $entry);
            $this->assertArrayHasKey('preview_gradient', $entry);
            $this->assertArrayHasKey('default_config', $entry);
            $this->assertTrue($entry['builtin']);
            $this->assertSame(1, $entry['contract_version']);
            $this->assertSame(1, $entry['theme_version']);
            $this->assertSame('0.1.0', $entry['madlink_min_version']);
            $this->assertSame($entry['slug'] === 'aviditas', $entry['requires_alpine']);
            $this->assertSame('AGPL-3.0-or-later', $entry['license']);
            $this->assertNotEmpty($entry['author']);
            $this->assertArrayNotHasKey('short', $entry);
            $this->assertArrayNotHasKey('version', $entry);
            $this->assertArrayNotHasKey('madlink_version', $entry);
            $this->assertArrayHasKey('repository_url', $entry);
            $this->assertSame(
                'https://github.com/madLinux7/'.$entry['slug'].'-madlink-theme',
                $entry['repository_url'],
            );
            $this->assertFalse($entry['verified']);
            $this->assertArrayHasKey('static_accent', $entry);
            $this->assertArrayNotHasKey('computed_accent_color', $entry['default_config']);
            foreach (['path', 'revision', 'faults', 'assets', 'official'] as $privateKey) {
                $this->assertArrayNotHasKey($privateKey, $entry);
            }
        }

        // Spot-check the Aura manifest matches the confirmed design.
        $aura = collect($payload)->firstWhere('slug', 'aura');
        $this->assertSame('Aura', $aura['name']);
        $this->assertSame('sunset-lavender', $aura['preview_gradient']);
        $this->assertSame('sunset-lavender', $aura['default_config']['gradient']);
        $this->assertSame('#ffdaa3', $aura['default_config']['accent_color']);
        $this->assertSame('link_button', $aura['link_type']);
        $this->assertTrue($aura['avatar_customizable']);
        $this->assertArrayNotHasKey('custom', $aura['default_config']['avatar']);
        $this->assertArrayNotHasKey('custom', $aura['default_config']['font']);
    }

    public function test_themes_endpoint_requires_auth(): void
    {
        $this->getJson('/api/v1/themes')->assertUnauthorized();
    }

    public function test_theme_diagnostics_require_an_authenticated_superadmin(): void
    {
        $this->getJson('/api/v1/themes/diagnostics')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/themes/diagnostics')->assertForbidden();
    }

    public function test_superadmin_diagnostics_include_faulty_themes_but_choices_do_not(): void
    {
        $path = storage_path('framework/testing/theme-diagnostics-'.uniqid());
        File::ensureDirectoryExists($path.'/local-theme');
        File::ensureDirectoryExists($path.'/broken-theme');
        file_put_contents($path.'/local-theme/theme.blade.php', '<main>Local theme</main>');
        file_put_contents($path.'/local-theme/css.blade.php', '.local-theme { color: red; }');
        file_put_contents($path.'/local-theme/theme.toml', TomlManifest::encode([
            'slug' => 'local-theme',
            'name' => 'Local theme',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ]));
        $registry = new ThemeRegistry($path);
        $this->app->instance(ThemeRegistry::class, $registry);
        try {
            $this->actingAs(User::factory()->superadmin()->create());
            $response = $this->getJson('/api/v1/themes/diagnostics')->assertOk()->assertJsonPath('errors', null);
            $diagnostics = $response->json('data');
            $this->assertTrue(array_is_list($diagnostics));
            $this->assertSame(['broken-theme', 'local-theme'], array_column($diagnostics, 'slug'));
            $this->assertFalse($diagnostics[0]['valid']);
            $this->assertTrue($diagnostics[1]['valid']);
            $this->assertStringContainsString('theme.toml', implode(' | ', $diagnostics[0]['faults']));
            $this->assertSame([], $diagnostics[1]['faults']);
            foreach ($diagnostics as $entry) {
                $this->assertSame(['slug', 'name', 'valid', 'revision', 'faults'], array_keys($entry));
                $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $entry['revision']);
            }
            $response->assertDontSee($path)->assertDontSee(base_path());
            $choices = $this->getJson('/api/v1/themes')->assertOk()->json('data');
            $this->assertSame(['local-theme'], array_column($choices, 'slug'));
            $this->assertFalse($choices[0]['builtin']);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_api_returns_custom_gradient_and_revision_bound_thumbnail_url(): void
    {
        $root = storage_path('framework/testing/theme-previews-'.uniqid());
        try {
            foreach ([
                'gradient-preview' => 'linear-gradient(45deg, red, blue)',
                'image-preview' => 'thumbnail.png',
            ] as $slug => $preview) {
                File::ensureDirectoryExists($root.'/'.$slug);
                file_put_contents($root.'/'.$slug.'/theme.blade.php', '<main>Preview</main>');
                file_put_contents($root.'/'.$slug.'/css.blade.php', '.preview { color: red; }');
                file_put_contents($root.'/'.$slug.'/theme.toml', TomlManifest::encode([
                    'slug' => $slug,
                    'name' => $slug,
                    'contract_version' => 1,
                    'theme_version' => 1,
                    'madlink_min_version' => '0.1.0',
                    ...($slug === 'image-preview' ? ['preview_thumbnail' => true] : ['preview_gradient' => $preview]),
                    'link_type' => 'link_button',
                    'avatar_customizable' => false,
                    'default_config' => (object) [],
                ]));
            }
            $bytes = base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/i9sAAAAASUVORK5CYII=',
            );
            file_put_contents($root.'/image-preview/thumbnail.png', $bytes);
            $registry = new ThemeRegistry($root, watch: false);
            $registry->scan();
            $this->instance(ThemeRegistry::class, $registry);
            $choices = $this->actingAs(User::factory()->create())->getJson('/api/v1/themes')->assertOk()->json('data');
            $this->assertCount(2, $choices);
            $this->assertSame('linear-gradient(45deg, red, blue)', $choices[0]['preview_gradient']);
            $this->assertNull($choices[0]['preview_image_url']);
            $this->assertNull($choices[1]['preview_gradient']);
            $this->assertTrue($choices[1]['preview_thumbnail']);
            $this->assertFalse($choices[0]['preview_thumbnail']);
            $this->get($choices[1]['preview_image_url'])->assertOk()->assertContent($bytes);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_diagnostic_resource_redacts_private_paths(): void
    {
        $theme = new ThemeValidator()->validate(base_path('tests/Fixtures/official-themes/aura'));
        $theme = $theme->withFault('Unreadable '.$theme->path.'/partials/header.blade.php and '.base_path().'/private');
        $resource = new ThemeDiagnosticResource($theme)->resolve();
        $this->assertStringNotContainsString(base_path(), json_encode($resource));
        $this->assertSame(['Unreadable [theme]/partials/header.blade.php and [theme]/private'], $resource['faults']);
    }
}
