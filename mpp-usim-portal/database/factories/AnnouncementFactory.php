<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Enums\AnnouncementStatus;
use App\Models\User;

/** Synthetic notices. @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Announcement> */
class AnnouncementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'published_by' => User::factory()->admin(),
            'title' => 'Sample notice '.fake()->unique()->numberBetween(100, 999),
            'content' => fake()->paragraph(),
            'status' => AnnouncementStatus::Draft,
            'published_at' => null,
            'expires_at' => null,
        ];
    }

    public function published(?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => ['status' => AnnouncementStatus::Published, 'published_at' => $at ?? now()->subHour()]);
    }
}
