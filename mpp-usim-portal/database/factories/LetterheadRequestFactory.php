<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\LetterheadStatus;
use App\Models\User;

/** Synthetic requests. @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\LetterheadRequest> */
class LetterheadRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'purpose' => 'Sample purpose for a sample recipient',
            'template_type' => fake()->randomElement(['general', 'sponsorship', 'invitation']),
            'date_needed' => now()->addDays(10)->toDateString(),
            'status' => LetterheadStatus::Pending,
        ];
    }
}
