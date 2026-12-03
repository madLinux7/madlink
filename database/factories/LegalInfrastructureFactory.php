<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class LegalInfrastructureFactory extends Factory
{
    public function definition(): array
    {
        return ['scope' => 'hosting', 'config' => ['status' => 'not_used', 'services' => []]];
    }
}
