<?php

namespace App\Services;

use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use App\Exceptions\Domain\AlreadyRegisteredException;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\ProgramFullException;
use App\Exceptions\Domain\RegistrationClosedException;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\Concerns\ChecksActor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Volunteer registration with capacity safety (blueprint "Register for a
 * volunteer program"). Every capacity-changing operation takes the same
 * program-row lock FIRST, then uses locking (current) reads for the
 * registrations — never a stale REPEATABLE READ snapshot.
 */
class VolunteerService
{
    use ChecksActor;

    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function register(User $student, int $programId): VolunteerRegistration
    {
        try {
            return DB::transaction(function () use ($student, $programId) {
                $program = VolunteerProgram::query()->whereKey($programId)->lockForUpdate()->firstOrFail();
                $student = $this->requireActive($student, User::ROLE_STUDENT);

                if ($program->status !== ProgramStatus::Open || $program->deadlineHasPassed()) {
                    throw new RegistrationClosedException;
                }

                $existing = VolunteerRegistration::query()
                    ->where('program_id', $program->getKey())
                    ->where('user_id', $student->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($existing && $existing->status !== RegistrationStatus::Cancelled) {
                    throw new AlreadyRegisteredException;
                }

                $taken = $this->lockedCapacityCount($program);

                if ($taken >= $program->slots) {
                    throw new ProgramFullException;
                }

                if ($existing) {
                    // Reuse the unique student/program row (capacity was re-checked above).
                    $registration = $existing;
                    $registration->forceFill([
                        'status' => RegistrationStatus::Registered,
                        'registered_at' => now(),
                    ])->save();
                    $from = RegistrationStatus::Cancelled->value;
                } else {
                    $registration = new VolunteerRegistration;
                    $registration->forceFill([
                        'program_id' => $program->getKey(),
                        'user_id' => $student->getKey(),
                        'status' => RegistrationStatus::Registered,
                        'registered_at' => now(),
                    ])->save();
                    $from = null;
                }

                AuditLogger::log($student, 'volunteer_registered', $registration, array_filter([
                    'program_id' => $program->getKey(),
                    'from_status' => $from,
                    'to_status' => RegistrationStatus::Registered->value,
                ]));
                $this->notifications->notify($student, 'volunteer_registered', [
                    'entity_type' => 'volunteer_program',
                    'entity_id' => $program->getKey(),
                ]);

                return $registration;
            });
        } catch (UniqueConstraintViolationException) {
            // uq_registration_student_program: a concurrent duplicate insert.
            throw new AlreadyRegisteredException;
        }
    }

    /** Capacity reduction must not go below the places already taken. */
    public function updateSlots(User $admin, int $programId, int $slots): VolunteerProgram
    {
        return DB::transaction(function () use ($admin, $programId, $slots) {
            $program = VolunteerProgram::query()->whereKey($programId)->lockForUpdate()->firstOrFail();
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);

            if ($program->status === ProgramStatus::Completed) {
                throw new InvalidTransitionException('A completed program can no longer be changed.');
            }
            if ($slots < 1 || $slots < $this->lockedCapacityCount($program)) {
                throw new InvalidTransitionException('Slots cannot be lower than the number of students already registered.');
            }

            $program->slots = $slots;
            $program->save();

            AuditLogger::log($admin, 'volunteer_program_slots_changed', $program, ['program_id' => $program->getKey()]);

            return $program;
        });
    }

    /** VOL-01: an administrator creates a program; it opens for registration immediately. */
    public function createProgram(User $admin, array $data): VolunteerProgram
    {
        return DB::transaction(function () use ($admin, $data) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);

            $program = new VolunteerProgram($data);
            $program->forceFill(['created_by' => $admin->getKey(), 'status' => ProgramStatus::Open])->save();

            AuditLogger::log($admin, 'volunteer_program_created', $program, [
                'program_id' => $program->getKey(),
                'to_status' => ProgramStatus::Open->value,
            ]);

            return $program;
        });
    }

    /**
     * Program states (blueprint): open -> closed -> completed, and open -> completed
     * once the event date has been reached. Closing stops new registrations;
     * existing registrations are kept.
     */
    public function changeProgramStatus(User $admin, int $programId, ProgramStatus $expected, ProgramStatus $to): VolunteerProgram
    {
        return DB::transaction(function () use ($admin, $programId, $expected, $to) {
            $program = VolunteerProgram::query()->whereKey($programId)->lockForUpdate()->firstOrFail();
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);

            if ($program->status !== $expected) {
                throw new \App\Exceptions\Domain\StaleRecordException;
            }

            $allowed = match ($program->status) {
                ProgramStatus::Open => $to === ProgramStatus::Closed
                    || ($to === ProgramStatus::Completed && $program->eventDateReached()),
                ProgramStatus::Closed => $to === ProgramStatus::Completed,
                ProgramStatus::Completed => false,
            };

            if (! $allowed) {
                throw new InvalidTransitionException($to === ProgramStatus::Completed && $program->status === ProgramStatus::Open
                    ? 'An open program can be marked completed only on or after its event date. Close registration first if needed.'
                    : 'This status change is not allowed.');
            }

            $from = $program->status;
            $program->status = $to;
            $program->save();

            AuditLogger::log($admin, 'volunteer_program_'.$to->value, $program, [
                'program_id' => $program->getKey(),
                'from_status' => $from->value,
                'to_status' => $to->value,
            ]);

            return $program;
        });
    }

    /** Places taken (registered + attended), read with FOR UPDATE. */
    private function lockedCapacityCount(VolunteerProgram $program): int
    {
        return VolunteerRegistration::query()
            ->where('program_id', $program->getKey())
            ->whereIn('status', array_map(fn ($s) => $s->value, VolunteerProgram::CAPACITY_STATUSES))
            ->lockForUpdate()
            ->get(['registration_id'])
            ->count();
    }
}
