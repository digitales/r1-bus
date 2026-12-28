<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// At night, when a save is unlikely to be under way: the command may not share the app's locks.
Schedule::command('bus:delete-old-emails')->dailyAt('03:30');
