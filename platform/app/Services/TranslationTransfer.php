<?php

namespace App\Services;

use App\Models\Page;
use App\Support\Locales;
use App\Support\Translations;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Bulk translation (brief §16 „Traduceri în masă”): an Excel file per language for a translator, imported back as
 * „De revizuit”. One row per text: the Romanian source, the current translation and an empty column to fill.
 *  - Block texts are matched one to one only when the translation has the same block structure as the Romanian page
 *    (or does not exist yet). Pages translated differently on the old site keep their own structure: there only the
 *    title, SEO texts and summary are imported; the blocks are edited in the page editor.
 *  - A new translation is created only when every Romanian text has a translation (no half-Romanian pages).
 */
class TranslationTransfer
{
    public const HEAD = ['ID pagină', 'Câmp', 'Adresă în română', 'Text în română (sursă)', 'Traducerea actuală', 'Traducere nouă (completează aici)', 'Observații'];

    public function __construct(protected PageSaver $saver) {}

    /** Rows for $locale (header excluded). */
    public function rows(string $locale, ?array $pageIds = null): array
    {
        $rows = [];
        $pages = Page::with('translations')->when($pageIds, fn ($q) => $q->whereIn('id', $pageIds))->get()
            ->sortBy(fn ($p) => $p->translations->firstWhere('locale', Locales::default())?->path);
        foreach ($pages as $page) {
            $ro = $page->translations->firstWhere('locale', Locales::default());
            if (! $ro) {
                continue;
            }
            $tr = $page->translations->firstWhere('locale', $locale);
            $same = ! $tr || Translations::sameStructure($ro->blocks, $tr->blocks);
            $current = Translations::texts($tr);
            foreach (Translations::texts($ro) as $key => $source) {
                $isBlock = str_starts_with($key, 'blocks.');
                if (blank($source) || ($isBlock && ! $same)) {
                    continue;
                }
                $note = match (true) {
                    Translations::state($page, $locale) === 'outdated' => 'Textul în română s-a schimbat după traducere',
                    $tr === null => 'Pagina nu există încă în această limbă',
                    default => '',
                };
                $rows[] = [$page->id, $key, '/'.ltrim($ro->path.'/', '/'), $source, $current[$key] ?? '', '', $note];
            }
            if (! $same) {
                $rows[] = [$page->id, '-', '/'.ltrim($ro->path.'/', '/'), '', '', '', 'Conținutul acestei traduceri are altă structură decât pagina în română: blocurile se traduc direct în pagină.'];
            }
        }

        return $rows;
    }

    public function writeTo(string $file, string $locale, ?array $pageIds = null): void
    {
        $w = new Writer;
        $w->openToFile($file);
        $w->getCurrentSheet()->setName('Traduceri '.strtoupper($locale));
        $head = self::HEAD;
        $head[4] = 'Traducerea actuală ('.strtoupper($locale).')';
        $head[5] = 'Traducere nouă '.strtoupper($locale).' (completează aici)';
        $w->addRow(Row::fromValues($head, (new Style)->setFontBold()));
        foreach ($this->rows($locale, $pageIds) as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();
    }

    /** @return array{updated:int, created:int, skipped:array<string>} */
    public function import(string $file, string $locale): array
    {
        $texts = [];
        $reader = new Reader;
        $reader->open($file);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                $c = $row->toArray();
                if ($i === 1 || ! is_numeric($c[0] ?? null) || blank($c[1] ?? null) || ($c[1] ?? '') === '-') {
                    continue;
                }
                $value = trim((string) ($c[5] ?? ''));
                if ($value !== '') {
                    $texts[(int) $c[0]][(string) $c[1]] = $value;
                }
            }
            break; // first sheet only
        }
        $reader->close();

        $out = ['updated' => 0, 'created' => 0, 'skipped' => []];
        foreach ($texts as $pageId => $new) {
            $page = Page::with('translations')->find($pageId);
            $r = $page ? $this->applyTexts($page, $locale, $new, 'review') : ['ok' => false, 'reason' => 'pagina nu mai există', 'label' => null];
            if ($r['ok']) {
                $r['created'] ? $out['created']++ : $out['updated']++;
            }
            if ($r['reason']) {
                $out['skipped'][] = ($r['label'] ? "„{$r['label']}”" : "#$pageId").': '.$r['reason'];
            }
        }

        return $out;
    }

    /**
     * Writes translated texts (keys as Translations::texts()) into a page in $locale and gives the translation $status.
     * Imported texts (Excel) are public as „De revizuit”; AI texts are applied by a person who chooses the status.
     *
     * @return array{ok: bool, created: bool, reason: ?string, label: ?string} reason = why nothing (or only part) was written
     */
    public function applyTexts(Page $page, string $locale, array $new, string $status): array
    {
        $page->loadMissing('translations');
        $ro = $page->translations->firstWhere('locale', Locales::default());
        if (! $ro) {
            return ['ok' => false, 'created' => false, 'reason' => 'pagina nu are text în română', 'label' => null];
        }
        $tr = $page->translations->firstWhere('locale', $locale);
        $label = $ro->title;
        $reason = null;
        if (! $tr) {
            $needed = array_keys(array_filter(Translations::texts($ro), 'filled'));
            $missing = array_diff($needed, array_keys(array_filter($new, 'filled')));
            if ($missing) {
                return ['ok' => false, 'created' => false, 'reason' => 'pagina nouă are '.count($missing).' texte netraduse', 'label' => $label];
            }
            $fields = ['blocks' => Translations::applyBlockTexts($ro->blocks ?? [], $new)];
        } else {
            $fields = ['blocks' => $tr->blocks ?? []];
            $blockKeys = array_filter(array_keys($new), fn ($k) => str_starts_with($k, 'blocks.'));
            if ($blockKeys && ! Translations::sameStructure($ro->blocks, $tr->blocks)) {
                $reason = 'blocurile au altă structură, s-au importat doar titlul și textele SEO';
            } elseif ($blockKeys) {
                $fields['blocks'] = Translations::applyBlockTexts($tr->blocks ?? [], $new);
            }
        }
        foreach (['title', 'meta_title', 'meta_description', 'excerpt'] as $f) {
            $fields[$f] = filled($new[$f] ?? null) ? $new[$f] : $tr?->{$f};
        }
        $data = $this->saver->fill($page);
        $current = $data['tr'][$locale] ?? ['slug' => null];
        $data['tr'][$locale] = array_merge($current, $fields, [
            'blocks' => PageSaver::toBuilder($fields['blocks']),
            'status' => $status,
        ]);
        $this->saver->save($page, $data);
        $page->unsetRelation('translations');

        return ['ok' => true, 'created' => ! $tr, 'reason' => $reason, 'label' => $label];
    }
}
