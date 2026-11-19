<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\Files\AttachmentService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Decided by the researcher, 19 Nov 2026: full student biodata (name, matric number, faculty,
 * e-mail, phone number, optional profile picture) at registration and in Edit profile; existing
 * students complete it at their next sign-in; password change and "forgot password" in Settings.
 */
class StudentProfileAndFacultyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(config('portal.storage_disk'));
    }

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Aisyah', 'last_name' => 'Rahman', 'role' => 'student', 'faculty' => 'FKAB',
            'matric_no' => '1234567', 'email' => 'aisyah@raudah.usim.edu.my', 'phone_no' => '+60 12-345 6789',
            'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x',
        ], $overrides);
    }

    private function profile(User $user, array $overrides = []): array
    {
        return array_merge([
            'first_name' => $user->first_name, 'last_name' => $user->last_name, 'faculty' => $user->faculty ?? 'FST',
            'email' => $user->email, 'phone_no' => $user->phone_no ?? '0123456789',
        ], $overrides);
    }

    /** A genuine PNG (finfo detects image/png from its contents), optionally padded to a size. GD is not needed. */
    private function png(string $name = 'me.png', int $bytes = 0): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png');
        $data = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($path, $data.str_repeat("\0", max(0, $bytes - strlen($data))));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function disk()
    {
        return app(AttachmentService::class)->disk();
    }

    public function test_the_register_page_asks_for_the_full_biodata(): void
    {
        $page = $this->get(route('register'))->assertOk()
            ->assertSee('name="phone_no"', false)->assertSee('name="photo"', false)->assertSee('enctype="multipart/form-data"', false);
        foreach (\App\Support\Faculty::ALL as $code => $name) {
            $page->assertSee('value="'.$code.'"', false)->assertSee($name);
        }
        $this->assertCount(11, \App\Support\Faculty::ALL);
    }

    public function test_a_student_must_give_faculty_and_a_valid_phone_number(): void
    {
        $this->post('/register', $this->registration(['faculty' => '', 'phone_no' => '']))
            ->assertSessionHasErrors(['faculty' => 'Students must choose their faculty.', 'phone_no' => 'Students must enter their phone number.']);
        $this->post('/register', $this->registration(['faculty' => 'XYZ', 'phone_no' => '03-1234 5678']))
            ->assertSessionHasErrors(['faculty' => 'Choose a faculty from the list.', 'phone_no' => User::PHONE_RULE_MESSAGE]);
        $this->assertSame(0, User::count());

        $this->post('/register', $this->registration())->assertSessionHasNoErrors();
        $user = User::where('matric_no', '1234567')->sole();
        $this->assertSame('FKAB', $user->faculty);
        $this->assertSame('0123456789', $user->phone_no, 'normalised');
        $this->assertSame('012-345 6789', $user->phoneForDisplay());
        $this->assertNull($user->profile_photo_path, 'picture is optional');
    }

    public function test_a_picture_can_be_added_at_registration_and_only_images_are_accepted(): void
    {
        $this->post('/register', $this->registration(['photo' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors('photo');
        $this->post('/register', $this->registration(['photo' => $this->png('big.png', 3 * 1024 * 1024)]))
            ->assertSessionHasErrors('photo');
        $this->assertSame(0, User::count());

        $this->post('/register', $this->registration(['photo' => $this->png('me.png')]))->assertSessionHasNoErrors();
        $path = User::sole()->profile_photo_path;
        $this->assertStringStartsWith('avatar/', $path);
        $this->assertStringNotContainsString('me.png', $path, 'server-generated name');
        $this->disk()->assertExists($path);
    }

    public function test_an_admin_request_may_leave_faculty_and_phone_empty(): void
    {
        $this->post('/register', $this->registration(['role' => 'admin', 'faculty' => '', 'matric_no' => '', 'phone_no' => '']))
            ->assertSessionHasNoErrors();
        $admin = User::where('role', 'admin')->sole();
        $this->assertNull($admin->faculty);
        $this->assertNull($admin->phone_no);
    }

    public function test_an_existing_student_must_complete_the_profile_after_sign_in(): void
    {
        $student = User::factory()->create(['faculty' => null, 'phone_no' => null]);

        $this->actingAs($student)->get(route('student.home'))->assertRedirect(route('account.settings'));
        $this->get(route('proposals.index'))->assertRedirect(route('account.settings'));
        $this->get(route('account.settings'))->assertOk()->assertSee('Complete your profile (faculty and phone number)');

        // Faculty alone is not enough.
        $this->put(route('account.profile.update'), $this->profile($student, ['faculty' => 'DQ', 'phone_no' => '']))
            ->assertSessionHasErrors('phone_no');
        $this->put(route('account.profile.update'), $this->profile($student, ['faculty' => 'DQ', 'phone_no' => '011-2345 6789']))
            ->assertRedirect(route('account.settings'));

        $fresh = $student->fresh();
        $this->assertSame(['DQ', '01123456789'], [$fresh->faculty, $fresh->phone_no]);
        $this->actingAs($fresh)->get(route('student.home'))->assertOk();
    }

    public function test_admins_and_the_owner_are_never_asked_for_a_profile(): void
    {
        foreach ([User::factory()->admin()->create(['faculty' => null, 'phone_no' => null]), User::factory()->owner()->create(['faculty' => null, 'phone_no' => null])] as $user) {
            $this->actingAs($user)->get(route('home'))->assertRedirect();
            $this->get(route('account.settings'))->assertOk()->assertDontSee('My profile')->assertSee('Change password');
            $this->put(route('account.profile.update'), ['first_name' => 'X', 'faculty' => 'FST'])->assertForbidden();
        }
    }

    public function test_a_student_edits_the_biodata_but_not_the_matric_number(): void
    {
        $student = User::factory()->create(['first_name' => 'Aisyah', 'last_name' => 'Rahman', 'faculty' => 'FST', 'matric_no' => '1234567']);
        $email = $student->email;

        $this->actingAs($student)->get(route('account.settings'))->assertOk()
            ->assertSee('My profile')->assertSee('Save profile')->assertSee('value="1234567" class="form-control" readonly', false);

        $this->put(route('account.profile.update'), $this->profile($student, [
            'first_name' => '  Nur Aisyah ', 'last_name' => '', 'faculty' => 'FPSK', 'phone_no' => '019 888 7777',
            'matric_no' => '7654321', 'role' => 'admin', 'status' => 'suspended',
        ]))->assertRedirect(route('account.settings'))->assertSessionHas('success');

        $user = $student->fresh();
        $this->assertSame(['Nur Aisyah', null, 'FPSK', '0198887777'], [$user->first_name, $user->last_name, $user->faculty, $user->phone_no]);
        $this->assertSame(['1234567', $email, User::ROLE_STUDENT, User::STATUS_ACTIVE], [$user->matric_no, $user->email, $user->role, $user->status]);

        $log = AuditLog::where('action_performed', 'profile_updated')->sole();
        $this->assertEqualsCanonicalizing(['first_name', 'last_name', 'faculty', 'phone_no'], $log->details['fields']);
        foreach (['Aisyah', '0198887777', 'FPSK'] as $value) {
            $this->assertStringNotContainsString($value, json_encode($log->details));
        }
    }

    public function test_changing_the_email_needs_the_password_and_a_new_confirmation(): void
    {
        $student = User::factory()->create(['email' => 'old@raudah.usim.edu.my']);
        DB::table('password_reset_tokens')->insert(['email' => 'old@raudah.usim.edu.my', 'token' => Hash::make('x'), 'created_at' => now()]);
        Queue::fake();

        $this->actingAs($student)->put(route('account.profile.update'), $this->profile($student, ['email' => 'new@raudah.usim.edu.my']))
            ->assertSessionHasErrors(['current_password' => 'Enter your current password to change your e-mail address.']);
        $this->put(route('account.profile.update'), $this->profile($student, ['email' => 'new@raudah.usim.edu.my', 'current_password' => 'Wrong-pass-1']))
            ->assertSessionHasErrors(['current_password' => 'That password is not correct.']);
        $this->put(route('account.profile.update'), $this->profile($student, ['email' => 'new@gmail.com', 'current_password' => UserFactory::plainPassword()]))
            ->assertSessionHasErrors('email');
        $other = User::factory()->create();
        $this->put(route('account.profile.update'), $this->profile($student, ['email' => $other->email, 'current_password' => UserFactory::plainPassword()]))
            ->assertSessionHasErrors(['email' => 'This email address is already registered.']);
        $this->assertSame('old@raudah.usim.edu.my', $student->fresh()->email);

        $this->put(route('account.profile.update'), $this->profile($student, ['email' => ' New@Raudah.usim.edu.my ', 'current_password' => UserFactory::plainPassword()]))
            ->assertRedirect(route('verification.notice'));

        $user = $student->fresh();
        $this->assertSame('new@raudah.usim.edu.my', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'old@raudah.usim.edu.my')->count());
        Queue::assertPushed(\App\Jobs\SendAccountEmail::class);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'email_verification_sent']);

        // Until the new address is confirmed only the notice works; the matric number still signs in.
        $this->actingAs($user)->get(route('student.home'))->assertRedirect(route('verification.notice'));
    }

    public function test_a_student_can_replace_and_remove_the_picture_which_only_they_and_the_mpp_see(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student)->put(route('account.profile.update'), $this->profile($student, ['photo' => $this->png('a.png')]))
            ->assertSessionHasNoErrors();
        $first = $student->fresh()->profile_photo_path;
        $this->disk()->assertExists($first);

        $this->put(route('account.profile.update'), $this->profile($student, ['photo' => $this->png('b.png')]));
        $second = $student->fresh()->profile_photo_path;
        $this->assertNotSame($first, $second);
        $this->disk()->assertMissing($first);

        $this->get(route('account.photo', $student))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->admin()->create())->get(route('account.photo', $student))->assertOk();
        $this->actingAs(User::factory()->owner()->create())->get(route('account.photo', $student))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('account.photo', $student))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('account.photo', $student->user_id + 999))->assertNotFound();

        $this->actingAs($student->fresh())->put(route('account.profile.update'), $this->profile($student->fresh(), ['remove_photo' => '1']));
        $this->assertNull($student->fresh()->profile_photo_path);
        $this->disk()->assertMissing($second);
        $this->get(route('account.photo', $student))->assertNotFound();
        $this->assertSame(['profile_photo'], AuditLog::where('action_performed', 'profile_updated')->latest('timestamp')->first()->details['fields']);
    }

    public function test_change_password_in_settings(): void
    {
        $student = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other-phone', 'user_id' => $student->user_id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($student)->put(route('account.password.update'), ['current_password' => 'Wrong-pass-1', 'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x'])
            ->assertSessionHasErrorsIn('passwordForm', ['current_password' => 'That password is not correct.']);
        $this->put(route('account.password.update'), ['current_password' => UserFactory::plainPassword(), 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrorsIn('passwordForm', 'password');
        $this->assertTrue(Hash::check(UserFactory::plainPassword(), $student->fresh()->password_hash));

        $this->put(route('account.password.update'), ['current_password' => UserFactory::plainPassword(), 'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x'])
            ->assertRedirect(route('account.settings'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('Baharu2026x', $student->fresh()->password_hash));
        $this->assertSame(0, DB::table('sessions')->where('id', 'other-phone')->count(), 'other devices signed out');
        $this->assertAuthenticatedAs($student);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'password_changed']);
    }

    public function test_password_and_delete_forms_stay_folded_until_asked_for_or_an_error(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->get(route('account.settings'))->assertOk()
            ->assertSee('class="collapse " id="password-panel"', false)
            ->assertSee('class="collapse " id="delete-panel"', false)
            ->assertSee('data-bs-target="#password-panel"', false)
            ->assertSee('data-bs-target="#delete-panel"', false);

        $this->from(route('account.settings'))->put(route('account.password.update'), ['current_password' => 'Wrong-pass-1', 'password' => 'Baharu2026x', 'password_confirmation' => 'Baharu2026x']);
        $this->get(route('account.settings'))->assertSee('class="collapse show" id="password-panel"', false)
            ->assertSee('class="collapse " id="delete-panel"', false);

        $this->from(route('account.settings'))->post(route('account.destroy'), ['password' => 'Wrong-pass-1']);
        $this->get(route('account.settings'))->assertSee('class="collapse show" id="delete-panel"', false);
    }

    public function test_forgot_password_from_settings_sends_a_link_and_signs_out(): void
    {
        Queue::fake();
        $student = User::factory()->create();

        $this->actingAs($student)->get(route('account.settings'))->assertSee('Send me a reset link');
        $this->post(route('account.password.forgot'))->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'password reset link'));
        $this->assertGuest();
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', $student->email)->count());
        Queue::assertPushed(\App\Jobs\SendAccountEmail::class, fn ($job) => true);
    }

    public function test_deleting_the_account_removes_phone_and_picture(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student)->put(route('account.profile.update'), $this->profile($student, ['photo' => $this->png('a.png')]));
        $path = $student->fresh()->profile_photo_path;

        $this->actingAs($student->fresh())->post(route('account.destroy'), ['password' => UserFactory::plainPassword(), 'confirm_delete' => '1'])
            ->assertRedirect(route('login'));

        $user = $student->fresh();
        $this->assertNull($user->phone_no);
        $this->assertNull($user->profile_photo_path);
        $this->disk()->assertMissing($path);
    }

    public function test_volunteer_pages_show_the_students_biodata(): void
    {
        $program = VolunteerProgram::factory()->create();
        $student = User::factory()->create(['faculty' => 'FEM', 'matric_no' => '1234567', 'phone_no' => '0123456789']);

        $this->actingAs($student)->get(route('volunteer.show', $program))->assertOk()
            ->assertSee('You are registering as')->assertSee('Faculty of Economics and Muamalat (FEM)')->assertSee('012-345 6789');

        VolunteerRegistration::query()->insert(['program_id' => $program->program_id, 'user_id' => $student->user_id,
            'status' => 'registered', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.volunteer.show', $program))->assertOk()
            ->assertSee('<th scope="col">Faculty</th>', false)->assertSee('>FEM<', false)->assertSee('012-345 6789');
    }
}
