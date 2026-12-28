<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TokenAbility;
use App\Models\ApiToken;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Override;
use SensitiveParameter;

/**
 * @extends Factory<ApiToken>
 */
class ApiTokenFactory extends Factory
{
    protected $model = ApiToken::class;

    #[Override]
    public function definition(): array
    {
        return [
            'tokenable_type' => User::class,
            'tokenable_id' => User::factory()->owner(),
            'name' => fake()->words(2, true),
            'token' => hash('sha256', Str::random(40)),
            'abilities' => [],
        ];
    }

    public function ownedBy(User $user): static
    {
        return $this->state(['tokenable_id' => $user->id]);
    }

    /** Stores a known secret, so the plain token is `<id>|<secret>`. */
    public function withSecret(#[SensitiveParameter] string $secret): static
    {
        return $this->state(['token' => hash('sha256', $secret)]);
    }

    public function abilities(TokenAbility ...$abilities): static
    {
        return $this->state(['abilities' => array_column($abilities, 'value')]);
    }

    public function adjustedGlobally(): static
    {
        return $this->state(['mirrors_global_permissions' => false]);
    }

    /** @param array<string, mixed> $grant */
    public function onPage(Page $page, array $grant): static
    {
        return $this->state(['mirrors_page_access' => false])->afterCreating(
            static fn (ApiToken $token) => $token->pageAccesses()->create(['page_id' => $page->id, ...$grant]),
        );
    }

    public function withoutPages(): static
    {
        return $this->state(['mirrors_page_access' => false]);
    }
}
