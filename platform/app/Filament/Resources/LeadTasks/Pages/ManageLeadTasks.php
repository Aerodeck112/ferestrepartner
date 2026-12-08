<?php

namespace App\Filament\Resources\LeadTasks\Pages;

use App\Filament\Resources\LeadTasks\LeadTaskResource;
use App\Models\LeadTask;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageLeadTasks extends ManageRecords
{
    protected static string $resource = LeadTaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Sarcină nouă')
                ->fillForm(fn () => ['type' => 'call', 'assigned_to' => auth()->id(), 'due_at' => now('Europe/Bucharest')->addDay()->setTime(10, 0)])
                ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()]),
        ];
    }

    public function getTabs(): array
    {
        $me = auth()->id();
        $mine = fn (Builder $q) => $q->where('assigned_to', $me);

        return [
            'mine' => Tab::make('Ale mele')->modifyQueryUsing(fn (Builder $query) => $mine($query)->whereNull('done_at'))
                ->badge(LeadTask::open()->where('assigned_to', $me)->count() ?: null),
            'overdue' => Tab::make('Întârziate')->modifyQueryUsing(fn (Builder $query) => $query->whereNull('done_at')->where('due_at', '<', now()))
                ->badge(LeadTask::open()->where('due_at', '<', now())->count() ?: null)->badgeColor('danger'),
            'today' => Tab::make('Azi')->modifyQueryUsing(fn (Builder $query) => $query->whereNull('done_at')
                ->whereBetween('due_at', [now('Europe/Bucharest')->startOfDay()->utc(), now('Europe/Bucharest')->endOfDay()->utc()])),
            'appointments' => Tab::make('Programări')->modifyQueryUsing(fn (Builder $query) => $query->whereNull('done_at')->whereIn('type', LeadTask::APPOINTMENTS)),
            'open' => Tab::make('Toate deschise')->modifyQueryUsing(fn (Builder $query) => $query->whereNull('done_at')),
            'done' => Tab::make('Făcute')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('done_at')->reorder('done_at', 'desc')),
        ];
    }
}
