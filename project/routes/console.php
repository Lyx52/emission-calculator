<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The ATD feed is republished in the early morning; refresh once it is out
Schedule::command('gtfs:import')
    ->dailyAt('07:30')
    ->timezone('Europe/Riga')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/gtfs-import.log'));
