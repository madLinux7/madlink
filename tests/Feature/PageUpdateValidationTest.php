<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageUpdateValidationTest extends TestCase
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
            'slug' => 'test-page',
        ]);
    }

    public function test_dashboard_slug_is_reserved_for_creation_and_renaming_in_shared_mode(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/v1/pages', ['slug' => 'Dashboard'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');

        $this->putJson("/api/v1/pages/{$this->page->slug}", ['slug' => 'DASHBOARD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_existing_dashboard_slug_still_allows_edits_and_renaming_away(): void
    {
        $this->page->update(['slug' => 'dashboard']);

        $this->actingAs($this->user)
            ->putJson('/api/v1/pages/dashboard', ['title' => 'Updated', 'slug' => 'dashboard'])
            ->assertOk();
        $this->putJson('/api/v1/pages/dashboard', ['slug' => 'free-slug'])->assertOk();
    }

    public function test_valid_custom_gradient_passes(): void
    {
        $validGradients = [
            'linear-gradient(45deg, blue, red)',
            'linear-gradient(to right, red, blue)',
            'linear-gradient(to left top, blue, red 20px)',
            'linear-gradient(0deg, blue, green 40%, red)',
            'linear-gradient(to right, red 0%, green 10%, red 20%)',
            'linear-gradient(in oklab, blue, red 50px)',
            'linear-gradient(in hsl, blue, red 50px)',
            'linear-gradient(in hsl longer hue, blue, red 50px)',
            'radial-gradient(red)',
            'radial-gradient(circle at center, red 0, blue, green 100%)',
            'radial-gradient(circle at center in hsl longer hue, red 0, blue, green 100%)',
            'repeating-linear-gradient(45deg, blue, red 33.3%)',
            'repeating-linear-gradient(to left top, blue, red 20px)',
            'repeating-linear-gradient(0deg, blue, green 40%, red)',
            'repeating-linear-gradient(to right, red 0%, green 10%, red 20%)',
            'conic-gradient(from 0deg, red, blue)',
            'repeating-conic-gradient(from 0deg, red, blue 10%, red 20%)',
            'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
            'linear-gradient(135deg, rgb(255,0,0), rgba(0,0,255,0.5))',
            'linear-gradient(135deg, hsl(120deg 100% 50%), hsl(240deg 100% 50%))',
        ];

        foreach ($validGradients as $gradient) {
            $response = $this->actingAs($this->user)
                ->putJson("/api/v1/pages/{$this->page->slug}", [
                    'theme_config' => [
                        'gradient' => 'custom',
                        'custom_gradient' => $gradient,
                    ],
                ]);

            $response->assertOk();
        }
    }

    public function test_invalid_custom_gradient_fails(): void
    {
        $invalidGradients = [
            'not-a-gradient',
            'linear-gradient',
            'linear-gradient()',
            'url(https://evil.com)',
            'background-image: url(https://evil.com)',
            'linear-gradient(90deg, red); background-image: url(https://evil.com)',
            'radial-gradient(red) ; color: red',
            '<script>alert(1)</script>',
            'expression(alert(1))',
            'linear-gradient(ThisIsGarbage)',
            'radial-gradient(Nope)',
            'repeating-linear-gradient(rgb())',
            'repeating-linear-gradient(rgb(255,222,222),)',
            'repeating-linear-gradient(rgb(255,222,222)#ff0000)',
            'repeating-linear-gradient(randomShit, #fff)',
            'conic-gradient(2 #fff)',
            'conic-gradient(#222,)',
            'conic-gradient(#222,PRANK)',
            'conic-gradient(#222, rgba(BULLSHIT,1,2))',
            'conic-gradient(rgb(7272727,LMAO,I-Can-Spout-Any-Bullshit-Here),#dasddfff)',
            'conic-gradient(rgba(2,2,2,1)I-CAN-FREELY-WRITE-BULLSHIT-HERE#fff)',
            'linear-gradient(to top, #feaa00, #000)......',
            'linear-gradient(to top, #feaa00, #000)2-2-2-2-2IcanPutWhateverIWantHere',
        ];

        foreach ($invalidGradients as $gradient) {
            $response = $this->actingAs($this->user)
                ->putJson("/api/v1/pages/{$this->page->slug}", [
                    'theme_config' => [
                        'gradient' => 'custom',
                        'custom_gradient' => $gradient,
                    ],
                ]);

            $response->assertUnprocessable();
        }
    }

    public function test_null_custom_gradient_passes(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'gradient' => 'brand-default',
                    'custom_gradient' => null,
                ],
            ]);

        $response->assertOk();
    }

    public function test_valid_avatar_radius_percentage_passes(): void
    {
        foreach (['0%', '25%', '50%'] as $borderRadius) {
            $response = $this->actingAs($this->user)
                ->putJson("/api/v1/pages/{$this->page->slug}", [
                    'theme_config' => [
                        'avatar' => [
                            'custom' => true,
                            'border-radius' => $borderRadius,
                        ],
                    ],
                ]);

            $response->assertOk();
            $this->assertSame($borderRadius, $this->page->refresh()->theme_config['avatar']['border-radius']);
        }
    }

    public function test_invalid_avatar_radius_percentage_fails(): void
    {
        foreach (['-1%', '51%', '12px', 'calc(50%)'] as $borderRadius) {
            $response = $this->actingAs($this->user)
                ->putJson("/api/v1/pages/{$this->page->slug}", [
                    'theme_config' => [
                        'avatar' => [
                            'custom' => true,
                            'border-radius' => $borderRadius,
                        ],
                    ],
                ]);

            $response->assertJsonValidationErrors('theme_config.avatar.border-radius');
        }
    }

    public function test_avatar_breakpoints_are_persisted_and_invalid_shapes_are_rejected(): void
    {
        $valid = [
            ['x' => 1280, 'max-width' => 400, 'max-height' => 420],
            ['x' => 640, 'max-width' => 200, 'max-height' => 220],
        ];

        $this
            ->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => ['avatar' => ['custom' => true, 'breakpoints' => $valid]],
            ])
            ->assertOk();
        $this->assertSame($valid, $this->page->fresh()?->theme_config['avatar']['breakpoints']);

        $invalid = [
            [['x' => 640, 'max-width' => 200]],
            [['x' => 640, 'max-width' => 200, 'max-height' => 200, 'extra' => 1]],
            [['x' => 0, 'max-width' => 200, 'max-height' => 200]],
            [['x' => 7681, 'max-width' => 200, 'max-height' => 200]],
            [['x' => 640, 'max-width' => 0, 'max-height' => 200]],
            [['x' => 640, 'max-width' => 200, 'max-height' => 4097]],
            [
                ['x' => 640, 'max-width' => 200, 'max-height' => 200],
                ['x' => 640, 'max-width' => 100, 'max-height' => 100],
            ],
            array_fill(0, 11, ['x' => 640, 'max-width' => 200, 'max-height' => 200]),
        ];

        foreach ($invalid as $breakpoints) {
            $this
                ->actingAs($this->user)
                ->putJson("/api/v1/pages/{$this->page->slug}", [
                    'theme_config' => ['avatar' => ['breakpoints' => $breakpoints]],
                ])
                ->assertUnprocessable();
        }
    }

    public function test_custom_gradient_capped_at_1000_chars(): void
    {
        $longGradient = 'linear-gradient(90deg, '.str_repeat('red, ', 200).'blue)';

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'gradient' => 'custom',
                    'custom_gradient' => $longGradient,
                ],
            ]);

        $response->assertUnprocessable();
    }

    public function test_nested_link_button_passes(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'link_button' => [
                        'gap_x' => 16,
                        'gap_y' => 24,
                        'form' => 'rounded',
                        'shadow_type' => 'drop_right',
                        'type' => 'filled',
                        'color_custom' => true,
                        'default_color' => '#ff0000',
                        'text_color_custom' => false,
                        'default_text_color' => '#ffffff',
                        'shadow_color_custom' => true,
                        'shadow_color' => '#000000',
                    ],
                ],
            ]);

        $response->assertOk();
    }

    public function test_nested_font_config_passes(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'font' => [
                        'custom' => true,
                        'head' => ['family' => 'cause', 'weight' => 500],
                        'body' => ['family' => 'domine', 'weight' => 300],
                    ],
                ],
            ]);

        $response->assertOk();
        $this->page->refresh();
        $this->assertSame(['family' => 'cause', 'weight' => 500], $this->page->theme_config['font']['head']);
        $this->assertSame(['family' => 'domine', 'weight' => 300], $this->page->theme_config['font']['body']);
    }

    public function test_invalid_font_family_fails(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'font' => [
                        'custom' => true,
                        'head' => ['family' => 'comicSans', 'weight' => 500],
                        'body' => ['family' => 'habibi', 'weight' => 300],
                    ],
                ],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('theme_config.font.head.family');
    }

    public function test_invalid_font_weight_fails(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'font' => [
                        'head' => ['family' => 'inter', 'weight' => 550],
                    ],
                ],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('theme_config.font.head.weight');
    }

    public function test_partial_font_config_update_preserves_existing_font_values(): void
    {
        $this->page->update([
            'theme_config' => [
                'font' => [
                    'custom' => true,
                    'head' => ['family' => 'inter', 'weight' => 500],
                    'body' => ['family' => 'habibi', 'weight' => 300],
                ],
            ],
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/pages/{$this->page->slug}", [
                'theme_config' => [
                    'font' => [
                        'custom' => false,
                    ],
                ],
            ]);

        $response->assertOk();
        $this->page->refresh();
        $this->assertFalse($this->page->theme_config['font']['custom']);
        $this->assertSame(['family' => 'inter', 'weight' => 500], $this->page->theme_config['font']['head']);
        $this->assertSame(['family' => 'habibi', 'weight' => 300], $this->page->theme_config['font']['body']);
    }

    public function test_legal_paths_are_reserved_for_creation_and_renaming_in_any_spelling(): void
    {
        $this->actingAs($this->user);
        foreach (['imprint', 'Impressum', 'data-privacy', 'DATENSCHUTZ', 'tos', 'agb', 'cancellation-policy', 'widerruf'] as $slug) {
            $this->postJson('/api/v1/pages', ['slug' => $slug])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
            $this->postJson('/api/v1/pages', ['slug' => $slug], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'slug'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
            $this->putJson("/api/v1/pages/{$this->page->slug}", ['slug' => $slug])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
        }
        $this->assertDatabaseHas('pages', ['id' => $this->page->id, 'slug' => 'test-page']);
    }
}
