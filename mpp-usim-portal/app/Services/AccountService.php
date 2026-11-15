<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Account status changes made by the System Owner. All changes happen inside a
 * transaction with a row lock so that two owner actions cannot overwrite each other.
 */
class AccountService
{
    /**
     * Approve or reject a pending registration (OWN-03 / AUTH-04).
     *
     * @throws StaleAccountException when the account is no longer pending
     */
    public function decideRegistration(User $owner, int $userId, string $decision): User
    {
        return DB::transaction(function () use ($owner, $userId, $decision) {
            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->status !== User::STATUS_PENDING) {
                throw new StaleAccountException($user);
            }

            if ($decision === 'approve') {
                $user->status = User::STATUS_ACTIVE;
                $this->assignPortalIdIfNeeded($user);
                $action = 'account_approved';
            } elseif ($decision === 'reject') {
                $user->status = User::STATUS_REJECTED;
                $action = 'account_rejected';
            } else {
                throw new RuntimeException('Unknown decision.');
            }

            $user->save();

            AuditLogger::log($owner, $action, $user, array_filter([
                'role' => $user->role,
                'from' => User::STATUS_PENDING,
                'to' => $user->status,
                'portal_id' => $user->portal_id,
            ]));

            return $user;
        });
    }

    /**
     * Change the status of an existing (non-pending) account (OWN-05).
     *
     * @throws StaleAccountException when the status changed since the owner loaded the page
     */
    public function changeStatus(User $owner, int $userId, string $expectedStatus, string $newStatus): User
    {
        return DB::transaction(function () use ($owner, $userId, $expectedStatus, $newStatus) {
            /** @var User $user */
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($user->status !== $expectedStatus) {
                throw new StaleAccountException($user);
            }

            if (! in_array($newStatus, self::allowedTargets($user), true)) {
                throw new InvalidArgumentException('This status change is not allowed.');
            }

            $from = $user->status;
            $user->status = $newStatus;

            if ($newStatus === User::STATUS_ACTIVE) {
                $this->assignPortalIdIfNeeded($user);
            }

            $user->save();

            if ($newStatus !== User::STATUS_ACTIVE) {
                // End any open sessions so access stops immediately.
                DB::table('sessions')->where('user_id', $user->getKey())->delete();
            }

            AuditLogger::log($owner, 'account_status_changed', $user, array_filter([
                'role' => $user->role,
                'from' => $from,
                'to' => $newStatus,
                'portal_id' => $user->portal_id,
            ]));

            return $user;
        });
    }

    /**
     * Statuses the owner may move an account to from the Manage users screen.
     * Pending accounts go through verification instead, and owner accounts
     * cannot be changed here (prevents the owner locking themselves out).
     *
     * @return list<string>
     */
    public static function allowedTargets(User $user): array
    {
        if ($user->role === User::ROLE_OWNER || $user->status === User::STATUS_PENDING) {
            return [];
        }

        return match ($user->status) {
            User::STATUS_ACTIVE => [User::STATUS_SUSPENDED],
            User::STATUS_SUSPENDED => [User::STATUS_ACTIVE],
            User::STATUS_REJECTED => [User::STATUS_ACTIVE],
            default => [],
        };
    }

    private function assignPortalIdIfNeeded(User $user): void
    {
        if ($user->role !== User::ROLE_STUDENT && ! $user->portal_id) {
            $user->portal_id = User::nextPortalId($user->role);
        }
    }
}
