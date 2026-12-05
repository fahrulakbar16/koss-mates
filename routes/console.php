<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:handle-tranfer-request')->dailyAt('02:10')->withoutOverlapping();

Schedule::command('billing:create-monthly')
    ->dailyAt('07:00')
    ->withoutOverlapping();

Schedule::command('billing:send-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping();

// Laporan penghuni yang masa sewanya habis 7 hari ke depan, dikirim ke WA admin
Schedule::command('rental:send-expiring-report --days=7')
    ->weeklyOn(1, '08:00')
    ->withoutOverlapping();
