<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('flexcube:sync-apporteurs')
    ->everyThirtyMinutes()
    ->withoutOverlapping(25)
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/flexcube-sync-apporteurs.log'));

Schedule::command('flexcube:sync-prets')
    ->dailyAt('06:00')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/flexcube-sync-prets.log'));
