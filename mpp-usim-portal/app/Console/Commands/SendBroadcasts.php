<?php

namespace App\Console\Commands;

use App\Services\BroadcastService;
use Illuminate\Console\Command;

/**
 * Runs every minute from the scheduler (decision 30): starts due MPP e-mails, hands e-mails to
 * the queue within the daily cap and marks finished sends. The queue worker does the sending.
 */
class SendBroadcasts extends Command
{
    protected $signature = 'portal:send-broadcasts';

    protected $description = 'Start scheduled MPP announcement and volunteer e-mails and queue the next batch within the daily cap';

    public function handle(BroadcastService $broadcasts): int
    {
        $s = $broadcasts->processDue();
        $this->info("Started {$s['started']}, cancelled {$s['cancelled']} (item no longer available), queued {$s['queued']} e-mail(s), finished {$s['finished']}.");

        return self::SUCCESS;
    }
}
