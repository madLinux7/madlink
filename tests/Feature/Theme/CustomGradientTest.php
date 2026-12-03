<?php

declare(strict_types=1);

namespace Tests\Feature\Theme;

use App\Models\Page;
use App\Models\User;
use App\Services\ColorService;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class CustomGradientTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOM_CSS = 'linear-gradient(135deg, rgb(10, 20, 30), rgb(40, 50, 60))';

    private function createUserWithPage(): array
    {
        $user = User::factory()->superadmin()->create();
        $page = Page::factory()->create([
            'is_published' => true,
            'theme_config' => ['background' => 'gradient'],
        ]);
        $token = $user->createToken('dashboard')->plainTextToken;

        return [$user, $page, $token];
    }

    public function test_api_stores_custom_gradient(): void
    {
        [, $page, $token] = $this->createUserWithPage();

        $response = $this->withToken($token)
            ->putJson("/api/v1/pages/{$page->slug}", [
                'theme_config' => [
                    'gradient' => 'custom',
                    'custom_gradient' => self::CUSTOM_CSS,
                ],
            ]);

        $response->assertOk();
        $page->refresh();
        $this->assertSame('custom', $page->theme_config['gradient']);
        $this->assertSame(self::CUSTOM_CSS, $page->theme_config['custom_gradient']);
    }

    public function test_api_rejects_invalid_gradient_value(): void
    {
        [, $page, $token] = $this->createUserWithPage();

        $response = $this->withToken($token)
            ->putJson("/api/v1/pages/{$page->slug}", [
                'theme_config' => [
                    'gradient' => 'not-a-real-gradient',
                ],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('theme_config.gradient');
    }

    public function test_public_page_renders_custom_gradient(): void
    {
        [$user, $page] = $this->createUserWithPage();
        $page->update([
            'theme_config' => [
                'background' => 'gradient',
                'gradient' => 'custom',
                'custom_gradient' => self::CUSTOM_CSS,
            ],
        ]);

        $response = $this->get("/{$page->slug}");

        $response->assertOk();
        $response->assertSee(self::CUSTOM_CSS, false);
    }

    public function test_preview_renders_custom_gradient(): void
    {
        [$user, $page] = $this->createUserWithPage();
        $page->update([
            'theme_config' => [
                'background' => 'gradient',
                'gradient' => 'custom',
                'custom_gradient' => self::CUSTOM_CSS,
            ],
        ]);

        $response = $this->actingAs($user)->get("/preview/{$page->slug}");

        $response->assertOk();
        $response->assertSee(self::CUSTOM_CSS, false);
    }

    public function test_custom_gradient_resolves_light_accent(): void
    {
        [, $page] = $this->createUserWithPage();
        $page->update([
            'theme_config' => [
                'background' => 'gradient',
                'gradient' => 'custom',
                'custom_gradient' => self::CUSTOM_CSS,
            ],
        ]);

        $colorService = app(ColorService::class);

        $this->assertSame(ColorService::LIGHT, $colorService->resolveAccentColor($page));
    }

    public function test_api_stores_nested_link_button(): void
    {
        [, $page, $token] = $this->createUserWithPage();

        $response = $this->withToken($token)
            ->putJson("/api/v1/pages/{$page->slug}", [
                'theme_config' => [
                    'link_button' => [
                        'gap_x' => 12,
                        'gap_y' => 20,
                        'form' => 'rounded',
                        'shadow_type' => 'drop_right',
                        'type' => 'outlined',
                        'color_custom' => false,
                        'default_color' => '#111111',
                        'text_color_custom' => true,
                        'default_text_color' => '#222222',
                        'shadow_color_custom' => false,
                        'shadow_color' => '#333333',
                    ],
                ],
            ]);

        $response->assertOk();
        $page->refresh();
        $this->assertSame(12, $page->theme_config['link_button']['gap_x']);
    }

}
