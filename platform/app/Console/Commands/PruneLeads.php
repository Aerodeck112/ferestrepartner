<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * GDPR retention (agreed with the client on 2026-12-08): spam and leads moved to the trash are erased after
 * `leads.retention_spam_days` (30); closed leads (completed/lost) after `leads.retention_closed_months` (24).
 * Erasure is permanent: the row, its activity log and its private files.
 * Contacts: a person left without requests, opportunities or projects is erased after the same 24 months of
 * inactivity (no edit, no communication); contacts moved to the trash after 30 days. Companies (firm data) are kept.
 */
class PruneLeads extends Command
{
    protected $signature = 'fp:prune-leads {--dry-run : only count what would be erased}';

    protected $description = 'Erase spam, trashed and old closed leads according to the retention settings';

    public function handle(): int
    {
        $spamDays = max(1, (int) Setting::get('leads', 'retention_spam_days', 30));
        $closedMonths = max(1, (int) Setting::get('leads', 'retention_closed_months', 24));

        $groups = [
            'spam' => Lead::withTrashed()->where('status', 'spam')->where('created_at', '<', now()->subDays($spamDays)),
            'trash' => Lead::onlyTrashed()->where('deleted_at', '<', now()->subDays($spamDays)),
            'closed' => Lead::withTrashed()->whereIn('status', ['completed', 'lost'])
                ->where(fn ($q) => $q->where('closed_at', '<', now()->subMonths($closedMonths))
                    ->orWhere(fn ($q) => $q->whereNull('closed_at')->where('updated_at', '<', now()->subMonths($closedMonths)))),
        ];

        $total = 0;
        foreach ($groups as $name => $query) {
            $n = 0;
            $query->with('files')->chunkById(100, function ($leads) use (&$n) {
                foreach ($leads as $lead) {
                    if (! $this->option('dry-run')) {
                        $lead->forceDelete(); // model hook removes the private files
                    }
                    $n++;
                }
            });
            $this->line(sprintf('%-7s %d', $name, $n));
            $total += $n;
        }
        $contacts = \App\Models\Contact::withTrashed()
            ->where(fn ($q) => $q->where('deleted_at', '<', now()->subDays($spamDays))
                ->orWhere(fn ($q) => $q->where('updated_at', '<', now()->subMonths($closedMonths))
                    ->whereDoesntHave('leads', fn ($l) => $l->withTrashed())
                    ->whereDoesntHave('opportunities')->whereDoesntHave('projects')
                    ->whereDoesntHave('communications', fn ($c) => $c->where('occurred_at', '>=', now()->subMonths($closedMonths)))));
        $n = 0;
        $contacts->chunkById(100, function ($rows) use (&$n) {
            foreach ($rows as $c) {
                if (! $this->option('dry-run')) {
                    $c->forceDelete();
                }
                $n++;
            }
        });
        $this->line(sprintf('%-7s %d', 'contacts', $n));
        $total += $n;
        if ($total && ! $this->option('dry-run')) {
            Log::info('fp:prune-leads erased leads', ['count' => $total, 'spam_days' => $spamDays, 'closed_months' => $closedMonths]);
        }
        $this->info(($this->option('dry-run') ? 'Would erase ' : 'Erased ').$total.' lead(s).');

        return self::SUCCESS;
    }
}
