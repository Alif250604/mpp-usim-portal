<?php

namespace App\Services;

use App\Enums\AduanStatus;
use App\Enums\LetterheadStatus;
use App\Enums\ProgramStatus;
use App\Enums\ProposalStatus;
use App\Enums\RegistrationStatus;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\Concerns\ChecksActor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A student deletes their own account (decided by the researcher, 19 Nov 2026).
 *
 * "Delete" = close and anonymise, never a row deletion, because records must be preserved:
 * - the name becomes "Deleted student"; the matric number and e-mail are replaced with the same
 *   unusable placeholders as an Owner release, so the person can register again later;
 * - the password is replaced with a random one nobody knows; every session ends;
 * - status becomes suspended and closed_at is set, so the account can never sign in or be
 *   reactivated (AccountService::allowedTargets() refuses released accounts);
 * - upcoming volunteer registrations are cancelled so the places are released;
 * - proposals, letterheads, E-Aduan reports, attachments, notifications and audit history stay
 *   linked to the account for the MPP's records.
 */
class AccountClosureService
{
    use ChecksActor;

    /**
     * Work still in progress, shown before the student confirms.
     *
     * @return array{proposals:int, letterheads:int, reports:int, volunteer:int}
     */
    public function openItems(User $student): array
    {
        return [
            'proposals' => Proposal::where('user_id', $student->getKey())
                ->whereIn('status', [ProposalStatus::Pending->value, ProposalStatus::UnderReview->value, ProposalStatus::RevisionRequested->value])
                ->count(),
            'letterheads' => LetterheadRequest::where('user_id', $student->getKey())
                ->where('status', LetterheadStatus::Pending->value)->count(),
            'reports' => EAduan::where('user_id', $student->getKey())
                ->whereIn('status', [AduanStatus::Open->value, AduanStatus::InProgress->value])->count(),
            'volunteer' => $this->upcomingRegistrations($student)->count(),
        ];
    }

    public function close(User $student): User
    {
        return DB::transaction(function () use ($student) {
            $student = $this->requireActive($student, User::ROLE_STUDENT);

            // Release upcoming volunteer places first. Lock order matches VolunteerService:
            // the program row, then the registration row.
            foreach ($this->upcomingRegistrations($student)->get() as $registration) {
                VolunteerProgram::whereKey($registration->program_id)->lockForUpdate()->first();
                $registration = VolunteerRegistration::whereKey($registration->getKey())->lockForUpdate()->first();

                if ($registration && $registration->status === RegistrationStatus::Registered) {
                    $registration->status = RegistrationStatus::Cancelled;
                    $registration->save();

                    AuditLogger::log($student, 'volunteer_cancelled', $registration, [
                        'program_id' => $registration->program_id,
                        'from_status' => RegistrationStatus::Registered->value,
                        'to_status' => RegistrationStatus::Cancelled->value,
                        'via' => 'account_deleted',
                    ]);
                }
            }

            /** @var User $user */
            $user = User::whereKey($student->getKey())->lockForUpdate()->firstOrFail();
            $id = $user->getKey();
            $oldPhoto = $user->profile_photo_path;

            $user->forceFill([
                'first_name' => 'Deleted',
                'last_name' => 'student',
                'email' => "released-{$id}@".User::RELEASED_EMAIL_DOMAIN,
                // Students keep a non-empty matric (ck_users_student_matric); this can never match
                // a real 7-digit matric number, so the person can register again later.
                'matric_no' => "RELEASED-{$id}",
                'phone_no' => null,
                'profile_photo_path' => null,
                'password_hash' => Str::random(64),
                'remember_token' => null,
                'status' => User::STATUS_SUSPENDED,
                'closed_at' => now(),
            ])->save();

            DB::table('sessions')->where('user_id', $id)->delete();

            // The picture is personal data with no record value: remove the file once committed.
            if ($oldPhoto !== null) {
                DB::afterCommit(fn () => app(\App\Services\Files\AttachmentService::class)->disk()->delete($oldPhoto));
            }
            DB::table('password_reset_tokens')->where('email', $student->email)->delete();

            // No name, matric or e-mail in the audit details.
            AuditLogger::log($user, 'account_deleted_by_student', $user, [
                'role' => User::ROLE_STUDENT,
                'from_status' => User::STATUS_ACTIVE,
                'to_status' => User::STATUS_SUSPENDED,
            ]);

            return $user;
        });
    }

    /** Registered (not attended) places for programs that have not happened yet. */
    private function upcomingRegistrations(User $student)
    {
        $today = now()->setTimezone(config('app.display_timezone'))->toDateString();

        return VolunteerRegistration::query()
            ->where('user_id', $student->getKey())
            ->where('status', RegistrationStatus::Registered->value)
            ->whereHas('program', fn ($q) => $q->where('status', '!=', ProgramStatus::Completed->value)
                ->whereDate('event_date', '>', $today));
    }
}
