<?php

namespace App\Console\Commands;

use App\Services\SeoInspector;
use Illuminate\Console\Command;

class SeoInspect extends Command
{
    protected $signature = 'fp:seo-inspect {--no-external : Do not check links to other sites}';

    protected $description = 'SEO Inspector: analyse every public page (titles, descriptions, headings, alt texts, canonical, hreflang, links, duplicates)';

    public function handle(SeoInspector $inspector): int
    {
        $bar = null;
        $summary = $inspector->run(! $this->option('no-external'), function ($i, $total) use (&$bar) {
            $bar ??= $this->output->createProgressBar($total);
            $bar->setProgress($i);
        });
        $bar?->finish();
        $this->newLine();
        $this->info(sprintf('%d pages · internal score %d/100 · %d critical · %d important · %d external links checked',
            $summary['pages'], $summary['score'], $summary['critical'], $summary['warnings'], $summary['external_checked']));

        return self::SUCCESS;
    }
}
