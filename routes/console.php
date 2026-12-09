<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Unpaid online orders are also cancelled when the menu or a tracking page is opened; this keeps the
// board clean even when no one is browsing.
Schedule::command('online-orders:expire')->everyFiveMinutes();
