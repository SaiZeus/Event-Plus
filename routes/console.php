<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expire pending orders after their five-minute payment deadline.
Schedule::command('orders:expire-pending')
    ->everyMinute()
    ->withoutOverlapping();
