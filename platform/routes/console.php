<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// one cPanel cron runs `php artisan schedule:run` every minute (see ARCHITECTURE.md §3)
\Illuminate\Support\Facades\Schedule::command('fp:prune-leads')->dailyAt('03:15')->withoutOverlapping();
