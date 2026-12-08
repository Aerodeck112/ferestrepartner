<?php

namespace App\Filament\Resources\GeoServices;

use App\Filament\Resources\GeoServices\Pages\ManageGeoServices;
use App\Models\GeoService;
use App\Models\Language;
use App\Models\Page;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Services that local pages can target (brief §20 list); the address part per language and the product page linked. */
class GeoServiceResource extends Resource
{
    protected static ?string $model = GeoService::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|\UnitEnum|null $navigationGroup = 'SEO';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Servicii locale';

    protected static ?string $modelLabel = 'serviciu';

    protected static ?string $pluralModelLabel = 'Servicii locale';

    protected static ?string $slug = 'servicii-locale';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.manage') ?? false;
    }

    public static function canDelete($record): bool
    {
        return false; // deactivate instead: published local pages may use it
    }

    public static function form(Schema $schema): Schema
    {
        $langs = Language::orderByDesc('is_default')->orderBy('sort')->get();

        return $schema->columns(1)->components([
            Grid::make(2)->schema($langs->flatMap(fn ($l) => [
                TextInput::make('names.'.$l->code)->label('Nume — '.$l->native_name)->maxLength(80)->required($l->code === Locales::default()),
                TextInput::make('slugs.'.$l->code)->label('Adresă — '.$l->native_name)->maxLength(80)->required($l->code === Locales::default())
                    ->rule('nullable')->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->validationMessages(['regex' => 'Doar litere mici fără diacritice, cifre și cratime.']),
            ])->all()),
            Select::make('page_id')->label('Pagina de produs legată')->searchable()->native(false)
                ->options(fn () => Page::with(['translations' => fn ($q) => $q->where('locale', Locales::default())])->get()
                    ->sortBy(fn ($p) => $p->translations->first()?->path)
                    ->mapWithKeys(fn ($p) => [$p->id => ($p->translations->first()?->title ?? '#'.$p->id).' — /'.$p->translations->first()?->path])),
            Toggle::make('is_active')->label('Activ')->default(true),
            TextInput::make('sort')->label('Ordine')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Serviciu')->state(fn (GeoService $record) => $record->label())
                    ->description(fn (GeoService $record) => '…/'.($record->slugs[Locales::default()] ?? '').'/'),
                TextColumn::make('langs')->label('Limbi')->state(fn (GeoService $record) => collect($record->slugs)->filter()->keys()->map(fn ($c) => strtoupper($c))->implode(' ')),
                TextColumn::make('page')->label('Pagina de produs')->state(fn (GeoService $record) => $record->page?->translation(Locales::default())?->title)->placeholder('—'),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Editează')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGeoServices::route('/')];
    }
}
