<?php

namespace App\Jobs;

use App\Services\Ai\KnowledgeBase;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** „Actualizează baza de cunoștințe” from the admin: runs in the minute worker, one at a time. */
class RebuildAiIndex implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public int $uniqueFor = 1800;

    public function handle(KnowledgeBase $kb): void
    {
        $kb->rebuild();
    }
}
