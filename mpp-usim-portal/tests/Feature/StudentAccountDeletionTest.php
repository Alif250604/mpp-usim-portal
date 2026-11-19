<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\AccountService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Decided by the researcher, 19 Nov 2026: a student can delete their own account from
 * Account settings. "Delete" closes and anonymises the account; records are kept.
 */
class StudentAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->student = User::factory()->create([
            'first_name' => 'Aisyah', 'last_name' => 'Rahman',
            'matric_no' => '1234567', 'email' => 'aisyah@raudah.usim.edu.my',
        ]);
    }

    private function deleteAccount(array $overrides = [])
    {
        return $this->actingAs($this->student)->post(route('account.destroy'), $overrides + [
            'password' => UserFactory::plainPassword(),
            'confirm_delete' => '1',
        ]);
    }

    public function test_every_role_has_a_settings_page_but_only_students_can_delete(): void
    {
        $this->actingAs($this->student)->get(route('student.home'))->assertSee(route('account.settings'));
        $this->get(route('account.settings'))->assertOk()
            ->assertSee('1234567')->assertSee('Delete my account');

        foreach ([User::factory()->admin()->create(), User::factory()->owner()->create()] as $other) {
            $this->actingAs($other)->get(route('account.settings'))->assertOk()->assertDontSee('Delete my account');
            $this->post(route('account.destroy'), ['password' => UserFactory::plainPassword(), 'confirm_delete' => '1'])->assertForbidden();
            $this->assertNull($other->fresh()->closed_at);
        }
    }

    public function test_deleting_signs_out_anonymises_and_blocks_sign_in(): void
    {
        DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $this->student->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->deleteAccount()->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Your account was deleted'));
        $this->assertGuest();

        $user = $this->student->fresh();
        $this->assertSame('Deleted student', $user->fullName());
        $this->assertSame('RELEASED-'.$user->user_id, $user->matric_no);
        $this->assertTrue($user->identifiersReleased());
        $this->assertSame(User::STATUS_SUSPENDED, $user->status);
        $this->assertNotNull($user->closed_at);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->user_id)->count());
        $this->assertSame([], AccountService::allowedTargets($user), 'can never be reactivated');

        $log = AuditLog::where('action_performed', 'account_deleted_by_student')->sole();
        $this->assertSame($user->user_id, (int) $log->user_id);
        $details = json_encode($log->details);
        foreach (['Aisyah', '1234567', 'aisyah@raudah'] as $personal) {
            $this->assertStringNotContainsString($personal, $details);
        }

        // Neither the old matric nor the old e-mail signs in any more.
        $this->post('/login', ['login' => '1234567', 'password' => UserFactory::plainPassword()])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => 'aisyah@raudah.usim.edu.my', 'password' => UserFactory::plainPassword()])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_records_are_kept_and_upcoming_volunteer_places_are_released(): void
    {
        $proposal = Proposal::factory()->create(['user_id' => $this->student->user_id, 'status' => ProposalStatus::Pending]);
        $report = EAduan::factory()->create(['user_id' => $this->student->user_id]);
        $upcoming = VolunteerProgram::factory()->create(['slots' => 1]);
        $past = VolunteerProgram::factory()->create(['event_date' => now()->subDays(3)->toDateString(), 'deadline' => now()->subDays(10)->toDateString()]);
        foreach ([[$upcoming, 'registered'], [$past, 'attended']] as [$program, $status]) {
            VolunteerRegistration::query()->insert(['program_id' => $program->program_id, 'user_id' => $this->student->user_id,
                'status' => $status, 'registered_at' => now()->subDays(12), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($this->student)->get(route('account.settings'))
            ->assertSee('1 event proposal not yet decided')
            ->assertSee('1 open E-Aduan report')
            ->assertSee('1 upcoming volunteer registration (will be cancelled)');

        $this->deleteAccount()->assertRedirect(route('login'));

        $this->assertSame($this->student->user_id, $proposal->fresh()->user_id);
        $this->assertSame(ProposalStatus::Pending, $proposal->fresh()->status, 'left for the MPP to decide');
        $this->assertNotNull($report->fresh());
        $this->assertSame('cancelled', VolunteerRegistration::where('program_id', $upcoming->program_id)->value('status')->value);
        $this->assertSame('attended', VolunteerRegistration::where('program_id', $past->program_id)->value('status')->value);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_cancelled']);
    }

    public function test_a_wrong_password_or_no_tick_changes_nothing(): void
    {
        $this->deleteAccount(['password' => 'Wrong-password-9'])->assertSessionHasErrors(['password' => 'That password is not correct.']);
        $this->deleteAccount(['confirm_delete' => null])->assertSessionHasErrors('confirm_delete');

        $this->assertAuthenticatedAs($this->student);
        $user = $this->student->fresh();
        $this->assertNull($user->closed_at);
        $this->assertSame('1234567', $user->matric_no);
        $this->assertSame(User::STATUS_ACTIVE, $user->status);
    }

    public function test_the_person_can_register_again_with_the_same_matric_and_email(): void
    {
        $this->deleteAccount();

        $this->post('/register', [
            'first_name' => 'Aisyah', 'role' => 'student', 'faculty' => 'FST', 'phone_no' => '0123456789', 'matric_no' => '1234567', 'email' => 'aisyah@raudah.usim.edu.my',
            'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x',
        ])->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'));

        $this->assertSame(2, User::where('role', 'student')->count());
        $this->assertNotSame($this->student->user_id, User::where('matric_no', '1234567')->value('user_id'));
    }

    public function test_the_owner_sees_the_account_as_deleted_by_the_student(): void
    {
        $owner = User::factory()->owner()->create();
        $this->deleteAccount();

        $this->actingAs($owner)->get(route('owner.users.index'))->assertSee('Deleted by student');
        $this->get(route('owner.users.show', $this->student))->assertOk()
            ->assertSee('Deleted by the student')->assertDontSee('Aisyah');
        $this->put(route('owner.users.status', $this->student), ['expected_status' => 'suspended', 'status' => 'active'])
            ->assertSessionHasErrors('status');
        $this->assertSame(User::STATUS_SUSPENDED, $this->student->fresh()->status);
    }
}
