<?php

namespace App\Console\Commands;

use App\Models\AiConversation;
use App\Models\AiUsage;
use App\Support\AiSettings;
use Illuminate\Console\Command;

/**
 * GDPR retention for Partner AI: conversations older than the retention period are deleted (their messages with them).
 * A conversation that became a CRM request already left its transcript in the request's history.
 * Usage rows (tokens and cost, no content) are kept 24 months for the cost reports.
 */
class AiPrune extends Command
{
    protected $signature = 'fp:ai-prune';

    protected $description = 'Șterge conversațiile Partner AI mai vechi decât perioada de păstrare din setări';

    public function handle(): int
    {
        $days = max(1, (int) AiSettings::get('retention_days'));
        $n = 0;
        AiConversation::where('updated_at', '<', now()->subDays($days))->chunkById(200, function ($rows) use (&$n) {
            foreach ($rows as $c) {
                $c->delete();
                $n++;
            }
        });
        $u = AiUsage::where('created_at', '<', now()->subMonths(24))->delete();
        $this->info("Conversații șterse: $n (păstrare: $days zile). Înregistrări de consum vechi șterse: $u.");

        return self::SUCCESS;
    }
}
