<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cleaning photos are only kept for 30 days. Needs the Hostinger cron job that runs schedule:run.
Schedule::command('hms:prune-cleaning-photos')->dailyAt('03:00');
