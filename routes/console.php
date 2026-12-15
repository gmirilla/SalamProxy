<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rebuild the "needs customer data" queue every night, outside working hours.
Schedule::command('naicom:refresh-data-gaps')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
