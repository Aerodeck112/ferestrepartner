<?php

namespace App\Console\Commands;

use App\Models\JobApplication;
use Illuminate\Console\Command;

/** Applications (and their CVs) are kept for the recruitment only: erased after JobApplication::RETENTION_MONTHS. */
class PruneJobApplications extends Command
{
    protected $signature = 'fp:prune-job-applications';

    protected $description = 'Șterge candidaturile (și CV-urile) mai vechi de 12 luni';

    public function handle(): int
    {
        $n = 0;
        JobApplication::where('created_at', '<', now()->subMonths(JobApplication::RETENTION_MONTHS))
            ->chunkById(100, function ($apps) use (&$n) {
                foreach ($apps as $a) {
                    $a->delete();   // the model removes the CV file
                    $n++;
                }
            });
        $this->info("Candidaturi șterse: $n");

        return self::SUCCESS;
    }
}
