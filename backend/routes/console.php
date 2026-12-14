<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('audio:cleanup')->hourly()->withoutOverlapping();

Schedule::command('daily-quizzes:generate')->hourly()->withoutOverlapping(30)
    ->when(fn () => config('daily-quizzes.owner_id') && config('services.deezer.enabled'));
