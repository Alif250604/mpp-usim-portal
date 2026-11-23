<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Journey 1 AUTH-04 and Journey 7 OWN-01 .. OWN-06, TC-04, TC-14, blueprint check 3. */
class OwnerAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->owner()->create();
    }

    public function test_owner_sees_pending_registrations_queue(): void
    {
        $pending = User::factory()->pending()->create(['first_name' => 'Hakim']);

        $this->actingAs($this->owner)->get(route('owner.verifications.index'))
            ->assertOk()->assertSee('Hakim')->assertSee('>Review<span', false);

        $this->get(route('owner.verifications.show', $pending))
            ->assertOk()->assertSee('Requested role')->assertSee('Approve account')->assertSee('Reject registration');
    }

    public function test_empty_queue_shows_empty_state(): void
    {
        $this->actingAs($this->owner)->get(route('owner.verifications.index'))->assertSee('No pending registrations');
    }

    public function test_owner_approves_student_who_can_then_sign_in(): void
    {
        $student = User::factory()->pending()->create(['matric_no' => '1234567']);

        $this->actingAs($this->owner)
            ->post(route('owner.verifications.decide', $student), ['decision' => 'approve'])
            ->assertRedirect(route('owner.verifications.index'))
            ->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('active', $student->status);
        $this->assertSame($this->owner->user_id, $student->verified_by);
        $this->assertNotNull($student->verified_at);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->owner->user_id,
            'action_performed' => 'account_approved',
            'target_entity' => 'user',
            'target_id' => $student->user_id,
        ]);
        $this->assertSame(1, UserNotification::where('user_id', $student->user_id)->where('type', 'account_verified')->count());

        $this->post('/logout');
        $this->post('/login', ['login' => '1234567', 'password' => $this->pw()]);
        $this->assertAuthenticatedAs($student);
    }

    public function test_tc04_owner_approves_admin_request_who_then_signs_in_with_email(): void
    {
        $admin = User::factory()->pending()->create(['role' => 'admin', 'matric_no' => null, 'email' => 'hakim@usim.edu.my']);

        $this->actingAs($this->owner)
            ->post(route('owner.verifications.decide', $admin), ['decision' => 'approve'])
            ->assertSessionHas('success');

        $this->assertSame('active', $admin->refresh()->status);

        $this->post('/logout');
        $this->post('/login', ['login' => 'hakim@usim.edu.my', 'password' => $this->pw()]);
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_owner_rejects_registration_without_setting_verification_fields(): void
    {
        $student = User::factory()->pending()->create();

        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $student), ['decision' => 'reject']);

        $student->refresh();
        $this->assertSame('rejected', $student->status);
        $this->assertNull($student->verified_by);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'account_rejected', 'target_id' => $student->user_id]);
    }

    public function test_decision_is_required(): void
    {
        $student = User::factory()->pending()->create();

        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $student), [])->assertSessionHasErrors('decision');

        $this->assertSame('pending', $student->refresh()->status);
    }

    public function test_already_decided_account_shows_latest_state_instead_of_deciding_again(): void
    {
        $student = User::factory()->create();

        $this->actingAs($this->owner)
            ->post(route('owner.verifications.decide', $student), ['decision' => 'reject'])
            ->assertRedirect(route('owner.users.show', $student))
            ->assertSessionHas('warning');

        $this->assertSame('active', $student->refresh()->status);
        $this->assertSame(0, AuditLog::where('action_performed', 'account_rejected')->count());
    }

    public function test_suspended_owner_cannot_verify_accounts(): void
    {
        $student = User::factory()->pending()->create();
        $this->actingAs($this->owner);
        $this->owner->forceFill(['status' => 'suspended'])->save();

        $this->post(route('owner.verifications.decide', $student), ['decision' => 'approve'])->assertRedirect(route('login'));

        $this->assertSame('pending', $student->refresh()->status);
    }

    public function test_owner_suspends_and_reactivates_an_account(): void
    {
        $student = User::factory()->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.status', $student), ['expected_status' => 'active', 'status' => 'suspended'])
            ->assertRedirect(route('owner.users.show', $student));
        $this->assertSame('suspended', $student->refresh()->status);

        $this->put(route('owner.users.status', $student), ['expected_status' => 'suspended', 'status' => 'active']);
        $this->assertSame('active', $student->refresh()->status);

        $this->assertSame(2, AuditLog::where('action_performed', 'account_status_changed')->where('target_id', $student->user_id)->count());
    }

    public function test_stale_status_change_is_refused(): void
    {
        $student = User::factory()->status('suspended')->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.status', $student), ['expected_status' => 'active', 'status' => 'suspended'])
            ->assertSessionHas('warning');

        $this->assertSame(0, AuditLog::where('action_performed', 'account_status_changed')->count());
    }

    public function test_owner_account_cannot_be_changed_from_manage_users(): void
    {
        $this->actingAs($this->owner)
            ->put(route('owner.users.status', $this->owner), ['expected_status' => 'active', 'status' => 'suspended'])
            ->assertSessionHasErrors('status');

        $this->assertSame('active', $this->owner->refresh()->status);
    }

    public function test_owner_promotes_student_to_admin(): void
    {
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->actingAs($this->owner)
            ->put(route('owner.users.role', $student), ['expected_role' => 'student', 'role' => 'admin'])
            ->assertRedirect(route('owner.users.show', $student))
            ->assertSessionHas('success');

        $this->assertSame('admin', $student->refresh()->role);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'account_role_changed', 'target_id' => $student->user_id]);

        $this->post('/logout');
        $this->post('/login', ['login' => '1234567', 'password' => $this->pw()]);
        $this->get(route('home'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_without_matric_cannot_become_student(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.role', $admin), ['expected_role' => 'admin', 'role' => 'student'])
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $admin->refresh()->role);
    }

    public function test_owner_role_can_never_be_granted_or_removed(): void
    {
        $student = User::factory()->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.role', $student), ['expected_role' => 'student', 'role' => 'owner'])
            ->assertSessionHasErrors('role');
        $this->put(route('owner.users.role', $this->owner), ['expected_role' => 'owner', 'role' => 'admin'])
            ->assertSessionHasErrors('role');

        $this->assertSame('student', $student->refresh()->role);
        $this->assertSame('owner', $this->owner->refresh()->role);
    }

    public function test_stale_role_change_is_refused(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.role', $admin), ['expected_role' => 'student', 'role' => 'admin'])
            ->assertSessionHas('warning');

        $this->assertSame(0, AuditLog::where('action_performed', 'account_role_changed')->count());
    }

    public function test_pending_account_role_cannot_be_changed(): void
    {
        $pending = User::factory()->pending()->create();

        $this->actingAs($this->owner)
            ->put(route('owner.users.role', $pending), ['expected_role' => 'student', 'role' => 'admin'])
            ->assertSessionHasErrors('role');

        $this->assertSame('student', $pending->refresh()->role);
    }

    public function test_manage_users_search_and_filters(): void
    {
        // Fixed surnames and e-mails: the search also matches those, and Faker's random surnames
        // include "Zulauf", which made this test fail now and then (17 Nov 2026).
        User::factory()->create(['first_name' => 'Zulaikha', 'last_name' => 'Ahmad', 'email' => 'zulaikha.ahmad@raudah.usim.edu.my']);
        User::factory()->admin()->create(['first_name' => 'Badrul', 'last_name' => 'Hisham', 'email' => 'badrul.hisham@usim.edu.my']);

        $this->actingAs($this->owner);
        $this->get(route('owner.users.index', ['q' => 'Zula']))->assertSee('Zulaikha')->assertDontSee('Badrul');
        $this->get(route('owner.users.index', ['role' => 'admin']))->assertSee('Badrul')->assertDontSee('Zulaikha');
    }

    public function test_tc14_students_and_admins_cannot_open_owner_routes(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $pending = User::factory()->pending()->create();

        foreach ([$student, $admin] as $user) {
            $this->actingAs($user);
            $this->get(route('owner.dashboard'))->assertForbidden();
            $this->get(route('owner.verifications.index'))->assertForbidden();
            $this->post(route('owner.verifications.decide', $pending), ['decision' => 'approve'])->assertForbidden();
            $this->put(route('owner.users.status', $student), ['expected_status' => 'active', 'status' => 'suspended'])->assertForbidden();
            $this->put(route('owner.users.role', $student), ['expected_role' => 'student', 'role' => 'admin'])->assertForbidden();
        }

        $this->assertSame('pending', $pending->refresh()->status);
        $this->assertSame('active', $student->refresh()->status);
    }

    public function test_role_dashboards_are_separated(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($student)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('student.home'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_audit_log_visible_to_owner_and_admin_but_not_students(): void
    {
        $student = User::factory()->pending()->create();
        $this->actingAs($this->owner)->post(route('owner.verifications.decide', $student), ['decision' => 'approve']);
        $log = AuditLog::where('action_performed', 'account_approved')->firstOrFail();

        $this->get(route('audit.index'))->assertOk()->assertSee('Account approved');
        $this->get(route('audit.show', $log))->assertOk()->assertSee($this->owner->fullName())->assertSee($student->fullName());

        $this->actingAs(User::factory()->admin()->create())->get(route('audit.index'))->assertOk();
        $this->actingAs($student->refresh())->get(route('audit.index'))->assertForbidden();
        $this->get(route('audit.show', $log))->assertForbidden();
    }

    public function test_audit_entries_never_contain_passwords(): void
    {
        $this->post('/register', [
            'first_name' => 'Nur', 'last_name' => 'Iman', 'role' => 'student', 'faculty' => 'FST', 'phone_no' => '0123456789', 'matric_no' => '1239999',
            'email' => 'nur@raudah.usim.edu.my', 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x',
        ]);

        foreach (AuditLog::all() as $log) {
            $this->assertStringNotContainsString('Secret123x', json_encode($log->details));
        }
    }

    public function test_registration_details_are_escaped_on_owner_screens(): void
    {
        $pending = User::factory()->pending()->create(['first_name' => '<script>alert(1)</script>']);

        $this->actingAs($this->owner)->get(route('owner.verifications.show', $pending))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
