<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageStoreThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_created_with_a_theme_starts_from_that_themes_standard_values(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/v1/pages', ['slug' => 'new-aura', 'theme' => 'aura'])
            ->assertCreated()
            ->assertJsonPath('data.theme', 'aura');

        $page = Page::query()->where('slug', 'new-aura')->firstOrFail();
        $this->assertSame('aura', $page->theme);
        $this->assertSame($this->resetConfig('aura'), $page->theme_config);
        $this->assertTrue($page->theme_config['accent_color_active']);
        $this->assertSame('#ffdaa3', $page->theme_config['accent_color']);
        $this->assertTrue($page->theme_config['font']['custom']);
    }

    public function test_a_page_created_without_a_theme_uses_aviditas_standard_values(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/v1/pages', ['slug' => 'plain-page'])->assertCreated();

        $page = Page::query()->where('slug', 'plain-page')->firstOrFail();
        $this->assertSame('aviditas', $page->theme);
        $this->assertSame($this->resetConfig('aviditas'), $page->theme_config);
        $this->assertSame(['custom' => true, 'head' => ['family' => 'geist', 'weight' => 700], 'body' => ['family' => 'geist', 'weight' => 600]], $page->theme_config['font']);
        $this->assertFalse($page->theme_config['accent_color_active']);
        $this->assertArrayNotHasKey('accent_color', $page->theme_config);
        $this->assertFalse($page->theme_config['link_button']['shadow_custom']);
        $this->assertTrue($page->theme_config['avatar']['custom']);
    }

    public function test_a_page_takes_its_title_from_the_request_or_from_the_address(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/v1/pages', ['slug' => 'titled', 'title' => 'My page'])->assertCreated()->assertJsonPath('data.title', 'My page');
        $this->postJson('/api/v1/pages', ['slug' => 'untitled'])->assertCreated()->assertJsonPath('data.title', 'untitled');
        $this->postJson('/api/v1/pages', ['slug' => 'empty', 'title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_a_faulty_theme_is_rejected_without_creating_a_page(): void
    {
        $root = storage_path('framework/testing/page-store-theme-'.uniqid());
        File::ensureDirectoryExists($root.'/broken-theme');
        $this->app->instance(ThemeRegistry::class, new ThemeRegistry($root));
        try {
            Sanctum::actingAs(User::factory()->owner()->create());

            $this->postJson('/api/v1/pages', ['slug' => 'broken-page', 'theme' => 'broken-theme'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('theme');
            $this->assertDatabaseMissing('pages', ['slug' => 'broken-page']);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_an_unknown_theme_is_rejected_without_creating_a_page(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/v1/pages', ['slug' => 'ghost-page', 'theme' => 'missing-theme'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->assertDatabaseMissing('pages', ['slug' => 'ghost-page']);
    }

    public function test_quota_and_permission_still_apply_when_a_theme_is_given(): void
    {
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs(User::factory()->employee($owner)->create());
        $this->postJson('/api/v1/pages', ['slug' => 'employee-page', 'theme' => 'aura'])->assertForbidden();

        config(['madlink.quotas.pages' => 0]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/pages', ['slug' => 'over-quota', 'theme' => 'aura'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'pages');
        $this->assertDatabaseMissing('pages', ['slug' => 'over-quota']);
        $this->assertDatabaseMissing('pages', ['slug' => 'employee-page']);
    }

    public function test_precognition_checks_the_slug_across_the_instance_without_creating_a_page(): void
    {
        Page::factory()->unpublished()->create(['slug' => 'taken-elsewhere']);
        Sanctum::actingAs(User::factory()->owner()->create());
        $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'slug'];
        $pages = Page::query()->count();

        $this->postJson('/api/v1/pages', ['slug' => 'taken-elsewhere'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
        $this->postJson('/api/v1/pages', ['slug' => 'still-free'], $headers)
            ->assertNoContent()
            ->assertHeader('Precognition-Success', 'true');
        $this->assertSame($pages, Page::query()->count());
    }

    /** @return array<string, mixed> */
    private function resetConfig(string $slug): array
    {
        return collect($this->getJson('/api/v1/themes')->assertOk()->json('data'))
            ->firstWhere('slug', $slug)['reset_config'];
    }
}
