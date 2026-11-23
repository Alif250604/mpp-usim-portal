<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Retention for TEMPORARY data only (decided 16 Nov 2026: 1 week maximum).
 *
 * Removes, once older than config('portal.retention.temporary_days'):
 *  - notifications that the recipient has already read
 *  - expired sign-in sessions
 *  - orphaned upload files in private storage that NO attachment row or
 *    issued letterhead references (left behind if the app crashed between
 *    storing a file and committing its row)
 *
 * It never deletes business records, audit logs, unread notifications or any
 * referenced file. Use --dry-run to see what would be removed.
 */
class PruneTemporaryData extends Command
{
    protected $signature = 'portal:prune-temporary {--dry-run : Report what would be removed without deleting}';

    protected $description = 'Delete temporary data older than the retention period (read notifications, expired sessions, orphaned files)';

    /** Only these private-storage folders hold portal uploads (config portal.uploads keys). */
    private const UPLOAD_FOLDERS = ['proposal', 'e_aduan', 'letterhead_request', 'letterhead_issued', 'template_document'];

    public function handle(): int
    {
        $days = (int) config('portal.retention.temporary_days', 7);
        $cutoff = now()->subDays($days);
        $dry = (bool) $this->option('dry-run');

        // 1. Read notifications older than the cutoff (unread ones are kept).
        $notifications = DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', $cutoff);
        $notificationCount = $dry ? $notifications->count() : $notifications->delete();

        // 2. Sessions with no activity since the cutoff.
        $sessions = DB::table('sessions')->where('last_activity', '<', $cutoff->getTimestamp());
        $sessionCount = $dry ? $sessions->count() : $sessions->delete();

        // 3. Orphaned files: unreferenced AND older than the cutoff (so in-flight uploads are never touched).
        $disk = Storage::disk(config('portal.storage_disk'));
        $orphanCount = 0;

        foreach (self::UPLOAD_FOLDERS as $folder) {
            foreach ($disk->allFiles($folder) as $path) {
                if ($disk->lastModified($path) >= $cutoff->getTimestamp()) {
                    continue;
                }

                // Template documents keep every version, including replaced and hidden ones.
                $referenced = Attachment::where('storage_path', $path)->exists()
                    || DB::table('letterhead_requests')->where('file_path', $path)->exists()
                    || DB::table('template_documents')->where('storage_path', $path)->exists();

                if (! $referenced) {
                    $orphanCount++;
                    if (! $dry) {
                        $disk->delete($path);
                    }
                }
            }
        }

        $verb = $dry ? 'Would remove' : 'Removed';
        $this->info("{$verb} (older than {$days} days): {$notificationCount} read notification(s), {$sessionCount} expired session(s), {$orphanCount} orphaned file(s).");

        return self::SUCCESS;
    }
}
