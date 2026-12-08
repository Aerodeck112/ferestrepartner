<?php

namespace App\Console\Commands;

use App\Services\Ai\KnowledgeBase;
use Illuminate\Console\Command;

/** Rebuilds Partner AI's knowledge index from the published site + approved knowledge (nightly, and from the admin). */
class AiIndex extends Command
{
    protected $signature = 'fp:ai-index';

    protected $description = 'Reconstruiește baza de cunoștințe a asistentului Partner AI (pagini publicate, portofoliu, date firmă, cunoștințe aprobate)';

    public function handle(KnowledgeBase $kb): int
    {
        $counts = $kb->rebuild();
        foreach ($counts as $source => $n) {
            $this->line(sprintf('%-10s %5d pasaje', $source, $n));
        }
        $this->info('Total: '.array_sum($counts).' pasaje indexate.');

        return self::SUCCESS;
    }
}
