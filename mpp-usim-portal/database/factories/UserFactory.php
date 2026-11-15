<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'matric_no' => (string) fake()->unique()->numerify('12#####'),
            'portal_id' => null,
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => static::$password ??= Hash::make('password'),
            'role' => User::ROLE_STUDENT,
            'status' => User::STATUS_ACTIVE,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_PENDING]);
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function admin(?string $portalId = null): static
    {
        return $this->state(fn () => [
            'role' => User::ROLE_ADMIN,
            'matric_no' => null,
            'portal_id' => $portalId ?? 'ADM'.fake()->unique()->numerify('9###'),
        ]);
    }

    public function owner(?string $portalId = null): static
    {
        return $this->state(fn () => [
            'role' => User::ROLE_OWNER,
            'matric_no' => null,
            'portal_id' => $portalId ?? 'OWN'.fake()->unique()->numerify('9###'),
        ]);
    }
}
