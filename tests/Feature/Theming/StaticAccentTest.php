<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Page;
use App\Services\ColorService;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class StaticAccentTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-accent-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_theme_with_static_accent_light_returns_white(): void
    {
        $this->registerTheme('dark-bg', staticAccent: 'light');

        $page = Page::factory()->create();
        $page->update(['theme' => 'dark-bg']);

        $result = $this->app->make(ColorService::class)->resolveAccentColor($page);

        $this->assertSame(ColorService::LIGHT, $result);
    }

    public function test_theme_with_static_accent_dark_returns_dark(): void
    {
        $this->registerTheme('light-bg', staticAccent: 'dark');

        $page = Page::factory()->create();
        $page->update(['theme' => 'light-bg']);

        $result = $this->app->make(ColorService::class)->resolveAccentColor($page);

        $this->assertSame(ColorService::DARK, $result);
    }

    public function test_theme_without_static_accent_falls_through_to_auto_detect(): void
    {
        // humilis has no static_accent — gradient 'brand-default' resolves to LIGHT
        $page = Page::factory()->create();
        $page->update(['theme' => 'humilis', 'theme_config' => ['gradient' => 'brand-default']]);

        $result = $this->app->make(ColorService::class)->resolveAccentColor($page);

        $this->assertSame(ColorService::LIGHT, $result);
    }

    public function test_manual_override_takes_precedence_over_static_accent(): void
    {
        $this->registerTheme('dark-bg', staticAccent: 'light');

        $page = Page::factory()->create();
        $page->update([
            'theme' => 'dark-bg',
            'theme_config' => [
                'accent_color_active' => true,
                'accent_color' => '#ff0000',
            ],
        ]);

        $result = $this->app->make(ColorService::class)->resolveAccentColor($page);

        $this->assertSame('#ff0000', $result);
    }

    private function registerTheme(string $slug, ?string $staticAccent = null): void
    {
        $dir = $this->tempRoot.'/'.$slug;
        mkdir($dir, 0o777, true);
        file_put_contents($dir.'/theme.blade.php', '<div></div>');
        file_put_contents($dir.'/css.blade.php', '<style></style>');

        $manifest = [
            'slug' => $slug,
            'name' => ucfirst($slug),
            'preview_gradient' => 'brand-default',
            'contract_version' => 1,
            'theme_version' => 1,
            'madlink_min_version' => '0.1.0',
            'builtin' => true,
            'link_type' => 'link_button',
            'avatar_customizable' => false,
            'default_config' => (object) [],
        ];
        if ($staticAccent !== null) {
            $manifest['static_accent'] = $staticAccent;
        }
        file_put_contents($dir.'/theme.toml', TomlManifest::encode($manifest));

        $this->app->forgetInstance(ThemeRegistry::class);
        $this->app->singleton(ThemeRegistry::class, fn (): ThemeRegistry => new ThemeRegistry($this->tempRoot));
        $this->app->make(ThemeRegistry::class)->scan();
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
