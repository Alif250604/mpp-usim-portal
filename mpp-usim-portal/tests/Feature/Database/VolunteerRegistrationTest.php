<?php

namespace Tests\Feature\Database;

use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Exceptions\Domain\AlreadyRegisteredException;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\NotPermittedException;
use App\Exceptions\Domain\ProgramFullException;
use App\Exceptions\Domain\RegistrationClosedException;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\VolunteerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Blueprint checks 11 (sequential), 12 and 16. Parallel version: ConcurrencyTest. */
class VolunteerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private VolunteerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(VolunteerService::class);
    }

    public function test_registers_once_and_duplicates_are_refused(): void
    {
        $program = VolunteerProgram::factory()->create();
        $student = User::factory()->create();

        $registration = $this->service->register($student, $program->program_id);
        $this->assertSame(RegistrationStatus::Registered, $registration->status);
        $this->assertDatabaseHas('audit_logs', ['action_performed' => 'volunteer_registered', 'target_entity' => 'volunteer_registration']);

        $this->expectException(AlreadyRegisteredException::class);
        $this->service->register($student, $program->program_id);
    }

    public function test_full_program_refuses_and_cancelled_rows_do_not_use_capacity(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 2]);
        [$a, $b, $c] = User::factory()->count(3)->create()->all();

        $this->service->register($a, $program->program_id);
        $regB = $this->service->register($b, $program->program_id);

        try {
            $this->service->register($c, $program->program_id);
            $this->fail('Program should be full');
        } catch (ProgramFullException) {
        }

        // A cancellation (no UI yet; set directly) frees a place.
        $regB->forceFill(['status' => RegistrationStatus::Cancelled])->save();
        $this->service->register($c, $program->program_id);
        $this->assertSame(2, $program->capacityRegistrations()->count());
    }

    /** Check 12: a cancelled row is reused (unique pair) and capacity is checked again. */
    public function test_cancelled_registration_is_reactivated_in_place_after_capacity_check(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 1]);
        [$a, $b] = User::factory()->count(2)->create()->all();

        $regA = $this->service->register($a, $program->program_id);
        $regA->forceFill(['status' => RegistrationStatus::Cancelled])->save();
        $this->service->register($b, $program->program_id); // takes the only place

        try {
            $this->service->register($a, $program->program_id);
            $this->fail('Reactivation must respect capacity');
        } catch (ProgramFullException) {
        }

        VolunteerRegistration::where('user_id', $b->user_id)->first()->forceFill(['status' => RegistrationStatus::Cancelled])->save();
        $again = $this->service->register($a, $program->program_id);

        $this->assertSame($regA->registration_id, $again->registration_id, 'same row reused');
        $this->assertSame(1, VolunteerRegistration::where('program_id', $program->program_id)->where('user_id', $a->user_id)->count());
    }

    /** Check 16: the deadline is an inclusive Kuala Lumpur date (UTC+8). */
    public function test_deadline_is_inclusive_until_midnight_kuala_lumpur(): void
    {
        $program = VolunteerProgram::factory()->create(['deadline' => '2026-12-01', 'event_date' => '2026-12-10']);

        // 23:59:59 on 1 Dec in KL = 15:59:59 UTC on 1 Dec -> still open.
        $this->travelTo(Carbon::parse('2026-12-01 15:59:59', 'UTC'));
        $this->service->register(User::factory()->create(), $program->program_id);

        // 00:00:00 on 2 Dec in KL = 16:00:00 UTC on 1 Dec -> closed, although the UTC date is still 1 Dec.
        $this->travelTo(Carbon::parse('2026-12-01 16:00:00', 'UTC'));
        $this->expectException(RegistrationClosedException::class);
        $this->service->register(User::factory()->create(), $program->program_id);
    }

    public function test_closed_program_and_non_students_cannot_register(): void
    {
        $closed = VolunteerProgram::factory()->create(['status' => ProgramStatus::Closed]);
        try {
            $this->service->register(User::factory()->create(), $closed->program_id);
            $this->fail('Closed program');
        } catch (RegistrationClosedException) {
        }

        $this->expectException(NotPermittedException::class);
        $this->service->register(User::factory()->admin()->create(), VolunteerProgram::factory()->create()->program_id);
    }

    public function test_capacity_cannot_be_reduced_below_places_taken(): void
    {
        $program = VolunteerProgram::factory()->create(['slots' => 3]);
        $admin = User::factory()->admin()->create();
        foreach (User::factory()->count(2)->create() as $s) {
            $this->service->register($s, $program->program_id);
        }

        $this->service->updateSlots($admin, $program->program_id, 2);
        $this->expectException(InvalidTransitionException::class);
        $this->service->updateSlots($admin, $program->program_id, 1);
    }
}
