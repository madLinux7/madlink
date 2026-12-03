<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Link;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Link>
 */
class LinkFactory extends Factory
{
    protected $model = Link::class;

    #[\Override]
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'title' => fake()->words(3, true),
            'url' => fake()->url(),
            'sort_order' => 0,
            'is_visible' => true,
            'is_top' => false,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_visible' => false,
        ]);
    }

    public function top(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_top' => true,
        ]);
    }
}
