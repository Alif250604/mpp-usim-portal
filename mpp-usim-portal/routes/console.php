<?php

use Illuminate\Support\Facades\Schedule;

// Retention: temporary data only, 7 days (decided 16 Nov 2026). Runs when the
// Laravel scheduler runs (`php artisan schedule:run` every minute via cron /
// Windows Task Scheduler, or `php artisan schedule:work` during development).
Schedule::command('portal:prune-temporary')->dailyAt('03:00')->timezone('Asia/Kuala_Lumpur');

// MPP announcement and volunteer e-mails (decision 30, 24 Nov 2026): start due sends and queue
// the next batch within the daily cap. withoutOverlapping: one run at a time.
Schedule::command('portal:send-broadcasts')->everyMinute()->withoutOverlapping(10);
