<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\Redirect;
use App\Services\PageSaver;
use App\Support\Locales;
use Illuminate\Console\Command;

/**
 * Content pages with no content at all (WordPress kept a few empty ones: the Cortizo pages) become drafts, as decided
 * for the empty Cortizo pages; their addresses answer with a temporary 302 to the closest published page above them,
 * so no visitor or bookmark lands on a 404. Pages imported from WordPress are handled even when they arrived as drafts
 * (their old address was public). Publishing the page again from the admin removes the 302 (PageSaver).
 * Idempotent; never touches pages with text, images or system templates, nor drafts created in the admin.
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
        $pages = Page::where('template', 'default')->where(fn ($q) => $q->where('status', 'published')->orWhereNotNull('legacy_wp_id'))
            ->with(['translations', 'parent.translations'])->get()
            ->filter(function (Page $p) use ($ro) {
                $t = $p->translations->firstWhere('locale', $ro);
                if (! $t || ! empty($t->blocks) || filled($t->excerpt) || $p->children()->published()->exists()) {
                    return false;
                }

                // a legacy draft is handled once (no redirect yet); a draft with a redirect is already hidden
                return $p->status === 'published'
                    || ! Redirect::where('source_hash', sha1(Redirect::normalize(parse_url(Locales::url($t->path, $ro), PHP_URL_PATH))))->exists();
            });
        foreach ($pages as $page) {
            $this->line('Empty: /'.$page->translations->firstWhere('locale', $ro)->path.'/');
            if ($this->option('dry-run')) {
                continue;
            }
            foreach ($page->translations as $t) {
                $above = $page->parent;
                while ($above && $above->status !== 'published') { // the closest published page above it
                    $above = $above->parent;
                }
                $target = $above?->translations->firstWhere('locale', $t->locale)?->path;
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
