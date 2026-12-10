<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A pending booking holds its slot for 15 or 30 minutes. After that the slot
// is free again, so mark the old row cancelled and keep it.
Schedule::command('bookings:expire-holds')->everyMinute();
