<?php

declare(strict_types=1);

namespace Tests\Feature\Theming;

use App\Models\Page;
use App\Models\User;
use App\Theming\Manifest\TomlManifest;
use App\Theming\ThemeRegistry;
use DB;
use Illuminate\Support\Facades\View;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class FaultyThemePageTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempRoot = sys_get_temp_dir().'/madlink-faulty-'.uniqid('', true);
        mkdir($this->tempRoot, 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);
        parent::tearDown();
    }

    public function test_public_page_with_faulty_theme_returns_503(): void
    {
        // Only the local fixture is valid; unavailable built-in assignments remain unchanged.
        $this->registerOnly('example-tile');

        $page = Page::factory()->create(['slug' => 'broken', 'is_published' => true]);
        $page->update(['theme' => 'humilis']);

        $response = $this->get('/broken');

        $response->assertServiceUnavailable();
        $response->assertViewIs('errors.theme-unavailable');
    }

    public function test_public_page_with_valid_theme_renders_normally(): void
    {
        $this->registerOnly('example-tile');

        $page = Page::factory()->create(['slug' => 'ok', 'is_published' => true]);
        $page->update(['theme' => 'example-tile']);

        $this->get('/ok')->assertOk();
    }

    public function test_unpublished_faulty_theme_page_returns_404(): void
    {
        $this->registerOnly('example-tile');

        $page = Page::factory()->unpublished()->create(['slug' => 'hidden']);
        $page->update(['theme' => 'humilis']);

        $this->get('/hidden')->assertNotFound();
    }

    public function test_preview_of_faulty_theme_page_returns_503(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'preview-broken']);
        $page->update(['theme' => 'humilis']);

        $this
            ->actingAs($user)
            ->get('/preview/preview-broken')
            ->assertServiceUnavailable();
    }

    public function test_canonical_preview_render_can_recover_a_persisted_faulty_theme_with_a_valid_draft(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'preview-recovery']);
        $page->update(['theme' => 'humilis']);

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 4,
                'page' => ['theme' => 'example-tile'],
            ])
            ->assertOk()
            ->assertJsonPath('data.revision', 4)
            ->assertJsonPath('errors', null);

        $this->assertSame('humilis', $page->fresh()?->theme);
    }

    public function test_canonical_preview_render_returns_an_enveloped_503_for_the_effective_faulty_theme(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'preview-api-broken']);
        $page->update(['theme' => 'humilis']);

        $this
            ->actingAs($user)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", [
                'revision' => 5,
            ])
            ->assertServiceUnavailable()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.revision', 5)
            ->assertJsonPath('message', 'The selected theme is unavailable.');
    }

    public function test_dashboard_index_still_lists_faulty_theme_page_for_owner(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'mine-broken']);
        $page->update(['theme' => 'humilis']);
        $token = $user->createToken('dashboard')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/pages');

        $response->assertOk();
        $slugs = array_column($response->json('data'), 'slug');
        $this->assertContains('mine-broken', $slugs, 'Owner must see faulty-theme pages in the dashboard list.');
    }

    public function test_arbitrary_invalid_theme_slug_does_not_throw_value_error(): void
    {
        // Regression: before removing the ThemePreset enum cast, a DB value
        // like "rubbish" caused a ValueError on every read of $page->theme.
        // The page must now be loadable without exception.
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'garbage', 'is_published' => true]);
        // Bypass Eloquent to insert a raw invalid slug the enum wouldn't accept.
        DB::table('pages')->where('id', $page->id)->update(['theme' => 'rubbish']);

        // Dashboard list must not throw
        $token = $user->createToken('dashboard')->plainTextToken;
        $listResponse = $this->withToken($token)->getJson('/api/v1/pages');
        $listResponse->assertOk();
        $this->assertSame('rubbish', collect($listResponse->json('data'))->firstWhere('slug', 'garbage')['theme']);

        // Dashboard show must not throw
        $showResponse = $this->withToken($token)->getJson('/api/v1/pages/garbage');
        $showResponse->assertOk();
        $this->assertSame('rubbish', $showResponse->json('data')['theme']);

        // Public page must return 503, not crash
        $this->get('/garbage')->assertServiceUnavailable();
    }

    public function test_api_response_includes_theme_faulty_flag_for_broken_theme(): void
    {
        $this->registerOnly('example-tile');

        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'broken-flag']);
        DB::table('pages')->where('id', $page->id)->update(['theme' => 'rubbish']);

        $token = $user->createToken('dashboard')->plainTextToken;

        // Show endpoint
        $showResponse = $this->withToken($token)->getJson('/api/v1/pages/broken-flag');
        $showResponse->assertOk();
        $this->assertTrue($showResponse->json('data.theme_faulty'));
        $this->assertSame('rubbish', $showResponse->json('data.theme'));
        $showResponse->assertJsonMissingPath('data.theme_error');

        // List endpoint
        $listResponse = $this->withToken($token)->getJson('/api/v1/pages');
        $listResponse->assertOk();
        $entry = collect($listResponse->json('data'))->firstWhere('slug', 'broken-flag');
        $this->assertTrue($entry['theme_faulty']);
        $this->assertSame('rubbish', $entry['theme']);
        $this->assertArrayNotHasKey('theme_error', $entry);
    }

    public function test_api_response_has_no_theme_faulty_flag_for_valid_theme(): void
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['slug' => 'clean']);
        $page->update(['theme' => 'aviditas']);

        $token = $user->createToken('dashboard')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/pages/clean');
        $response->assertOk();
        $this->assertFalse($response->json('data.theme_faulty'));
        $response->assertJsonMissingPath('data.theme_error');
    }

    private function registerOnly(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
            $dir = $this->tempRoot.'/pages/themes/'.$slug;
            mkdir($dir, 0o777, true);
            file_put_contents(
                $dir.'/theme.blade.php',
                '<main class="madlink-page madlink-'.$slug.'" data-preview-root>{{ $page->title }}</main>',
            );
            file_put_contents($dir.'/css.blade.php', '.madlink-'.$slug.' { color: var(--accent-color); }');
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
        View::prependLocation($this->tempRoot);
        $this->app->singleton(
            ThemeRegistry::class,
            fn (): ThemeRegistry => new ThemeRegistry($this->tempRoot.'/pages/themes'),
        );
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
