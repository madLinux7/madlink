<?php

declare(strict_types=1);

namespace Tests\Feature\Theme;

use App\Models\Page;
use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class FontConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_font_assets_are_available_for_public_pages(): void
    {
        foreach ([
            'CauseVF.woff2',
            'CormorantGaramondVF-Italic.woff2',
            'CormorantGaramondVF.woff2',
            'DomineVF.woff2',
            'GeistMonoVF-Italic.woff2',
            'GeistMonoVF.woff2',
            'GoogleSansFlexVF.woff2',
            'JetBrainsMonoVF-Italic.woff2',
            'JetBrainsMonoVF.woff2',
            'MerriweatherVF,wght.woff2',
            'MerriweatherVF-Italic.woff2',
            'PlayfairDisplayVF-Italic.woff2',
            'PlayfairDisplayVF.woff2',
            'RobotoVF-Italic.woff2',
            'RobotoVF.woff2',
        ] as $font) {
            $this->assertFileExists(public_path("fonts/{$font}"));
        }
    }

    public function test_public_page_renders_custom_font_selection(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'aviditas',
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'cormorantGaramond', 'weight' => 500],
                    'body' => ['family' => 'jetBrainsMono', 'weight' => 300],
                ],
            ],
        ]);

        $response = $this->get("/{$page->slug}");

        $response->assertOk();
        $response->assertSee("font-family: 'Cormorant Garamond'", false);
        $response->assertSee('CormorantGaramondVF.woff2', false);
        $response->assertSee("font-family: 'JetBrains Mono'", false);
        $response->assertSee('JetBrainsMonoVF.woff2', false);
        $response->assertSee("--font-head: 'Cormorant Garamond'", false);
        $response->assertSee("--font-body: 'JetBrains Mono'", false);
        $response->assertSee('--font-head-weight: 500', false);
        $response->assertSee('--font-body-weight: 300', false);
    }

    public function test_preview_font_urls_remain_same_origin_behind_the_dashboard_proxy(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'jetBrainsMono', 'weight' => 700],
                    'body' => ['family' => 'geist', 'weight' => 500],
                ],
            ],
        ]);
        $this->actingAs($owner);

        $initial = $this
            ->get('/preview/'.$page->slug)
            ->assertOk()
            ->getContent();
        $updated = $this
            ->postJson('/api/v1/pages/'.$page->slug.'/preview/render', ['revision' => 1])
            ->assertOk()
            ->json('data.html');

        foreach ([$initial, $updated] as $html) {
            $this->assertStringContainsString("url('/fonts/JetBrainsMonoVF.woff2')", $html);
            $this->assertStringContainsString("url('/fonts/GeistVF.woff2')", $html);
        }
    }

    public function test_public_page_uses_core_fonts_when_the_switch_is_off(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'humilis',
            'theme_config' => [
                'font' => [
                    'custom' => false,
                    'head' => ['family' => 'habibi', 'weight' => 100],
                    'body' => ['family' => 'habibi', 'weight' => 100],
                ],
            ],
        ]);

        $response = $this->get("/{$page->slug}");

        $response->assertOk();
        $response->assertSee("--font-head: 'Geist'", false);
        $response->assertSee("--font-body: 'Geist'", false);
        $response->assertDontSee("--font-head: 'Inter'", false);
        $response->assertDontSee("--font-head: 'Habibi'", false);
        $response->assertSee('--font-head-weight: 700', false);
        $response->assertSee('--font-body-weight: 500', false);
    }

    public function test_public_page_renders_custom_avatar_radius(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'humilis',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '18%',
                ],
            ],
        ]);

        $response = $this->get("/{$page->slug}");

        $response->assertOk();
        $response->assertSee('--avatar-border-radius: 18%', false);
        $response->assertSee('border-radius: var(--avatar-border-radius, 50%)', false);
    }

    public function test_non_customizable_theme_does_not_render_avatar_radius_variable(): void
    {
        $page = Page::factory()->create([
            'is_published' => true,
            'theme' => 'aviditas',
            'theme_config' => [
                'avatar' => [
                    'custom' => true,
                    'border-radius' => '18%',
                ],
            ],
        ]);

        $response = $this->get("/{$page->slug}");

        $response->assertOk();
        $response->assertDontSee('--avatar-border-radius:', false);
    }
}
