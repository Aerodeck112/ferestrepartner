<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// one cPanel cron runs `php artisan schedule:run` every minute (see ARCHITECTURE.md §3)
\Illuminate\Support\Facades\Schedule::command('fp:prune-leads')->dailyAt('03:15')->withoutOverlapping();
// CRM: task reminders + alerts for uncontacted requests and unanswered offers
\Illuminate\Support\Facades\Schedule::command('fp:crm-alerts')->everyTenMinutes()->withoutOverlapping();
// queued e-mails (retried with back-off when SMTP fails): a short worker each minute, no daemon needed on cPanel
\Illuminate\Support\Facades\Schedule::command('queue:work --stop-when-empty --tries=5 --max-time=50')->everyMinute()->withoutOverlapping();
