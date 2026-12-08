<?php

namespace App\Console\Commands;

use App\Models\Prospect;
use App\Models\ProspectExclusion;
use Illuminate\Console\Command;

/**
 * Google Places terms: apart from the place ID, Google content is not kept. Prospects still holding unconfirmed Google
 * text are deleted when their retention ends (at most 30 days), unless a person confirmed them or imported them in the CRM.
 * For firms the team turned down, only the place ID stays (prospect_exclusions), so later searches skip them.
 */
class ProspectsPrune extends Command
{
    protected $signature = 'fp:prospects-prune';

    protected $description = 'Șterge datele Google Places neconfirmate ajunse la termen (prospectare B2B)';

    public function handle(): int
    {
        $n = 0;
        Prospect::where('google_content', true)->where('google_expires_at', '<=', now())->whereNull('company_id')
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $p) {
                    if ($p->status === 'rejected' && $p->source === 'google_places' && $p->source_ref) {
                        ProspectExclusion::firstOrCreate(['place_id' => $p->source_ref], ['reason' => $p->rejected_reason]);
                    }
                    $p->delete();
                    $n++;
                }
            });
        $this->info("Prospecți cu date Google expirate, șterși: $n");

        return self::SUCCESS;
    }
}
