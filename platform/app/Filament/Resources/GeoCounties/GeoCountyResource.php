<?php

namespace App\Filament\Resources\GeoCounties;

use App\Filament\Resources\GeoCounties\Pages\EditGeoCounty;
use App\Filament\Resources\GeoCounties\Pages\ListGeoCounties;
use App\Filament\Resources\GeoCounties\RelationManagers\LocalitiesRelationManager;
use App\Models\GeoCounty;
use App\Support\GeoSeo;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Geographic SEO Manager (brief §21): coverage per county (shown on the public map), localities served, local pages,
 * and the demand seen in the CRM (requests from the county in the last 12 months) — to decide where a page is worth it.
 */
class GeoCountyResource extends Resource
{
    protected static ?string $model = GeoCounty::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|\UnitEnum|null $navigationGroup = 'SEO';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Zone deservite';

    protected static ?string $modelLabel = 'județ';

    protected static ?string $pluralModelLabel = 'Zone deservite';

    protected static ?string $slug = 'zone-deservite';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false; // the 41 counties + Bucharest are fixed
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('coverage')->label('Cum lucrăm aici')->options(GeoCounty::COVERAGE)->required()->native(false)
                    ->helperText('Apare pe harta publică. Nu promite mai mult decât poate face echipa.'),
                TextInput::make('seat')->label('Reședință')->disabled(),
                TextInput::make('lat')->label('Latitudine reședință')->numeric()->helperText('Aproximativă; folosită pentru distanța față de showroom.'),
                TextInput::make('lng')->label('Longitudine reședință')->numeric(),
                Textarea::make('notes')->label('Note interne (nu apar pe site)')->rows(3)->columnSpanFull()
                    ->helperText('Ex.: echipă de montaj disponibilă joi, partener local, costuri de deplasare uzuale.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $demand = GeoSeo::demand();

        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['localities', 'pages', 'pages as published_count' => fn ($q) => $q->where('status', 'published')]))
            ->defaultSort(fn ($query) => $query->orderByRaw("coverage = 'local' desc, coverage = 'regular' desc")->orderBy('name'))
            ->columns([
                TextColumn::make('name')->label('Județ')->searchable()->sortable()->weight('medium')
                    ->description(fn (GeoCounty $record) => $record->region),
                TextColumn::make('coverage')->label('Acoperire')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => GeoCounty::COVERAGE[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'local' => 'success', 'regular' => 'info', 'none' => 'gray', default => 'warning'
                    }),
                TextColumn::make('demand')->label('Solicitări 12 luni')->alignEnd()
                    ->state(fn (GeoCounty $record) => $demand[$record->slug] ?? ($demand[strtolower($record->code)] ?? 0))
                    ->tooltip('Solicitări din CRM cu acest județ (fără spam). Un semnal pentru unde merită o pagină locală.'),
                TextColumn::make('localities_count')->label('Localități')->alignEnd(),
                TextColumn::make('published_count')->label('Pagini publicate')->alignEnd()
                    ->description(fn (GeoCounty $record) => $record->pages_count > $record->published_count ? ($record->pages_count - $record->published_count).' ciorne' : null),
            ])
            ->filters([
                SelectFilter::make('coverage')->label('Acoperire')->options(GeoCounty::COVERAGE),
                SelectFilter::make('region')->label('Regiune')->options(fn () => GeoCounty::orderBy('region')->distinct()->pluck('region', 'region')),
            ])
            ->recordActions([EditAction::make()->label('Detalii')])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('coverage')->label('Schimbă acoperirea')->icon(Heroicon::OutlinedMap)
                    ->schema([Select::make('coverage')->label('Cum lucrăm aici')->options(GeoCounty::COVERAGE)->required()->native(false)])
                    ->action(fn (Collection $records, array $data) => $records->each->update(['coverage' => $data['coverage']]))
                    ->deselectRecordsAfterCompletion(),
            ])]);
    }

    public static function getRelations(): array
    {
        return [LocalitiesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeoCounties::route('/'),
            'edit' => EditGeoCounty::route('/{record}/edit'),
        ];
    }
}
