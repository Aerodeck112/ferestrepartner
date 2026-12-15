<?php

namespace App\Console\Commands;

use App\Services\Prospecting\Outreach;
use Illuminate\Console\Command;

/** Automatic prospecting: checked every day, runs every N days (Prospectare B2B › Prospectare automată). */
class ProspectsDigest extends Command
{
    protected $signature = 'fp:prospects-digest {--force : rulează acum, chiar dacă nu a venit rândul} {--county= : alt județ decât următorul la rând}';

    protected $description = 'Prospectare automată: caută firme în următorul județ, le găsește e-mailul și trimite sugestiile pe e-mail';

    public function handle(): int
    {
        if (! Outreach::installed()) {
            $this->warn('Baza de date nu este actualizată (Panou › Actualizare bază de date).');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->option('county') && ! Outreach::due()) {
            $this->info('Nu e rândul încă.');

            return self::SUCCESS;
        }
        $d = app(Outreach::class)->run($this->option('county') ?: null);
        $this->info("Județul {$d->county}: {$d->added} firme noi, {$d->emails_found} e-mailuri găsite, ".count($d->proposal_ids ?? []).' propuneri'
            .($d->sent_at ? ', e-mail trimis la '.$d->recipients : ', e-mailul NU a fost trimis').'.');
        if ($d->error) {
            $this->warn($d->error);
        }

        return self::SUCCESS;
    }
}
