<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\User;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Override;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\Concerns\ThemePackages;
use Tests\TestCase;

final class ThemeToolsTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;
    use ThemePackages;

    private string $root;

    private User $superadmin;

    private string $token;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/mcp-themes-'.bin2hex(random_bytes(8)));
        config(['theming.path' => $this->root, 'theming.update_apply_mode' => 'manual']);
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($this->root, watch: false));
        $this->fakeCatalog([$this->entry('example')]);
        app(ThemeCatalog::class)->refresh();
        $this->superadmin = User::factory()->superadmin()->create();
        $this->token = $this->plainToken($this->tokenFor($this->superadmin, TokenAbility::ManageInstance));
    }

    #[Override]
    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_theme_is_installed_updated_and_removed(): void
    {
        $this->assertNull($this->theme()['installed_version']);
        $this->assertSame(1, $this->toolResult($this->token, 'install_theme', ['slug' => 'example'])['theme_version']);
        $this->assertStringContainsString('already installed', $this->toolRefusal($this->token, 'install_theme', ['slug' => 'example']));
        $this->assertStringContainsString('no theme', $this->toolRefusal($this->token, 'install_theme', ['slug' => 'unknown']));

        $this->fakeCatalog([$this->entry('example'), $this->entry('example', 2)]);
        app(ThemeCatalog::class)->refresh();
        $theme = $this->theme();
        $this->assertSame([1, 2, true], [$theme['installed_version'], $theme['update']['theme_version'], $theme['update_possible']]);
        $outdated = [...$theme['update'], 'fingerprint' => 'other'];
        $this->assertStringContainsString('changed since it was read', $this->toolRefusal($this->token, 'update_theme', ['slug' => 'example', 'update' => $outdated]));
        $this->toolResult($this->token, 'update_theme', ['slug' => 'example', 'update' => $theme['update']]);
        $this->assertSame(2, $this->theme()['installed_version']);

        $page = Page::factory()->create(['owner_user_id' => $this->superadmin->id, 'theme' => 'example']);
        $this->assertSame([$page->slug], $this->theme()['used_on']);
        $this->assertStringContainsString($page->slug, $this->toolRefusal($this->token, 'uninstall_theme', ['slug' => 'example']));
        $page->delete();
        $this->toolResult($this->token, 'uninstall_theme', ['slug' => 'example']);
        $this->assertNull($this->theme()['installed_version']);
    }

    public function test_texts_of_theme_authors_are_marked(): void
    {
        $list = $this->toolResult($this->token, 'list_themes', ['installed' => false, 'origin' => 'community']);

        $this->assertSame(['example'], array_column($list['themes'], 'slug'));
        $this->assertSame([], $this->toolResult($this->token, 'list_themes', ['installed' => true, 'origin' => 'community'])['themes']);
        $this->assertSame('Example', $list['untrusted']['content']['example']['name']);
        $this->assertStringNotContainsString('Example', json_encode($list['themes']));
    }

    public function test_tools_without_their_right_are_missing(): void
    {
        $this->assertNotContains('update_theme', $this->toolNames($this->plainToken($this->tokenFor($this->superadmin))));

        $owner = $this->plainToken($this->tokenFor(User::factory()->owner()->create()));
        $this->assertSame([], array_intersect(['install_theme', 'update_theme', 'uninstall_theme'], $this->toolNames($owner)));
        $this->assertArrayNotHasKey('used_on', $this->theme($owner));
        $this->assertArrayNotHasKey('update', $this->theme($owner));
    }

    /** @return array<string, mixed> */
    private function theme(?string $token = null): array
    {
        return array_column($this->toolResult($token ?? $this->token, 'list_themes')['themes'], null, 'slug')['example'];
    }
}
