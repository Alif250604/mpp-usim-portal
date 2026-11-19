<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lobby cards (20 Nov 2026): the student home and the admin dashboard share one card; a gold edge marks waiting work. */
class HomeAndDashboardCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_cards_show_only_their_own_status(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        Proposal::factory()->for($student, 'user')->status(ProposalStatus::RevisionRequested)->create();
        LetterheadRequest::factory()->create(['user_id' => $student->user_id]);
        LetterheadRequest::factory()->count(3)->create(['user_id' => $other->user_id]);

        $html = $this->actingAs($student)->get(route('student.home'))->assertOk()
            ->assertSee('submitted · 1 needs revision')
            ->assertSee('Open my proposals')
            ->getContent();

        // Same cards as the dashboard; only the proposal card asks for action, and other students' records are not counted.
        $this->assertSame(1, substr_count($html, 'dash-tile is-waiting'));
        $this->assertMatchesRegularExpression('#Letterhead requests</h2>\s*<div class="stat-value">1</div>#', $html);
    }

    public function test_dashboard_marks_only_queues_with_waiting_work(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('is-waiting', false);

        Proposal::factory()->create();
        $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'dash-tile is-waiting'));
        $this->assertStringContainsString('btn btn-primary btn-sm stretched-link">Review proposals', $html);
    }
}
