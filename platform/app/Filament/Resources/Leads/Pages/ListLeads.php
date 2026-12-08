<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('xlsx')->label('Excel (.xlsx)')->icon('heroicon-o-table-cells')
                    ->action(fn () => \App\Support\LeadExport::download($this->getFilteredSortedTableQuery(), 'xlsx')),
                Action::make('csv')->label('CSV')->icon('heroicon-o-document-text')
                    ->action(fn () => \App\Support\LeadExport::download($this->getFilteredSortedTableQuery(), 'csv')),
            ])->label('Exportă')->icon('heroicon-o-arrow-down-tray')->button()->color('gray')
                ->tooltip('Exportă solicitările care corespund filtrelor curente'),
            CreateAction::make(),
        ];
    }
}
