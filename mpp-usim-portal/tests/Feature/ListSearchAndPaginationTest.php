<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OpensProposalPhase;
use Tests\TestCase;

/** Decision 34: a search bar and a sliding 10-page pager on every list of records. */
class ListSearchAndPaginationTest extends TestCase
{
    use OpensProposalPhase;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openProposalPhase();
    }

    /** $count proposals for one student, oldest first, so the first one ends up on the last page. */
    private function proposals(User $student, int $count, array $state = []): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $at = now()->subMinutes(1000 - $i);
            Proposal::factory()->create($state + [
                'user_id' => $student->user_id,
                'title' => sprintf('Programme %03d', $i),
                'submitted_at' => $at,
                'last_submitted_at' => $at,
            ]);
        }
    }

    public function test_search_finds_a_record_from_another_page_case_insensitively(): void
    {
        $student = User::factory()->create();
        $this->proposals($student, 25);
        // Oldest, so on page 3 of the newest-first list.
        Proposal::query()->where('title', 'Programme 001')->update(['title' => 'Malam Zebra Kebudayaan']);

        $this->actingAs($student)->get(route('proposals.index'))
            ->assertOk()->assertSee('Search my event proposals')->assertDontSee('Malam Zebra Kebudayaan');

        $this->get(route('proposals.index', ['q' => 'zEBRA kebud']))
            ->assertOk()
            ->assertSee('Malam Zebra Kebudayaan')
            ->assertDontSee('Programme 002')
            ->assertSee('1 record matches')
            ->assertSee('Clear search');
    }

    public function test_search_never_shows_records_the_user_may_not_view(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Proposal::factory()->create(['user_id' => $other->user_id, 'title' => 'Hidden Gala Night']);
        EAduan::factory()->create(['user_id' => $other->user_id, 'title' => 'Hidden Gala complaint']);

        $this->actingAs($me)->get(route('proposals.index', ['q' => 'gala']))
            ->assertOk()->assertDontSee('Hidden Gala Night')->assertSee('No event proposals match');
        $this->get(route('aduan.index', ['q' => 'gala']))
            ->assertOk()->assertDontSee('Hidden Gala complaint')->assertSee('No E-Aduan reports match');
    }

    public function test_empty_result_has_a_clear_state_and_a_way_back(): void
    {
        $student = User::factory()->create();
        $this->proposals($student, 3);

        $this->actingAs($student)->get(route('proposals.index', ['q' => 'nothing like this']))
            ->assertOk()
            ->assertSee('No event proposals match “nothing like this”', false)
            ->assertSee('href="'.route('proposals.index').'"', false)
            ->assertDontSee('No proposals yet');
    }

    public function test_wildcards_are_literal_and_overlong_search_is_refused(): void
    {
        $student = User::factory()->create();
        $this->proposals($student, 2);

        $this->actingAs($student)->get(route('proposals.index', ['q' => '%']))->assertOk()->assertDontSee('Programme 001');
        $this->get(route('proposals.index', ['q' => '_']))->assertOk()->assertDontSee('Programme 001');
        $this->get(route('proposals.index', ['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
    }

    public function test_page_eleven_is_reachable_and_the_pager_slides(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();
        // 15 per page on the admin queue: 180 proposals = 12 pages.
        $this->proposals($student, 180, ['status' => ProposalStatus::Approved]);

        $first = $this->actingAs($admin)->get(route('admin.proposals.index', ['status' => 'approved']))->assertOk();
        $first->assertSee('Page 1 of 12')
            ->assertSee('<span class="page-link" aria-disabled="true">Previous</span>', false)
            ->assertSee('page=10', false)->assertDontSee('page=11', false);

        $page11 = $this->get(route('admin.proposals.index', ['status' => 'approved', 'page' => 11]))->assertOk();
        // Newest first: page 11 holds proposals 030..016.
        $page11->assertSee('Programme 030')->assertSee('Programme 016')->assertDontSee('Programme 031')
            ->assertSee('Page 11 of 12')
            ->assertSee('<span class="page-link" aria-current="page"><span class="visually-hidden">Page </span>11</span>', false)
            ->assertSee('page=12', false)->assertSee('page=3', false)->assertDontSee('page=2"', false);
        $this->assertSame(10, substr_count($page11->getContent(), '<span class="visually-hidden">Page </span>'));

        $this->get(route('admin.proposals.index', ['status' => 'approved', 'page' => 12]))->assertOk()
            ->assertSee('Programme 001')
            ->assertSee('<span class="page-link" aria-disabled="true">Next</span>', false);
    }

    public function test_page_links_keep_the_search_and_filters_and_a_new_search_starts_on_page_one(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();
        $this->proposals($student, 40, ['status' => ProposalStatus::Approved]);
        Proposal::factory()->create(['user_id' => $student->user_id, 'title' => 'Programme rejected one', 'status' => ProposalStatus::Rejected]);

        $res = $this->actingAs($admin)->get(route('admin.proposals.index', ['status' => 'approved', 'q' => 'programme', 'page' => 2]))->assertOk();
        $res->assertDontSee('Programme rejected one')->assertSee('Page 2 of 3');
        $html = $res->getContent();
        $this->assertStringContainsString('status=approved', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*q=programme[^"]*page=3/', $html);
        // The search form keeps the filters as hidden fields and has no page field.
        $this->assertStringContainsString('<input type="hidden" name="status" value="approved">', $html);
        $this->assertDoesNotMatchRegularExpression('/name="page"/', $html);

        // Sorting is unchanged by the search: oldest decision-waiting first in "open", newest first otherwise.
        $this->get(route('admin.proposals.index', ['status' => 'approved', 'q' => 'programme']))
            ->assertSeeInOrder(['Programme 040', 'Programme 039', 'Programme 038']);
    }

    public function test_a_page_past_the_end_shows_the_last_page(): void
    {
        $student = User::factory()->create();
        $this->proposals($student, 12);

        $this->actingAs($student)->get(route('proposals.index', ['q' => 'programme', 'page' => 9]))
            ->assertOk()->assertSee('Programme 001')->assertSee('Page 2 of 2');
    }

    public function test_admin_search_matches_applicant_name_and_visible_labels(): void
    {
        $admin = User::factory()->admin()->create();
        $alice = User::factory()->create(['first_name' => 'Nur Aisyah', 'last_name' => 'Binti Kamal']);
        Proposal::factory()->create(['user_id' => $alice->user_id, 'title' => 'Futsal Cup', 'status' => ProposalStatus::Approved]);
        Proposal::factory()->create(['title' => 'Debate Night', 'status' => ProposalStatus::Rejected]);

        $this->actingAs($admin)->get(route('admin.proposals.index', ['status' => 'all', 'q' => 'aisyah binti']))
            ->assertSee('Futsal Cup')->assertDontSee('Debate Night');
        $this->get(route('admin.proposals.index', ['status' => 'all', 'q' => 'rejected']))
            ->assertSee('Debate Night')->assertDontSee('Futsal Cup');

        // Letterhead requests by reference number.
        $lh = LetterheadRequest::factory()->create();
        LetterheadRequest::factory()->create();
        $this->get(route('admin.letterheads.index', ['tab' => 'all', 'q' => '#'.$lh->request_id]))
            ->assertOk()->assertSee('1 record matches');
    }

    public function test_every_list_has_a_labelled_search_bar_and_handles_no_match(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        app(NotificationService::class)->notify($student, 'volunteer_registered', ['entity_type' => 'volunteer_program', 'entity_id' => 1]);

        $lists = [
            [$student, 'proposals.index', 'Search my event proposals'],
            [$student, 'aduan.index', 'Search my E-Aduan reports'],
            [$student, 'letterheads.index', 'Search my letterhead requests'],
            [$student, 'volunteer.index', 'Search volunteer programs'],
            [$student, 'announcements.index', 'Search announcements'],
            [$student, 'notifications.index', 'Search notifications'],
            [$admin, 'admin.proposals.index', 'Search event proposals'],
            [$admin, 'admin.aduan.index', 'Search E-Aduan reports'],
            [$admin, 'admin.letterheads.index', 'Search letterhead requests'],
            [$admin, 'admin.volunteer.index', 'Search volunteer programs'],
            [$admin, 'admin.announcements.index', 'Search announcements'],
            [$admin, 'admin.email.index', 'Search e-mails to students'],
            [$admin, 'audit.index', 'Search the audit log'],
            [$owner, 'owner.verifications.index', 'Search pending registrations'],
            [$owner, 'owner.users.index', 'Search users'],
        ];

        foreach ($lists as [$user, $route, $label]) {
            $this->actingAs($user)->get(route($route))->assertOk()->assertSee($label);
            $this->get(route($route, ['q' => 'zzqx-no-such-record']))->assertOk()
                ->assertSee('match “zzqx-no-such-record”', false)->assertSee('Clear search');
        }

        // Notification wording is searchable.
        $this->actingAs($student)->get(route('notifications.index', ['q' => 'volunteer registration']))
            ->assertOk()->assertSee('Your volunteer registration was recorded.');
    }
}
