<?php

namespace App\Filament\Resources\Prospects\RelationManagers;

use App\Filament\Crm\Crm;
use App\Models\ProspectCheck;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Verification history (brief §15 "Istoric verificări"): where the firm was found, who checked what and when. */
class ChecksRelationManager extends RelationManager
{
    protected static string $relationship = 'checks';

    protected static ?string $title = 'Istoric verificări';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Când')->dateTime('d.m.Y H:i', Crm::TZ),
                TextColumn::make('kind')->label('Ce')->badge()->formatStateUsing(fn ($state) => ProspectCheck::KINDS[$state] ?? $state)
                    ->color(fn (ProspectCheck $r) => match ($r->result) {
                        'ok' => 'success', 'warning' => 'warning', 'error' => 'danger', default => 'gray'
                    }),
                TextColumn::make('summary')->label('Rezultat')->wrap(),
                TextColumn::make('user.name')->label('Cine')->placeholder('automat'),
            ])
            ->paginated([10, 25, 50]);
    }
}
