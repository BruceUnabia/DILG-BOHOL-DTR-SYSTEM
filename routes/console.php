<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('photos:transfer-to-drive --scheduled')->weeklyOn(0, '01:00')->timezone('Asia/Manila')->withoutOverlapping();
Schedule::command('photos:maintain-drive')->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
