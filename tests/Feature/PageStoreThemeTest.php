<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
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

    /** @return array<string, mixed> */
    private function resetConfig(string $slug): array
    {
        return collect($this->getJson('/api/v1/themes')->assertOk()->json('data'))
            ->firstWhere('slug', $slug)['reset_config'];
    }
}
