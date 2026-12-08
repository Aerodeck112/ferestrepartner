<?php

namespace App\Jobs;

use App\Services\SeoInspector;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** „Analizează acum” from the admin: runs in the minute worker (cron), one at a time. */
class RunSeoInspection implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public int $uniqueFor = 1800;

    public function handle(SeoInspector $inspector): void
    {
        Cache::put('fp.seo.running', now()->toIso8601String(), 1800);
        try {
            $inspector->run(external: true);
        } finally {
            Cache::forget('fp.seo.running');
        }
    }
}
