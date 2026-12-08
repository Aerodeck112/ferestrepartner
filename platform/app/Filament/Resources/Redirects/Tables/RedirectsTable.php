<?php

namespace App\Filament\Resources\Redirects\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RedirectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('source')
            ->columns([
                TextColumn::make('source')->label('Adresa veche')->searchable()->limit(60)->tooltip(fn ($state) => $state),
                TextColumn::make('code')->label('Tip')->badge()
                    ->color(fn (int $state) => match ($state) { 301 => 'success', 302 => 'warning', default => 'gray' }),
                TextColumn::make('target')->label('Adresa nouă')->searchable()->limit(60)->placeholder('—'),
                TextColumn::make('hits')->label('Accesări')->numeric()->sortable()->alignEnd(),
                TextColumn::make('last_hit_at')->label('Ultima accesare')->since()->sortable()->placeholder('—'),
                TextColumn::make('reason')->label('Motiv')->toggleable(isToggledHiddenByDefault: true),
                ToggleColumn::make('is_active')->label('Activă'),
            ])
            ->filters([
                SelectFilter::make('code')->label('Tip')->options([301 => '301', 302 => '302', 410 => '410']),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
