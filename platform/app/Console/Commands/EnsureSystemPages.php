<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\PageSaver;
use App\Support\Locales;
use Illuminate\Console\Command;

/**
 * Creates the pages the platform itself provides (not imported from WordPress) when they are missing.
 * Idempotent: an existing page is never touched, so titles/addresses edited in the admin stay as they are.
 */
class EnsureSystemPages extends Command
{
    protected $signature = 'fp:system-pages';

    protected $description = 'Create missing platform pages (configurator)';

    protected const PAGES = [
        'configurator' => [
            'ro' => ['title' => 'Configurator tâmplărie', 'slug' => 'configurator'],
            'en' => ['title' => 'Window & door configurator', 'slug' => 'configurator'],
            'hu' => ['title' => 'Nyílászáró-konfigurátor', 'slug' => 'konfigurator'],
            'fr' => ['title' => 'Configurateur de menuiseries', 'slug' => 'configurateur'],
        ],
    ];

    public function handle(PageSaver $saver): int
    {
        foreach (self::PAGES as $template => $langs) {
            if (Page::where('template', $template)->exists()) {
                $this->line("$template: există deja");

                continue;
            }
            $tr = [];
            foreach (Locales::all() as $l) {
                if (isset($langs[$l->code])) {
                    $tr[$l->code] = $langs[$l->code] + [
                        'meta_description' => mb_substr(trans('configurator.lead', [], $l->code), 0, 158),
                        'blocks' => [],
                    ];
                }
            }
            $page = $saver->save(new Page, ['template' => $template, 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true, 'sort' => 90, 'tr' => $tr]);
            $this->info("$template: creată (#{$page->id}) → /".$page->translation('ro')->path.'/');
        }

        return self::SUCCESS;
    }
}
