<?php

declare(strict_types=1);

namespace Tests\Unit\Theming;

use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

final class ThemeRegistryTest extends TestCase
{
    private string $tempRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-registry-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_scan_discovers_valid_themes(): void
    {
        $this->makeTheme('alpha', builtin: true);
        $this->makeTheme('beta', builtin: false);

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();

        $this->assertSame(['alpha', 'beta'], array_keys($registry->all()));
        $this->assertCount(2, $registry->withFaulty());
    }

    public function test_all_excludes_faulty_themes_but_with_faulty_includes_them(): void
    {
        $this->makeTheme('alpha', builtin: true);
        $this->makeFaultyTheme('broken');

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();

        $this->assertSame(['alpha'], array_keys($registry->all()));
        $this->assertSame(['alpha', 'broken'], array_keys($registry->withFaulty()));
    }

    public function test_get_returns_valid_theme_and_null_for_faulty(): void
    {
        $this->makeTheme('alpha', builtin: true);
        $this->makeFaultyTheme('broken');

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();

        $this->assertNotNull($registry->get('alpha'));
        $this->assertNull($registry->get('broken'));
        $this->assertNull($registry->get('nonexistent'));
    }

    public function test_is_valid_and_valid_slugs(): void
    {
        $this->makeTheme('alpha', builtin: true);
        $this->makeFaultyTheme('broken');

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();

        $this->assertTrue($registry->isValid('alpha'));
        $this->assertFalse($registry->isValid('broken'));
        $this->assertFalse($registry->isValid('nope'));
        $this->assertSame(['alpha'], $registry->validSlugs());
    }

    public function test_reserved_builtin_slug_collision_marks_custom_theme_faulty(): void
    {
        // 'aura' is a reserved built-in slug (from ThemePreset enum).
        // A custom theme claiming that slug must be ignored.
        $this->makeTheme('aura', builtin: false);

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();

        $this->assertNull($registry->get('aura'));
        $theme = $registry->withFaulty()['aura'] ?? null;
        $this->assertNotNull($theme);
        $this->assertFalse($theme->valid);
        $this->assertStringContainsString('Reserved', implode(' | ', $theme->faults));
    }

    public function test_scan_is_idempotent_and_replaces_previous_state(): void
    {
        $this->makeTheme('alpha', builtin: true);

        $registry = new ThemeRegistry($this->tempRoot);
        $registry->scan();
        $this->assertSame(['alpha'], $registry->validSlugs());

        $this->makeTheme('beta', builtin: false);
        $registry->scan();
        $this->assertSame(['alpha', 'beta'], $registry->validSlugs());
    }

    public function test_distinct_slugs_always_have_distinct_effective_prefixes(): void
    {
        $this->makeTheme('alpha', builtin: false);
        $this->makeTheme('beta', builtin: false);
        $registry = new ThemeRegistry($this->tempRoot);
        $this->assertSame('alpha', $registry->get('alpha')->prefix());
        $this->assertSame('beta', $registry->get('beta')->prefix());
    }

    public function test_two_workers_refresh_content_hashes_without_version_or_mtime_changes(): void
    {
        $this->makeTheme('alpha', builtin: false);
        $first = new ThemeRegistry($this->tempRoot);
        $second = new ThemeRegistry($this->tempRoot);
        $before = $first->get('alpha');
        $this->assertSame($before?->revision, $second->get('alpha')?->revision);
        $manifestPath = $this->tempRoot.'/alpha/theme.toml';
        $mtime = filemtime($manifestPath);
        $this->updateManifest('alpha', ['name' => 'Edited']);
        touch($manifestPath, $mtime);
        foreach ([$first, $second] as $registry) {
            $after = $registry->get('alpha');
            $this->assertSame('Edited', $after?->name);
            $this->assertSame($before?->themeVersion, $after->themeVersion);
            $this->assertNotSame($before?->revision, $after->revision);
        }
        $this->assertSame($first->get('alpha')?->revision, $second->get('alpha')?->revision);
    }

    public function test_invalid_then_corrected_manifest_recovers_without_scan(): void
    {
        $this->makeTheme('alpha', builtin: false);
        $registry = new ThemeRegistry($this->tempRoot);
        $this->assertTrue($registry->isValid('alpha'));
        $path = $this->tempRoot.'/alpha/theme.toml';
        $original = file_get_contents($path);
        file_put_contents($path, '{');
        $this->assertNull($registry->get('alpha'));
        $this->assertNotEmpty($registry->withFaulty()['alpha']?->faults);
        file_put_contents($path, $original);
        $this->assertTrue($registry->isValid('alpha'));
    }

    public function test_blade_and_partial_changes_invalidate_compiled_views_even_with_same_mtime(): void
    {
        $this->makeTheme('alpha', builtin: false);
        mkdir($this->tempRoot.'/alpha/partials');
        $partial = $this->tempRoot.'/alpha/partials/content.blade.php';
        file_put_contents($partial, 'Before');
        $registry = new ThemeRegistry($this->tempRoot);
        $before = $registry->get('alpha');
        $this->assertSame('Before', View::file($partial)->render());
        $compiled = Blade::getCompiledPath($partial);
        $this->assertFileExists($compiled);
        $mtime = filemtime($partial);
        file_put_contents($partial, 'After!');
        touch($partial, $mtime);
        $this->assertNotSame($before?->revision, $registry->get('alpha')?->revision);
        $this->assertFileDoesNotExist($compiled);
        $this->assertSame('After!', View::file($partial)->render());
    }

    public function test_asset_changes_additions_and_removals_change_revision(): void
    {
        $this->makeTheme('alpha', builtin: false);
        $registry = new ThemeRegistry($this->tempRoot);
        $before = $registry->get('alpha')?->revision;
        mkdir($this->tempRoot.'/alpha/assets');
        $asset = $this->tempRoot.'/alpha/assets/local.css';
        file_put_contents($asset, '.alpha { color: red; }');
        $added = $registry->get('alpha')?->revision;
        $this->assertNotSame($before, $added);
        $mtime = filemtime($asset);
        file_put_contents($asset, '.alpha { color: tan; }');
        touch($asset, $mtime);
        $edited = $registry->get('alpha')?->revision;
        $this->assertNotSame($added, $edited);
        unlink($asset);
        $this->assertNotSame($edited, $registry->get('alpha')?->revision);
        $this->removeDirectory($this->tempRoot.'/alpha');
        $this->assertSame([], $registry->all());
    }

    public function test_production_registry_does_not_watch_until_explicit_scan(): void
    {
        $this->makeTheme('alpha', builtin: false);
        $registry = new ThemeRegistry($this->tempRoot, watch: false);
        $this->assertSame('Alpha', $registry->get('alpha')?->name);
        $this->updateManifest('alpha', ['name' => 'Edited']);
        $this->assertSame('Alpha', $registry->get('alpha')?->name);
        $registry->scan();
        $this->assertSame('Edited', $registry->get('alpha')?->name);
    }

    private function updateManifest(string $slug, array $values): void
    {
        $path = $this->tempRoot.'/'.$slug.'/theme.toml';
        $manifest = (array) TomlManifest::decode(file_get_contents($path));
        file_put_contents($path, TomlManifest::encode(array_replace($manifest, $values)));
    }

    /** @param array<string, mixed>|null $defaultConfig */
    private function makeTheme(string $slug, bool $builtin, ?array $defaultConfig = null): void
    {
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);
        file_put_contents($dir.'/theme.blade.php', '<div></div>');
        file_put_contents($dir.'/css.blade.php', '<style></style>');
        file_put_contents($dir.'/theme.toml', TomlManifest::encode([
            'slug' => $slug,
            'name' => ucfirst($slug),
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'preview_gradient' => 'brand-default',
            'builtin' => $builtin,
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => $defaultConfig ?? ['background' => 'gradient'],
        ]));
    }

    private function makeFaultyTheme(string $slug): void
    {
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);

        // Missing theme.toml + blade files.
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
