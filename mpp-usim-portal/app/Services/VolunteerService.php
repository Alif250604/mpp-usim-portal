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
            $this->requireActive($admin, User::ROLE_ADMIN);

            if ($slots < 1 || $slots < $this->lockedCapacityCount($program)) {
                throw new InvalidTransitionException('Slots cannot be lower than the number of students already registered.');
            }

            $program->slots = $slots;
            $program->save();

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
