<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Models\Lead;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The requests a contact / company sent (site forms or added by hand). */
class LeadsRelationManager extends RelationManager
{
    protected static string $relationship = 'leads';

    protected static ?string $title = 'Solicitări';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->leads()->count() ?: '') ?: null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Lead $record) => LeadResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')->label('Nr.')->weight('medium')
                    ->description(fn (Lead $r) => $r->created_at->timezone(Crm::TZ)->format('d.m.Y H:i')),
                TextColumn::make('type')->label('Tip')->badge()->color('gray')->formatStateUsing(fn ($state) => Lead::TYPES[$state] ?? $state),
                TextColumn::make('status')->label('Etapă')->badge()->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => LeadInfolist::statusColor($state)),
                TextColumn::make('what')->label('Ce')->wrap()->state(fn (Lead $r) => $r->type === 'contact'
                    ? \Illuminate\Support\Str::limit((string) $r->message, 90)
                    : ($r->type === 'configurator' ? \App\Support\Configurator::count($r->items ?? [], 'ro')
                        : collect($r->products ?? [])->map(fn ($k) => Lead::label('products', $k))->implode(', '))),
                TextColumn::make('estimated_value')->label('Valoare')->formatStateUsing(fn ($state) => Crm::money($state))->placeholder('—'),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Nicio solicitare');
    }
}
