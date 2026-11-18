<?php

namespace App\Services;

use App\Models\User;
use App\Services\Concerns\ChecksActor;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Account changes by the System Owner (blueprint "Accounts" state rules).
 *
 *   pending -> active | rejected          (verification; sets verified_by/verified_at)
 *   active <-> suspended                  (owner only)
 *   rejected -> active                    (explicit, audited owner reconsideration;
 *                                          decision kept 16 Nov 2026, no automatic shortcut)
 *   rejected -> rejected + released       (owner releases matric/email after an impersonated
 *                                          registration; decision 17 Nov 2026; final)
 *   student <-> admin role change         (owner only; never grants/removes owner)
 *
 * Owner accounts cannot be changed through these operations, so at least one
 * active owner is always preserved. Each change locks the user row, checks the
 * expected state, and writes business change + audit (+ notification) together.
 */
class AccountService
{
    use ChecksActor;

    public function __construct(private readonly NotificationService $notifications)
    {
    }

    /** @throws StaleAccountException when the account is no longer pending */
    public function decideRegistration(User $owner, int $userId, string $decision): User
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Unknown decision.');
        }

        return DB::transaction(function () use ($owner, $userId, $decision) {
            $owner = $this->requireActive($owner, User::ROLE_OWNER);

            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->status !== User::STATUS_PENDING) {
                throw new StaleAccountException($user);
            }

            if ($decision === 'approve') {
                $this->requireConfirmedEmail($user);
                $user->status = User::STATUS_ACTIVE;
                $this->markVerified($user, $owner);
                $action = 'account_approved';
            } else {
                $user->status = User::STATUS_REJECTED;
                $action = 'account_rejected';
            }

            $user->save();

            AuditLogger::log($owner, $action, $user, [
                'role' => $user->role,
                'from_status' => User::STATUS_PENDING,
                'to_status' => $user->status,
            ]);

            if ($user->status === User::STATUS_ACTIVE) {
                $this->notifications->notify($user, 'account_verified', ['entity_type' => 'user', 'entity_id' => $user->getKey()]);
            }

            return $user;
        });
    }

    /** @throws StaleAccountException when the status changed since the owner loaded the page */
    public function changeStatus(User $owner, int $userId, string $expectedStatus, string $newStatus): User
    {
        return DB::transaction(function () use ($owner, $userId, $expectedStatus, $newStatus) {
            $owner = $this->requireActive($owner, User::ROLE_OWNER);

            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->status !== $expectedStatus) {
                throw new StaleAccountException($user);
            }

            if (! in_array($newStatus, self::allowedTargets($user), true)) {
                throw new InvalidArgumentException('This status change is not allowed.');
            }

            if ($newStatus === User::STATUS_ACTIVE) {
                $this->requireConfirmedEmail($user);
            }

            $from = $user->status;
            $user->status = $newStatus;

            if ($newStatus === User::STATUS_ACTIVE && $user->verified_by === null) {
                $this->markVerified($user, $owner);
            }

            $user->save();

            if ($newStatus !== User::STATUS_ACTIVE) {
                // End open sessions; EnsureAccountIsActive also blocks the next request.
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }

            AuditLogger::log($owner, 'account_status_changed', $user, [
                'role' => $user->role,
                'from_status' => $from,
                'to_status' => $newStatus,
            ]);

            if ($from === User::STATUS_SUSPENDED && $newStatus === User::STATUS_ACTIVE) {
                $this->notifications->notify($user, 'account_reactivated', ['entity_type' => 'user', 'entity_id' => $user->getKey()]);
            }

            return $user;
        });
    }

    /**
     * @throws StaleAccountException when the role changed since the owner loaded the page
     * @throws InvalidArgumentException when the change is not allowed
     */
    public function changeRole(User $owner, int $userId, string $expectedRole, string $newRole): User
    {
        return DB::transaction(function () use ($owner, $userId, $expectedRole, $newRole) {
            $owner = $this->requireActive($owner, User::ROLE_OWNER);

            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->role !== $expectedRole) {
                throw new StaleAccountException($user);
            }

            if (! in_array($newRole, self::allowedRoleTargets($user), true)) {
                throw new InvalidArgumentException('This role change is not allowed.');
            }

            // Students must have a matric number (also ck_users_student_matric).
            if ($newRole === User::ROLE_STUDENT && ! $user->matric_no) {
                throw new InvalidArgumentException('This account has no matric number, so it cannot become a student account.');
            }

            $from = $user->role;
            $user->role = $newRole;
            $user->save();

            // Permissions change with the role, so end open sessions.
            DB::table('sessions')->where('user_id', $user->getKey())->delete();

            AuditLogger::log($owner, 'account_role_changed', $user, [
                'from_role' => $from,
                'to_role' => $newRole,
            ]);
            $this->notifications->notify($user, 'account_role_changed', ['entity_type' => 'user', 'entity_id' => $user->getKey(), 'status' => $newRole]);

            return $user;
        });
    }

    /**
     * Release a REJECTED account's matric number and email so the genuine student can register
     * (review 17 Nov 2026: someone can register with another student's identifiers, and a
     * rejected row kept them blocked forever). Decision 17 Nov 2026: an explicit, audited Owner
     * action, used only after the Owner has confirmed the real student's identity through the
     * MPP's rule: a request from the student's own USIM email account. The rejected record and its audit history are kept; only its identifiers
     * are replaced by unusable placeholders. A released account can never be reactivated.
     *
     * @throws StaleAccountException when the account is no longer rejected or was already released
     * @throws InvalidArgumentException for owner accounts
     */
    public function releaseIdentifiers(User $owner, int $userId): User
    {
        return DB::transaction(function () use ($owner, $userId) {
            $owner = $this->requireActive($owner, User::ROLE_OWNER);

            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->role === User::ROLE_OWNER) {
                throw new InvalidArgumentException('Owner accounts cannot be changed here.');
            }
            // Rejected, or suspended: since 18 Nov 2026 student registrations are active at once, so
            // an impostor is first suspended by the Owner, then their identifiers are released.
            if (! in_array($user->status, [User::STATUS_REJECTED, User::STATUS_SUSPENDED], true) || $user->identifiersReleased()) {
                throw new StaleAccountException($user);
            }

            $id = $user->getKey();
            $user->forceFill([
                'email' => "released-{$id}@".User::RELEASED_EMAIL_DOMAIN,
                // Students must keep a non-empty matric (ck_users_student_matric); this one can never
                // match a real 7-digit matric number or be typed into registration.
                'matric_no' => $user->matric_no === null ? null : "RELEASED-{$id}",
                'remember_token' => null,
            ])->save();

            DB::table('sessions')->where('user_id', $id)->delete();

            // No identifiers in the audit details (they belong to the genuine student).
            AuditLogger::log($owner, 'account_identifiers_released', $user, [
                'role' => $user->role,
                'from_status' => $user->status,
                'to_status' => $user->status,
            ]);

            return $user;
        });
    }

    /** @return list<string> */
    public static function allowedRoleTargets(User $user): array
    {
        if ($user->role === User::ROLE_OWNER || $user->status === User::STATUS_PENDING || $user->identifiersReleased()) {
            return [];
        }

        return $user->role === User::ROLE_STUDENT ? [User::ROLE_ADMIN] : [User::ROLE_STUDENT];
    }

    /** @return list<string> */
    public static function allowedTargets(User $user): array
    {
        // A released account holds placeholder identifiers: reactivating it is never allowed.
        if ($user->role === User::ROLE_OWNER || $user->status === User::STATUS_PENDING || $user->identifiersReleased()) {
            return [];
        }

        return match ($user->status) {
            User::STATUS_ACTIVE => [User::STATUS_SUSPENDED],
            User::STATUS_SUSPENDED => [User::STATUS_ACTIVE],
            User::STATUS_REJECTED => [User::STATUS_ACTIVE],
            default => [],
        };
    }

    /**
     * Activation needs a confirmed address (decided by the researcher, 18 Nov 2026), so public
     * registration with someone else's e-mail can never become an active administrator.
     */
    private function requireConfirmedEmail(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw new InvalidArgumentException('This person has not confirmed their e-mail address yet, so the account cannot be activated. They can ask for a new confirmation link from the sign-in page.');
        }
    }

    /** verified_by/verified_at record the successful owner verification (set as a pair). */
    private function markVerified(User $user, User $owner): void
    {
        $user->forceFill(['verified_by' => $owner->getKey(), 'verified_at' => now()]);
    }
}
