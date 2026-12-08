<?php

namespace App\Filament\Resources\GeoCounties\RelationManagers;

use App\Models\GeoLocality;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LocalitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'localities';

    protected static ?string $title = 'Localități deservite';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Localitate')->required()->maxLength(120),
            Select::make('type')->label('Tip')->options(GeoLocality::TYPES)->required()->native(false)->default('comuna'),
            TextInput::make('lat')->label('Latitudine')->numeric(),
            TextInput::make('lng')->label('Longitudine')->numeric(),
            Toggle::make('is_served')->label('Lucrăm aici')->default(true),
            TextInput::make('sort')->label('Ordine')->numeric()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label('Localitate')->searchable(),
                TextColumn::make('type')->label('Tip')->formatStateUsing(fn ($state) => GeoLocality::TYPES[$state] ?? $state),
                IconColumn::make('is_served')->label('Lucrăm aici')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Adaugă localitate')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
