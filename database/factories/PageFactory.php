<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GradientPreset;
use App\Enums\ThemePreset;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    protected $model = Page::class;

    #[\Override]
    public function definition(): array
    {
        return [
            'owner_user_id' => fn () => (
                User::query()->whereIn('role', ['owner', 'superadmin'])->value('id')
                ?? User::factory()->owner()->create()->id
            ),
            'slug' => fake()->unique()->slug(2),
            'title' => fake()->name(),
            'bio' => fake()->sentence(),
            'theme' => ThemePreset::Aviditas->value,
            'theme_config' => [
                'gradient' => GradientPreset::BrandDefault->value,
            ],
            'social_links' => [],
            'is_published' => true,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => false,
        ]);
    }

    public function withTheme(ThemePreset $theme): static
    {
        return $this->state(fn (array $attributes) => [
            'theme' => $theme->value,
        ]);
    }
}
