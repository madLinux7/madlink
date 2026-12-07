<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Services\PageThemeResetService;
use Illuminate\Validation\ValidationException;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageThemeResetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create([
            'slug' => 'reset-me',
            'theme' => 'aviditas',
            'theme_config' => [
                'background' => 'custom',
                'gradient' => 'custom',
                'custom_gradient' => 'linear-gradient(45deg, red, blue)',
                'font' => ['custom' => true, 'head' => ['family' => 'inter', 'weight' => 900]],
            ],
        ]);
    }

    public function test_final_theme_check_preserves_page_when_theme_disappears_after_validation(): void
    {
        $before = $this->page->fresh()->getAttributes();
        try {
            app(PageThemeResetService::class)->reset($this->page, 'removed-after-validation');
            $this->fail('Reset must recheck theme availability.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('theme', $exception->errors());
        }
        $this->assertSame($before, $this->page->fresh()->getAttributes());
    }

    public function test_owner_can_reset_modes_and_direct_settings_without_losing_custom_values(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/theme/reset", ['theme' => 'humilis']);

        $response
            ->assertOk()
            ->assertJsonPath('data.theme', 'humilis')
            ->assertJsonPath('data.theme_config.link_button.type', 'filled');

        $this->page->refresh();
        $expectedDefaults = $this
            ->actingAs($this->user)
            ->getJson('/api/v1/themes')
            ->assertOk()
            ->json('data');
        $expectedDefaults = collect($expectedDefaults)->firstWhere('slug', 'humilis')['reset_config'];

        $this->assertSame('humilis', $this->page->theme);
        $this->assertSame($expectedDefaults['gradient'], $this->page->theme_config['gradient']);
        $this->assertSame([
            'custom' => true,
            'head' => ['family' => 'inter', 'weight' => 700],
            'body' => ['family' => 'inter', 'weight' => 600],
        ], $this->page->theme_config['font']);
        $this->assertSame([
            'custom' => true,
            'border-radius' => '50%',
            'breakpoints' => [['x' => 7680, 'max-width' => 168, 'max-height' => 168]],
        ], $this->page->theme_config['avatar']);
        $this->assertTrue($this->page->theme_config['link_button']['gap_y_custom']);
        $this->assertSame(14, $this->page->theme_config['link_button']['gap_y']);
        $this->assertFalse($this->page->theme_config['link_button']['color_custom']);
        $this->assertFalse($this->page->theme_config['accent_color_active']);
        $this->assertNull($this->page->theme_config['custom_gradient']);
    }

    public function test_other_user_cannot_reset_page_theme(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/pages/{$this->page->slug}/theme/reset", ['theme' => 'humilis']);

        $response->assertForbidden();
    }

    public function test_reset_requires_a_valid_theme(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/theme/reset", ['theme' => 'missing-theme'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
    }

    public function test_reset_requires_a_theme(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/theme/reset")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
    }

    public function test_reset_requires_authentication(): void
    {
        $this->postJson("/api/v1/pages/{$this->page->slug}/theme/reset", ['theme' => 'humilis'])
            ->assertUnauthorized();
    }
}
