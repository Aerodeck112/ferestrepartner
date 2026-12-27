<?php

namespace App\Support;

use App\Filament\Widgets\BusinessOverview;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dashboard export (brief §31 "exporturi"): the sections the user may see, each figure marked real or estimate. */
class BiExport
{
    public static function download(CarbonImmutable $from, CarbonImmutable $to): StreamedResponse
    {
        $r = new BiReport($from, $to);
        $sections = BusinessOverview::sections();
        $name = 'tablou-de-bord-'.$r->from->format('Y-m-d').'-'.$r->to->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($r, $sections) {
            $bold = (new Style)->setFontBold();
            $w = new Writer;
            $w->openToFile('php://output');
            $first = true;
            $sheet = function (string $title, array $head, array $rows) use ($w, $bold, &$first) {
                if (! $first) {
                    $w->addNewSheetAndMakeItCurrent();
                }
                $first = false;
                $w->getCurrentSheet()->setName(mb_substr($title, 0, 31));
                $w->addRow(Row::fromValues($head, $bold));
                foreach ($rows as $row) {
                    $w->addRow(Row::fromValues(SpreadsheetSafe::row($row)));
                }
            };
            $metrics = fn (string $group, array $m) => array_map(fn ($x) => [$group, $x[0], is_float($x[1]) || is_int($x[1]) ? $x[1] : (string) ($x[1] ?? ''),
                match ($x[3] ?? null) {
                    'money' => 'lei', 'usd' => 'USD', default => ''
                }, $x[2] === 'estimate' ? 'Estimare' : 'Real'], array_values($m));

            $summary = [['Perioada', $r->from->format('d.m.Y').' – '.$r->to->format('d.m.Y'), '', '', ''],
                ['Notă', 'Real = numărat din ce a înregistrat platforma; Estimare = introdus de echipă sau calculat după reguli. Fără predicții.', '', '', '']];
            if (in_array('crm', $sections, true)) {
                array_push($summary, ...$metrics('Solicitări și vânzări', $r->leads()));
            }
            if (in_array('ai', $sections, true)) {
                array_push($summary, ...$metrics('Asistent AI', $r->ai()));
            }
            if (in_array('b2b', $sections, true)) {
                array_push($summary, ...$metrics('B2B și prospectare', $r->b2b()));
            }
            if (in_array('seo', $sections, true)) {
                array_push($summary, ...$metrics('SEO (scor intern, nu Lighthouse)', $r->seo()));
            }
            $sheet('Sinteză', ['Secțiune', 'Indicator', 'Valoare', 'Unitate', 'Tip'], $summary);

            if (in_array('crm', $sections, true)) {
                $std = fn ($rows) => array_map(fn ($x) => [$x['label'], $x['count'], $x['share'], $x['won']], $rows);
                $sheet('Produse', ['Produs', 'Solicitări', '% din total', 'Câștigate'], $std($r->products(100)));
                $sheet('Județe', ['Județ', 'Solicitări', '% din total', 'Câștigate'], $std($r->counties(100)));
                $sheet('Țări', ['Țară', 'Solicitări', '% din total', 'Câștigate'], $std($r->countries()));
                $sheet('Surse', ['Sursă / mediu', 'Solicitări', '% din total', 'Câștigate'], $std($r->sources(100)));
                $sheet('Campanii', ['Campanie', 'Sursă / mediu', 'Solicitări', 'Câștigate'], array_map(fn ($x) => [$x['label'], $x['source'], $x['count'], $x['won']], $r->campaigns(100)));
            }
            $status = ['ok' => 'Funcționează', 'set' => 'Configurat', 'off' => 'Neconfigurat', 'bad' => 'Necesită atenție'];
            if (in_array('integrations', $sections, true)) {
                $sheet('Integrări', ['Integrare', 'Stare', 'Detalii'], array_map(fn ($x) => [$x['label'], $status[$x['state']], $x['detail']], $r->integrations()));
            }
            if (in_array('security', $sections, true)) {
                $b = $r->backups();
                $sheet('Backup și securitate', ['Element', 'Stare', 'Detalii'], [['Copii de siguranță', $status[$b['state']], $b['detail']],
                    ...array_map(fn ($x) => [$x['label'], $status[$x['state']], $x['detail']], $r->security())]);
            }
            $w->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
