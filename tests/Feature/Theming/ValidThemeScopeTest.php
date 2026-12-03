<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use App\Theming\ValidThemeScope;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class ValidThemeScopeTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-scope-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_scope_hides_pages_whose_theme_is_not_in_registry(): void
    {
        // Only 'aviditas' is registered in the temp registry; 'humilis' pages
        // must therefore be hidden by the scope (simulates a faulty theme).
        $this->registerOnly('example-tile');

        Page::factory()->create(['slug' => 'visible'])->update(['theme' => 'example-tile']);
        Page::factory()->create(['slug' => 'hidden'])->update(['theme' => 'humilis']);

        $slugs = Page::query()->pluck('slug')->all();

        $this->assertContains('visible', $slugs);
        $this->assertNotContains('hidden', $slugs);
    }

    public function test_without_global_scope_returns_all_pages(): void
    {
        $this->registerOnly('example-tile');

        Page::factory()->create(['slug' => 'v'])->update(['theme' => 'example-tile']);
        Page::factory()->create(['slug' => 'h'])->update(['theme' => 'humilis']);

        $all = Page::withoutGlobalScope(ValidThemeScope::class)->pluck('slug')->all();

        $this->assertEqualsCanonicalizing(['v', 'h'], $all);
    }

    public function test_resolve_route_binding_query_bypasses_scope_for_owners(): void
    {
        $this->registerOnly('example-tile');

        $page = Page::factory()->create(['slug' => 'broken-slug']);
        $page->update(['theme' => 'humilis']);

        $resolved = new Page()
            ->resolveRouteBindingQuery(Page::query(), 'broken-slug', 'slug')
            ->first();

        $this->assertNotNull($resolved, 'Route binding must bypass the scope so owners can reach faulty-theme pages.');
        $this->assertSame('broken-slug', $resolved->slug);
    }

    public function test_empty_registry_hides_everything(): void
    {
        $this->registerOnly(); // no themes at all

        Page::factory()->create(['slug' => 'a'])->update(['theme' => 'aviditas']);

        $this->assertSame(0, Page::query()->count());
    }

    public function test_user_pages_relation_returns_only_valid_theme_pages(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->create();
        $valid = Page::factory()->create(['slug' => 'ok']);
        $invalid = Page::factory()->create(['slug' => 'bad']);
        $valid->update(['theme' => 'example-tile']);
        $invalid->update(['theme' => 'humilis']);
        PageAccess::create(['user_id' => $user->id, 'page_id' => $valid->id]);
        PageAccess::create(['user_id' => $user->id, 'page_id' => $invalid->id]);

        $this->assertSame(['ok'], $user->pages()->pluck('slug')->all());
    }

    /**
     * Rebind the registry singleton to a temp path containing only the given
     * theme slug(s), so the scope's "valid" set is fully controlled here.
     */
    private function registerOnly(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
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
                'builtin' => true,
                'link_type' => 'link_button',
                'avatar_customizable' => false,
                'default_config' => (object) [],
            ]));
        }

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
