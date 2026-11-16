<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Models\User;

/** Synthetic reports. @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EAduan> */
class EAduanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Sample report '.fake()->unique()->numberBetween(100, 999),
            'description' => fake()->sentence(12),
            'category' => fake()->randomElement(['Facilities', 'Safety and security', 'Feedback and suggestions']),
            'location' => fake()->randomElement(['Sample Block A', 'Sample Library', null]),
            'priority' => AduanPriority::Medium,
            'status' => AduanStatus::Open,
        ];
    }
}
