<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Support\LeadExport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            self::emptySpam(),
            ActionGroup::make([
                Action::make('xlsx')->label('Excel (.xlsx)')->icon('heroicon-o-table-cells')
                    ->action(fn () => LeadExport::download($this->getFilteredSortedTableQuery(), 'xlsx')),
                Action::make('csv')->label('CSV')->icon('heroicon-o-document-text')
                    ->action(fn () => LeadExport::download($this->getFilteredSortedTableQuery(), 'csv')),
            ])->label('Exportă')->icon('heroicon-o-arrow-down-tray')->button()->color('gray')
                ->tooltip('Exportă solicitările care corespund filtrelor curente'),
            CreateAction::make(),
        ];
    }

    /** Spam stays out of the working list; it has its own tab, from where it is deleted. */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Solicitări')->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', 'spam')),
            'spam' => Tab::make('Spam')->icon('heroicon-o-no-symbol')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'spam'))
                ->badge(Lead::where('status', 'spam')->count() ?: null)->badgeColor('gray'),
        ];
    }

    /** Deletes every spam request in one go: for good for admins (GDPR right), to the bin for the rest of the team. */
    protected function emptySpam(): Action
    {
        return Action::make('emptySpam')->label('Șterge tot spam-ul')->icon('heroicon-o-trash')->color('danger')
            ->visible(fn () => $this->activeTab === 'spam' && Lead::where('status', 'spam')->exists() && auth()->user()->can('deleteAny', Lead::class))
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Ștergi toate cele '.Lead::where('status', 'spam')->count().' solicitări spam?')
            ->modalDescription(fn () => auth()->user()->can('forceDeleteAny', Lead::class)
                ? 'Se șterg definitiv, cu fișierele atașate. Nu se pot recupera.'
                : 'Ajung în coș (filtrul „Înregistrări șterse”); un administrator le poate șterge definitiv.')
            ->modalSubmitActionLabel('Șterge')
            ->action(function () {
                $forGood = auth()->user()->can('forceDeleteAny', Lead::class);
                $n = 0;
                Lead::where('status', 'spam')->each(function (Lead $lead) use ($forGood, &$n) {
                    $forGood ? $lead->forceDelete() : $lead->delete();
                    $n++;
                });
                Notification::make()->title($n.' solicitări spam șterse')->success()->send();
            });
    }
}
