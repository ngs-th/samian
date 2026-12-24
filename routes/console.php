<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Removes expired login and switch counter rows (E01-REQ-39). Self-hosted installs must run the scheduler.
Schedule::command('samian:cache-prune-expired')->everyMinute()->withoutOverlapping();
