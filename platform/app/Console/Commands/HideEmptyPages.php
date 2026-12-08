<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\Redirect;
use App\Services\PageSaver;
use App\Support\Locales;
use Illuminate\Console\Command;

/**
 * Published content pages with no content at all (WordPress kept a few empty ones, e.g. Cortizo 4200) become drafts,
 * as decided for the empty Cortizo pages; their addresses answer with a temporary 302 to the closest real page, so
 * no visitor or bookmark lands on a 404. Publishing the page again from the admin removes the 302 (PageSaver).
 * Idempotent; never touches pages with text, images or system templates.
 */
class HideEmptyPages extends Command
{
    protected $signature = 'fp:hide-empty-pages {--dry-run}';

    protected $description = 'Turn published pages without any content into drafts (with a temporary redirect)';

    /** Old WordPress sections that have no page of their own → the page that presents the same products. */
    protected const FALLBACK = ['usi-culisante-de-aluminiu' => 'tamplarie-aluminiu/usi-culisante-din-aluminiu'];

    public function handle(): int
    {
        $ro = Locales::default();
        $pages = Page::published()->where('template', 'default')->with(['translations', 'parent.translations'])->get()
            ->filter(function (Page $p) use ($ro) {
                $t = $p->translations->firstWhere('locale', $ro);

                return $t && empty($t->blocks) && blank($t->excerpt) && ! $p->children()->published()->exists();
            });
        foreach ($pages as $page) {
            $this->line('Empty: /'.$page->translations->firstWhere('locale', $ro)->path.'/');
            if ($this->option('dry-run')) {
                continue;
            }
            foreach ($page->translations as $t) {
                $target = $page->parent?->translations->firstWhere('locale', $t->locale)?->path;
                $target ??= Page::whereHas('translations', fn ($q) => $q->where('locale', $t->locale)
                    ->where('path', self::FALLBACK[explode('/', $page->translations->firstWhere('locale', $ro)->path)[0]] ?? '__none__'))
                    ->first()?->translations->firstWhere('locale', $t->locale)?->path;
                $source = Redirect::normalize(parse_url(Locales::url($t->path, $t->locale), PHP_URL_PATH));
                Redirect::updateOrCreate(['source_hash' => sha1($source)], [
                    'source' => $source, 'target' => Redirect::normalize(parse_url(Locales::url($target ?? '', $t->locale), PHP_URL_PATH)),
                    'code' => 302, 'is_active' => true, 'reason' => 'Pagină fără conținut, ascunsă până se scrie textul (se șterge la publicare)',
                ]);
            }
            $page->update(['status' => 'draft', 'is_indexable' => false]);
        }
        PageSaver::flushCaches();
        $this->info($pages->count().' empty page(s)'.($this->option('dry-run') ? ' found' : ' hidden'));

        return self::SUCCESS;
    }
}
