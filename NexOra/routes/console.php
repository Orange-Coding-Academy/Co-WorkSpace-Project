<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reminder:create-daily')->hourly();

// Unpaid bookings expire 1 hour after they are created
Schedule::command('bookings:expire-unpaid')->everyMinute();
