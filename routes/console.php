<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('photos:transfer-to-drive')
    ->weeklyOn(config('dtr.photos.drive_transfer_day'), config('dtr.photos.drive_transfer_time'))
    ->withoutOverlapping();
