<?php

use App\Support\Vitim;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// one cPanel cron runs `php artisan schedule:run` every minute (see ARCHITECTURE.md §3)
Schedule::command('fp:prune-leads')->dailyAt('03:15')->withoutOverlapping();
// CRM: task reminders + alerts for uncontacted requests and unanswered offers
Schedule::command('fp:crm-alerts')->everyTenMinutes()->withoutOverlapping();
// queued e-mails (retried with back-off when SMTP fails): a short worker each minute, no daemon needed on cPanel
Schedule::command('queue:work --stop-when-empty --tries=5 --max-time=50')->everyMinute()->withoutOverlapping();
// SEO Inspector (brief §18): nightly analysis of every public page; links to other sites re-checked every 7 days
Schedule::command('fp:seo-inspect')->dailyAt('04:40')->withoutOverlapping();
// Partner AI (brief §14): knowledge index rebuilt from the published site each night; conversations deleted after the retention period
Schedule::command('fp:ai-index')->dailyAt('05:10')->withoutOverlapping();
Schedule::command('fp:ai-prune')->dailyAt('03:25')->withoutOverlapping();
Schedule::command('fp:prospects-prune')->dailyAt('03:35')->withoutOverlapping();
Schedule::command('fp:prune-job-applications')->dailyAt('03:45')->withoutOverlapping();
// automatic prospecting: checked every morning (09:20 Romania, winter), runs every N days (default 3)
Schedule::command('fp:prospects-digest')->dailyAt('07:20')->withoutOverlapping(60);

// VITIM AI panel: hourly signal (versions, free disk space). Does nothing without VITIM_CONNECTION_CODE.
Schedule::call(function () {
    if (Vitim::connected()) {
        Cache::forever('fp.vitim.heartbeat', ['at' => now()->toIso8601String(), 'ok' => Vitim::heartbeat()]);
    }
})->hourly()->name('vitim-semnal')->withoutOverlapping(5);

// heartbeat: the dashboard (brief §31 "Starea integrărilor") shows when the scheduler last ran
Schedule::call(fn () => Cache::forever('fp.scheduler.heartbeat', now()->toIso8601String()))
    ->everyFiveMinutes()->name('fp-heartbeat');
