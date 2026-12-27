<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CRM export (brief §13 "Export CSV/XLSX"): one row per request, Romanian labels, Excel-friendly. */
class LeadExport
{
    public static function headings(): array
    {
        return ['Nr.', 'Data', 'Tip', 'Etapă', 'Prioritate', 'Scor', 'Etichete', 'Nume', 'Companie', 'Telefon', 'E-mail',
            'Cine solicită', 'Țară', 'Județ', 'Localitate', 'Produse / elemente', 'Bucăți', 'Servicii', 'Tip proiect', 'Stadiu proiect', 'Termen',
            'Buget orientativ', 'Dimensiuni', 'Mesaj / descriere', 'Responsabil', 'Valoare estimată (lei)', 'Primul răspuns', 'Timp de răspuns (ore)',
            'Motivul pierderii', 'Sursă', 'Campanie', 'Limba', 'Acord marketing'];
    }

    public static function row(Lead $l): array
    {
        $tz = 'Europe/Bucharest';
        $o = fn ($g, $v) => collect((array) $v)->map(fn ($k) => trans("forms.options.$g.$k", [], 'ro'))->implode(', ');
        $items = $l->type === 'configurator'
            ? collect($l->items ?? [])->map(fn ($it) => Configurator::describe($it, 'ro'))->implode("\n")
            : $o('products', $l->products);
        $pieces = $l->type === 'configurator' ? (int) collect($l->items ?? [])->sum('qty') : $l->openings;

        return [
            $l->reference, $l->created_at->timezone($tz)->format('Y-m-d H:i'), Lead::TYPES[$l->type] ?? $l->type,
            Lead::STATUSES[$l->status] ?? $l->status, Lead::PRIORITIES[$l->priority] ?? $l->priority, $l->score,
            implode(', ', $l->tags ?? []), $l->name, $l->company, $l->phone, $l->email,
            $l->client_type ? trans("configurator.options.client_types.{$l->client_type}", [], 'ro') : null,
            $l->country ? Configurator::countryName($l->country, 'ro') : 'România', $l->county, $l->city,
            $items, $pieces ?: null, $o('services', $l->services),
            $l->project_type ? trans("forms.options.project_types.{$l->project_type}", [], 'ro') : null,
            $l->project_stage ? trans("forms.options.project_stages.{$l->project_stage}", [], 'ro') : null,
            $l->timeline ? trans("configurator.options.timelines.{$l->timeline}", [], 'ro') : null,
            $l->budget ? trans("forms.options.budgets.{$l->budget}", [], 'ro') : null,
            $l->dimensions, $l->message, $l->assignee?->name, $l->estimated_value !== null ? (float) $l->estimated_value : null,
            $l->first_contacted_at?->timezone($tz)->format('Y-m-d H:i'),
            $l->first_contacted_at ? round($l->created_at->diffInMinutes($l->first_contacted_at) / 60, 1) : null,
            $l->lost_reason ? Lead::LOST_REASONS[$l->lost_reason] : null,
            $l->sourceLabel(), $l->utm['utm_campaign'] ?? null, strtoupper($l->locale),
            $l->marketing_consent_at ? 'Da, '.$l->marketing_consent_at->timezone($tz)->format('Y-m-d H:i') : 'Nu',
        ];
    }

    public static function download(Builder $query, string $format = 'xlsx'): StreamedResponse
    {
        if ($format === 'xlsx' && ! Xlsx::available()) {
            Xlsx::fallbackNotice();
            $format = 'csv';
        }
        $query = $query->with(['assignee'])->reorder()->orderByDesc('created_at');
        $name = 'solicitari-'.now('Europe/Bucharest')->format('Y-m-d-Hi').'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8 BOM
                fputcsv($out, self::headings(), ';');
                $query->chunk(200, fn ($leads) => $leads->each(fn ($l) => fputcsv($out, SpreadsheetSafe::row(self::row($l)), ';')));
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($query) {
            $opt = new Options;
            $opt->setColumnWidth(14, 1);
            $opt->setColumnWidth(16, 2, 24);
            $opt->setColumnWidth(24, 8, 9, 11);
            $opt->setColumnWidth(60, 16, 21);
            $w = new Writer($opt);
            $w->openToFile('php://output');
            $w->getCurrentSheet()->setName('Solicitări');
            $w->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));
            $w->addRow(Row::fromValues(self::headings(), (new Style)->setFontBold()->setBackgroundColor('E6E8E9')));
            $wrap = (new Style)->setShouldWrapText(true);
            $query->chunk(200, function ($leads) use ($w, $wrap) {
                foreach ($leads as $l) {
                    $w->addRow(Row::fromValues(SpreadsheetSafe::row(self::row($l)), $wrap));
                }
            });
            $w->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
