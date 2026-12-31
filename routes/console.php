<?php

use Illuminate\Support\Facades\Schedule;

// Daily database backup at 02:30 (needs the cPanel cron job for `schedule:run`,
// or a daily cron that runs `php artisan cpi:backup` directly — see DEPLOY.md).
Schedule::command('cpi:backup')->dailyAt('02:30')->withoutOverlapping();

// Old deletion markers are only needed by pages that stayed open; trim monthly.
Schedule::command('cpi:prune-tombstones')->monthly();

// The activity log keeps one year unless CRM_ACTIVITY_DAYS says otherwise.
Schedule::command('cpi:prune-activity')->monthly();
