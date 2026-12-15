<?php

namespace App\Filament\Pages;

use App\Support\CrmReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Rapoarte CRM: volume, conversion, response time, value — by period, place, product, source, owner. */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Rapoarte';

    protected static ?string $title = 'Rapoarte comerciale';

    protected static ?string $slug = 'rapoarte';

    protected string $view = 'filament.pages.reports';

    public const PERIODS = ['7' => 'Ultimele 7 zile', '30' => 'Ultimele 30 de zile', '90' => 'Ultimele 90 de zile', 'month' => 'Luna aceasta',
        'last_month' => 'Luna trecută', 'year' => 'Anul acesta', 'last_year' => 'Anul trecut', 'custom' => 'Interval ales'];

    public string $period = '30';

    public ?string $from = null;

    public ?string $to = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function report(): CrmReport
    {
        return new CrmReport(...CrmReport::period($this->period, $this->from, $this->to));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Exportă raportul (Excel)')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => $this->download()),
        ];
    }

    public function download()
    {
        if (! \App\Support\Xlsx::guard()) {
            return null;
        }
        $r = $this->report();
        $name = 'raport-crm-'.$r->from->format('Y-m-d').'-'.$r->to->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($r) {
            $bold = (new Style)->setFontBold();
            $w = new Writer;
            $w->openToFile('php://output');
            $sheet = function (string $title, array $head, array $rows, bool $first = false) use ($w, $bold) {
                if (! $first) {
                    $w->addNewSheetAndMakeItCurrent();
                }
                $w->getCurrentSheet()->setName($title);
                $w->addRow(Row::fromValues($head, $bold));
                foreach ($rows as $row) {
                    $w->addRow(Row::fromValues($row));
                }
            };
            $k = $r->kpis();
            $sheet('Sinteză', ['Indicator', 'Valoare'], [
                ['Perioada', $r->from->format('d.m.Y').' – '.$r->to->format('d.m.Y')],
                ['Solicitări (fără spam)', $k['total']], ['Cereri de ofertă + configurator', $k['quotes']],
                ['Contracte semnate (și etapele următoare)', $k['won']], ['Rată de conversie (%)', $k['conversion']],
                ['Pierdute', $k['lost']], ['Încă în lucru', $k['open']], ['Încă necontactate', $k['uncontacted']],
                ['Timp de răspuns — mediana (ore)', $k['response_median']], ['Timp de răspuns — media (ore)', $k['response_avg']],
                ['Valoarea oportunităților în lucru (lei)', $k['pipeline_value']], ['Valoarea contractelor (lei)', $k['won_value']],
            ], true);
            $sheet('Etape', ['Etapă', 'Solicitări'], array_map(fn ($x) => [$x['label'], $x['count']], array_values($r->byStage())));
            $std = fn ($rows) => array_map(fn ($x) => [$x['label'], $x['count'], $x['share'], $x['won'], $x['rate'], $x['value']], $rows);
            $head = ['', 'Solicitări', '% din total', 'Contracte', 'Conversie %', 'Valoare contracte (lei)'];
            $sheet('Județe și țări', array_replace($head, [0 => 'Zonă']), $std($r->byCounty()));
            $sheet('Produse', array_replace($head, [0 => 'Produs']), $std($r->byProduct()));
            $sheet('Surse marketing', array_replace($head, [0 => 'Sursă / mediu']), $std($r->bySource()));
            $sheet('Tip client', array_replace($head, [0 => 'Cine solicită']), $std($r->byClientType()));
            $sheet('Responsabili', ['Responsabil', 'Solicitări', '% din total', 'Contracte', 'Conversie %', 'Valoare contracte (lei)', 'Timp de răspuns (ore, mediana)'],
                array_map(fn ($x) => [$x['label'], $x['count'], $x['share'], $x['won'], $x['rate'], $x['value'], $x['response']], $r->byOwner()));
            $b = $r->b2b();
            $sheet('Oportunități B2B', ['Etapă (deschise acum)', 'Nr.', 'Valoare (lei)', 'Ponderată (lei)'],
                [...array_map(fn ($x) => [$x['label'], $x['count'], $x['value'], $x['weighted']], array_values($b['stages'])),
                    ['Total', $b['open_count'], $b['open_value'], $b['open_weighted']],
                    ['Câștigate în perioadă', $b['won'], $b['won_value'], null], ['Pierdute în perioadă', $b['lost'], null, null],
                    ['Proiecte în lucru', $b['projects_active'], $b['projects_active_value'], null],
                    ['Proiecte finalizate în perioadă', $b['projects_done'], $b['projects_done_value'], null]]);
            $sheet('Motive pierdere', ['Motiv', 'Solicitări', '%'], array_map(fn ($x) => [$x['label'], $x['count'], $x['share']], $r->byLostReason()));
            $w->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
