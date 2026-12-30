<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Removes expired login and switch counter rows (E01-REQ-39). Self-hosted installs must run the scheduler.
// The overlap lock expires after 5 minutes if a run is killed. The default is 24 hours, which would stop the cleanup for a day.
Schedule::command('samian:cache-prune-expired')->everyMinute()->withoutOverlapping(5);

// Removes expired session rows in small batches (E01-REQ-40). Web requests no longer delete old sessions.
Schedule::command('samian:session-prune-expired')->everyFiveMinutes()->withoutOverlapping(5);

// Generates monthly recurring "รอจ่าย" items per active tenant (E02-REQ-09, AD-13).
Schedule::command('samian:generate-recurring')->monthlyOn(1, '01:00')->timezone('Asia/Bangkok')->withoutOverlapping(5);
