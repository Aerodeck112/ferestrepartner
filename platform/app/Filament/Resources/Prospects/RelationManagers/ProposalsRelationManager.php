<?php

namespace App\Filament\Resources\Prospects\RelationManagers;

use App\Filament\Crm\Crm;
use App\Filament\Resources\ProspectProposals\ProspectProposalResource;
use App\Models\ProspectProposal;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProposalsRelationManager extends RelationManager
{
    protected static string $relationship = 'proposals';

    protected static ?string $title = 'Propuneri';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Creată')->dateTime('d.m.Y H:i', Crm::TZ),
                TextColumn::make('subject')->label('Subiect')->wrap(),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => ProspectProposal::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ProspectProposalResource::statusColor($state)),
                IconColumn::make('ai_assisted')->label('AI')->boolean(),
                TextColumn::make('author.name')->label('Autor')->placeholder('—'),
            ])
            ->recordUrl(fn (ProspectProposal $r) => ProspectProposalResource::getUrl('view', ['record' => $r]));
    }
}
