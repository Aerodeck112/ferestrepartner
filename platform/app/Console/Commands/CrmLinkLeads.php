<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Support\CrmLink;
use Illuminate\Console\Command;

/** One-off after the upgrade (safe to repeat): links existing requests to contacts and companies. */
class CrmLinkLeads extends Command
{
    protected $signature = 'fp:crm-link';

    protected $description = 'Leagă solicitările existente de contacte și companii (se poate rula de mai multe ori).';

    public function handle(): int
    {
        $n = 0;
        Lead::whereNull('contact_id')->where('status', '!=', 'spam')->orderBy('id')->each(function (Lead $lead) use (&$n) {
            CrmLink::lead($lead);
            $n++;
        });
        $this->info("Solicitări legate: $n");

        return self::SUCCESS;
    }
}
