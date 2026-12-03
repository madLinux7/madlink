<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => AccountRole::Employee,
            'account_owner_id' => fn () => (
                User::query()->whereIn('role', ['owner', 'superadmin'])->value('id')
                ?? User::factory()->owner()->create()->id
            ),
            'is_active' => true,
        ];
    }

    #[\Override]
    public function configure(): static
    {
        return $this->withGlobalPermissions([
            'legal_create' => true,
            'legal_edit' => true,
            'legal_delete' => true,
        ]);
    }

    /** @param array<string, bool> $permissions */
    public function withGlobalPermissions(array $permissions): static
    {
        return $this->afterCreating(function (User $user) use ($permissions): void {
            $user->setRelation('globalPermissions', $user->globalPermissions()->updateOrCreate([], $permissions));
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function superadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AccountRole::Superadmin,
            'account_owner_id' => null,
            'is_active' => true,
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AccountRole::Owner,
            'account_owner_id' => null,
        ]);
    }

    public function employee(User $owner): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AccountRole::Employee,
            'account_owner_id' => $owner->id,
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AccountRole::Employee,
            'is_active' => false,
        ])->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ]);
    }
}
