<?php

namespace App\Support;

use App\Models\Prospect;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Prospect export (brief §15 "Export de date"). Google's terms do not allow taking its content out of the service, so
 * rows whose data still comes from Google unconfirmed carry only the place ID and our own assessment; once a person
 * confirms the data on an official source, it is the team's own and exports in full.
 */
class ProspectExport
{
    public const HEADINGS = ['Denumire', 'Categorie', 'Țară', 'Județ / regiune', 'Localitate', 'Adresă', 'Site', 'Telefon firmă', 'E-mail firmă',
        'CUI', 'Domeniu de activitate', 'Dimensiune', 'Tipuri de proiecte', 'Sursă', 'Detalii sursă', 'Confirmată la', 'Confirmată pe',
        'Relevanță', 'Scor de oportunitate (estimare)', 'Motivul scorului', 'De ce ar fi partener', 'Stare', 'Responsabil', 'Liste'];

    public static function row(Prospect $p): array
    {
        $tz = 'Europe/Bucharest';
        $hidden = $p->google_content;
        $g = fn ($v) => $hidden ? null : $v;

        return [
            $hidden ? '(date Google neconfirmate — place ID '.$p->source_ref.')' : $p->name,
            $p->categoryLabel(), Configurator::countryName($p->country, 'ro'), $g($p->county), $g($p->city), $g($p->address),
            $g($p->website), $g($p->phone), $p->email, $p->cui, $g($p->activity),
            $p->size ? Prospecting::SIZES[$p->size] ?? $p->size : null,
            collect((array) $p->project_types)->map(fn ($t) => Prospecting::PROJECT_TYPES[$t] ?? $t)->implode(', ') ?: null,
            Prospecting::SOURCES[$p->source] ?? $p->source, $p->source_note,
            $p->verified_at?->timezone($tz)->format('Y-m-d'), $p->verified_source,
            Prospecting::RELEVANCE[$p->relevance] ?? null, $p->score,
            collect((array) $p->score_reasons)->pluck('text')->implode(' '), $p->reason,
            Prospecting::STATUSES[$p->status] ?? $p->status, $p->assignee?->name, $p->lists->pluck('name')->implode(', ') ?: null,
        ];
    }

    public static function download(Builder $query, string $name = 'prospecti'): StreamedResponse
    {
        $query = $query->with(['assignee', 'lists'])->reorder()->orderByDesc('score')->orderBy('name');
        $file = $name.'-'.now('Europe/Bucharest')->format('Y-m-d-Hi');
        $googleNote = fn (int $n) => "$n rânduri au date Google încă neconfirmate: condițiile Google Places nu permit exportul lor. Confirmați datele pe site-ul oficial al firmei sau la ANAF, apoi exportați din nou.";

        if (! Xlsx::available()) {
            Xlsx::fallbackNotice();

            return response()->streamDownload(function () use ($query, $googleNote) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8 BOM
                fputcsv($out, self::HEADINGS, ';');
                $google = 0;
                $query->chunk(200, function ($rows) use ($out, &$google) {
                    foreach ($rows as $p) {
                        $google += $p->google_content ? 1 : 0;
                        fputcsv($out, SpreadsheetSafe::row(self::row($p)), ';');
                    }
                });
                if ($google) {
                    fputcsv($out, [], ';');
                    fputcsv($out, [$googleNote($google)], ';');
                }
                fclose($out);
            }, $file.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $file .= '.xlsx';

        return response()->streamDownload(function () use ($query, $googleNote) {
            $w = new Writer;
            $w->openToFile('php://output');
            $w->getCurrentSheet()->setName('Prospecți');
            $w->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));
            $w->addRow(Row::fromValues(self::HEADINGS, (new Style)->setFontBold()->setBackgroundColor('E6E8E9')));
            $google = 0;
            $query->chunk(200, function ($rows) use ($w, &$google) {
                foreach ($rows as $p) {
                    $google += $p->google_content ? 1 : 0;
                    $w->addRow(Row::fromValues(SpreadsheetSafe::row(self::row($p))));
                }
            });
            if ($google) {
                $w->addRow(Row::fromValues([]));
                $w->addRow(Row::fromValues([$googleNote($google)]));
            }
            $w->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
