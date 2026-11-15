<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\ProgramStatus;
use App\Models\User;

/** Synthetic programs. @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\VolunteerProgram> */
class VolunteerProgramFactory extends Factory
{
    public function definition(): array
    {
        return [
            'created_by' => User::factory()->admin(),
            'title' => 'Sample volunteer programme '.fake()->unique()->numberBetween(100, 999),
            'description' => fake()->paragraph(),
            'venue' => 'Sample Hall',
            'event_date' => now()->addDays(30)->toDateString(),
            'slots' => 10,
            'deadline' => now()->addDays(20)->toDateString(),
            'status' => ProgramStatus::Open,
        ];
    }
}
