<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Synthetic users only. There is NO committed default password: a random one
 * is generated once per PHP process; tests read it with plainPassword().
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    private static ?string $plainPassword = null;

    private static ?string $hash = null;

    public static function plainPassword(): string
    {
        return self::$plainPassword ??= 'T'.Str::password(15, symbols: false).'9';
    }

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'matric_no' => (string) fake()->unique()->numerify('9######'),
            'faculty' => fake()->randomElement(\App\Support\Faculty::codes()),
            'phone_no' => '01'.fake()->numerify('########'),
            'email' => 'test.'.Str::lower(Str::random(10)).'@raudah.usim.edu.my',
            'password_hash' => self::$hash ??= Hash::make(self::plainPassword()),
            'role' => User::ROLE_STUDENT,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ];
    }

    /** Registered but has not opened the e-mail verification link yet. */
    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_PENDING]);
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role' => User::ROLE_ADMIN,
            'matric_no' => null,
            'email' => 'admin.'.Str::lower(Str::random(10)).'@usim.edu.my',
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn () => [
            'role' => User::ROLE_OWNER,
            'matric_no' => null,
            'email' => 'owner.'.Str::lower(Str::random(10)).'@usim.edu.my',
        ]);
    }

    public function verifiedBy(User $owner): static
    {
        return $this->state(fn () => ['verified_by' => $owner->getKey(), 'verified_at' => now()]);
    }
}
