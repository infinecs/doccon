<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:purge-trash')->daily();

// The lock expires by itself in case a file makes the command crash.
Schedule::command('app:index-document-content')->everyFifteenMinutes()->withoutOverlapping(30);

Schedule::command('app:remind-approvers')->dailyAt('08:00');

Schedule::command('app:remind-reviews')->dailyAt('08:00');
