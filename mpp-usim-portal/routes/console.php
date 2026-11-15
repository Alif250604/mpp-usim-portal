<?php

use Illuminate\Support\Facades\Schedule;

// Retention: temporary data only, 7 days (decided 16 Nov 2026). Runs when the
// Laravel scheduler runs (`php artisan schedule:run` every minute via cron /
// Windows Task Scheduler, or `php artisan schedule:work` during development).
Schedule::command('portal:prune-temporary')->dailyAt('03:00')->timezone('Asia/Kuala_Lumpur');
