<?php

namespace App\Services;

use App\Enums\AnnouncementStatus;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\StaleRecordException;
use App\Models\Announcement;
use App\Models\User;
use App\Services\Concerns\ChecksActor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Announcements (blueprint "Other module states"): draft -> published -> archived.
 *
 * - published_at is set once, at publication; editing published content keeps it.
 * - Expiry hides a notice from the feed without any background status update.
 * - No restore/re-publish of archived notices in this version.
 * - Every write locks the row, checks the state the editor was looking at, and
 *   is audited (thesis 4.3.2: announcement changes are logged).
 */
class AnnouncementService
{
    use ChecksActor;

    /** @param array{title:string,content:string,expires_at?:?Carbon} $data */
    public function create(User $admin, array $data, bool $publish): Announcement
    {
        return DB::transaction(function () use ($admin, $data, $publish) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $now = now();

            if ($publish) {
                $this->assertExpiryInFuture($data['expires_at'] ?? null, $now);
            }

            $announcement = new Announcement;
            $announcement->forceFill([
                'title' => $data['title'],
                'content' => $data['content'],
                'expires_at' => $data['expires_at'] ?? null,
                'published_by' => $admin->getKey(),
                'status' => $publish ? AnnouncementStatus::Published : AnnouncementStatus::Draft,
                'published_at' => $publish ? $now : null,
                'revision' => 1,
            ])->save();

            AuditLogger::log($admin, $publish ? 'announcement_published' : 'announcement_created', $announcement, [
                'to_status' => $announcement->status->value,
            ]);

            return $announcement;
        });
    }

    /**
     * Edit a draft or a published notice. $expectedRevision is the revision the editor
     * loaded; it is compared under the row lock, so two administrators cannot silently
     * overwrite each other, even within the same second (review finding 3: updated_at
     * has one-second precision). Passing $publish=true on a draft publishes it in the same step.
     */
    public function update(User $admin, int $id, int $expectedRevision, array $data, bool $publish = false): Announcement
    {
        return DB::transaction(function () use ($admin, $id, $expectedRevision, $data, $publish) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $announcement = Announcement::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($announcement->revision !== $expectedRevision) {
                throw new StaleRecordException;
            }
            if ($announcement->status === AnnouncementStatus::Archived) {
                throw new InvalidTransitionException('Archived announcements cannot be edited.');
            }

            $from = $announcement->status;
            $announcement->forceFill([
                'title' => $data['title'],
                'content' => $data['content'],
                'expires_at' => $data['expires_at'] ?? null,
            ]);

            if ($publish && $from === AnnouncementStatus::Draft) {
                $announcement->status = AnnouncementStatus::Published;
                $announcement->published_at = now();
            }

            if ($announcement->status === AnnouncementStatus::Published) {
                $this->assertExpiryInFuture($announcement->expires_at, $announcement->published_at);
            }

            if (! $announcement->isDirty()) {
                return $announcement; // nothing changed: no new revision, no audit entry
            }

            $announcement->revision = $announcement->revision + 1;
            $announcement->save();

            AuditLogger::log($admin, $from !== $announcement->status ? 'announcement_published' : 'announcement_updated', $announcement, [
                'from_status' => $from->value,
                'to_status' => $announcement->status->value,
            ]);

            return $announcement;
        });
    }

    public function archive(User $admin, int $id, AnnouncementStatus $expectedStatus): Announcement
    {
        return DB::transaction(function () use ($admin, $id, $expectedStatus) {
            $admin = $this->requireActive($admin, User::ROLE_ADMIN);
            $announcement = Announcement::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($announcement->status !== $expectedStatus) {
                throw new StaleRecordException;
            }
            if ($announcement->status !== AnnouncementStatus::Published) {
                throw new InvalidTransitionException('Only published announcements can be archived.');
            }

            $announcement->status = AnnouncementStatus::Archived;
            $announcement->revision = $announcement->revision + 1; // an open edit form becomes stale
            $announcement->save();

            AuditLogger::log($admin, 'announcement_archived', $announcement, [
                'from_status' => AnnouncementStatus::Published->value,
                'to_status' => AnnouncementStatus::Archived->value,
            ]);

            return $announcement;
        });
    }

    /** A published notice must not already be expired (also ck_announcements_expiry). */
    private function assertExpiryInFuture(?Carbon $expiresAt, ?Carbon $publishedAt): void
    {
        if ($expiresAt !== null && $expiresAt->lte($publishedAt ?? now())) {
            throw new InvalidArgumentException('The expiry date must be after the publication time.');
        }
    }
}
