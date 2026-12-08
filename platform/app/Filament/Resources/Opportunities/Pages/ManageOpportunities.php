<?php

namespace App\Filament\Resources\Opportunities\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Models\Opportunity;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageOpportunities extends ManageRecords
{
    protected static string $resource = OpportunityResource::class;

    public function getSubheading(): ?string
    {
        $open = Opportunity::whereIn('stage', Opportunity::OPEN)->get(['value', 'probability']);
        if ($open->isEmpty()) {
            return null;
        }

        return $open->count().' deschise · valoare '.Crm::money($open->sum('value')).' · ponderată cu șansa '
            .Crm::money($open->sum(fn ($o) => (float) $o->value * ($o->probability ?? 0) / 100));
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Oportunitate nouă')->fillForm(fn () => ['stage' => 'identified', 'kind' => 'project', 'probability' => 10, 'assigned_to' => auth()->id()])];
    }

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Deschise')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('stage', Opportunity::OPEN))
                ->badge(Opportunity::whereIn('stage', Opportunity::OPEN)->count() ?: null),
            'won' => Tab::make('Câștigate')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', 'won')->reorder('closed_at', 'desc')),
            'lost' => Tab::make('Pierdute')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', 'lost')->reorder('closed_at', 'desc')),
            'all' => Tab::make('Toate'),
        ];
    }
}
