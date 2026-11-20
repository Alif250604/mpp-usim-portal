<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\ProposalStatus;
use App\Models\ProposalPhase;
use App\Models\User;

/** Synthetic event proposals. @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Proposal> */
class ProposalFactory extends Factory
{
    public function definition(): array
    {
        $submitted = now()->subDays(fake()->numberBetween(1, 20));

        return [
            'user_id' => User::factory(),
            'title' => 'Sample programme '.fake()->unique()->numberBetween(100, 999),
            'description' => fake()->paragraph(),
            'category' => fake()->randomElement(['Academic', 'Community', 'Sports', 'Religious']),
            'budget' => fake()->randomFloat(2, 0, 5000),
            'event_date' => now()->addDays(fake()->numberBetween(20, 90))->toDateString(),
            'venue' => fake()->randomElement(['Dewan Sample A', 'Sample Hall B', 'Sample Field C']),
            'phase_id' => fn () => ProposalPhase::query()->orderBy('phase_id')->value('phase_id'),
            'status' => ProposalStatus::Pending,
            'submission_version' => 1,
            'submitted_at' => $submitted,
            'last_submitted_at' => $submitted,
        ];
    }

    public function status(ProposalStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
