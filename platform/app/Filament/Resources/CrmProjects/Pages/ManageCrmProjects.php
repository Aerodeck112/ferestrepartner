<?php

namespace App\Filament\Resources\CrmProjects\Pages;

use App\Filament\Resources\CrmProjects\CrmProjectResource;
use App\Models\CrmProject;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageCrmProjects extends ManageRecords
{
    protected static string $resource = CrmProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Proiect nou')->fillForm(fn () => ['status' => 'planning', 'assigned_to' => auth()->id()])];
    }

    public function getTabs(): array
    {
        return [
            'active' => Tab::make('În lucru')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', CrmProject::ACTIVE))
                ->badge(CrmProject::whereIn('status', CrmProject::ACTIVE)->count() ?: null),
            'on_hold' => Tab::make('În așteptare')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'on_hold')),
            'completed' => Tab::make('Finalizate')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'completed')->reorder('completed_on', 'desc')),
            'all' => Tab::make('Toate'),
        ];
    }
}
