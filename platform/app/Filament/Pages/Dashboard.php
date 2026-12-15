<?php

namespace App\Filament\Pages;

use App\Support\BiExport;
use App\Support\CrmReport;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Main dashboard (brief §31): business overview for a period, then today's work. */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Tablou de bord';

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label('Perioada')->options(Reports::PERIODS)->default('30')->selectablePlaceholder(false)->native(false)->live(),
            DatePicker::make('from')->label('De la')->native(false)->displayFormat('d.m.Y')->maxDate(now())
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('to')->label('Până la')->native(false)->displayFormat('d.m.Y')->maxDate(now())
                ->visible(fn (Get $get) => $get('period') === 'custom'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Exportă (Excel)')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => \App\Support\Xlsx::guard() ? BiExport::download(...CrmReport::period($this->filters['period'] ?? '30', $this->filters['from'] ?? null, $this->filters['to'] ?? null)) : null),
        ];
    }
}
