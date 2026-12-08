<?php

namespace App\Filament\Resources\ProspectSearches;

use App\Filament\Crm\Crm;
use App\Filament\Resources\ProspectSearches\Pages\ListProspectSearches;
use App\Models\ProspectSearch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Who searched what, and what came back (requests are billed by Google to the firm's account). */
class ProspectSearchResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = ProspectSearch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = 'căutare';

    protected static ?string $pluralModelLabel = 'Istoric căutări';

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'prospectare/cautari';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Când')->dateTime('d.m.Y H:i', Crm::TZ)->sortable(),
                TextColumn::make('query')->label('Căutare')->wrap()->searchable()
                    ->description(fn (ProspectSearch $r) => $r->ok ? null : $r->error),
                IconColumn::make('ok')->label('Reușită')->boolean()->alignCenter(),
                TextColumn::make('requests')->label('Cereri Google')->alignCenter(),
                TextColumn::make('found')->label('Rezultate')->alignCenter(),
                TextColumn::make('added')->label('Noi')->alignCenter()->weight('medium'),
                TextColumn::make('known')->label('Deja știute')->alignCenter(),
                TextColumn::make('in_crm')->label('În CRM')->alignCenter(),
                TextColumn::make('excluded')->label('Sărite')->alignCenter()->tooltip('Respinse anterior sau închise definitiv'),
                TextColumn::make('user.name')->label('Cine')->placeholder('—'),
            ])
            ->emptyStateHeading('Nicio căutare încă');
    }

    public static function getPages(): array
    {
        return ['index' => ListProspectSearches::route('/')];
    }
}
