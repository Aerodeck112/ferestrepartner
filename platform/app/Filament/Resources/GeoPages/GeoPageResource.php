<?php

namespace App\Filament\Resources\GeoPages;

use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Filament\Resources\GeoPages\Pages\CreateGeoPage;
use App\Filament\Resources\GeoPages\Pages\EditGeoPage;
use App\Filament\Resources\GeoPages\Pages\ListGeoPages;
use App\Filament\Resources\SitePages\Schemas\PageForm;
use App\Models\GeoCounty;
use App\Models\GeoLocality;
use App\Models\GeoPage;
use App\Models\GeoService;
use App\Models\Language;
use App\Models\Media;
use App\Services\Ai\ContentWriter;
use App\Support\GeoSeo;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/**
 * Local landing pages (brief §21). Written by the team, optionally from an AI draft that an editor reviews and applies
 * („Sugestii AI”); the quality checks decide whether Google may index them.
 */
class GeoPageResource extends Resource
{
    protected static ?string $model = GeoPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|\UnitEnum|null $navigationGroup = 'SEO';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Pagini locale';

    protected static ?string $modelLabel = 'pagină locală';

    protected static ?string $pluralModelLabel = 'Pagini locale';

    protected static ?string $slug = 'pagini-locale';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.manage') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['translations', 'county', 'locality', 'service']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Conținut')
                ->description('Scrie pentru oamenii din zonă: ce lucrări se fac acolo, particularități (clădiri, climă, cartiere), cum se organizează deplasarea și montajul. Nu copia textul altei pagini schimbând doar numele localității.')
                ->schema([Tabs::make('Limbi')->contained(false)->tabs(self::languageTabs())])
                ->columnSpan(2),
            Group::make([
                Section::make('Zonă și serviciu')->schema([
                    Select::make('geo_county_id')->label('Județ')->required()->searchable()->native(false)->live()
                        ->options(fn () => GeoCounty::orderBy('name')->pluck('name', 'id'))
                        ->afterStateUpdated(fn (Set $set) => $set('geo_locality_id', null)),
                    Select::make('geo_locality_id')->label('Localitate (opțional)')->searchable()->native(false)
                        ->options(fn (Get $get) => GeoLocality::where('geo_county_id', $get('geo_county_id'))->orderBy('sort')->orderBy('name')->pluck('name', 'id'))
                        ->helperText('Gol = pagina întregului județ.')
                        ->createOptionForm([
                            TextInput::make('name')->label('Localitate')->required()->maxLength(120),
                            Select::make('type')->label('Tip')->options(GeoLocality::TYPES)->default('comuna')->required()->native(false),
                        ])
                        ->createOptionUsing(fn (array $data, Get $get) => GeoLocality::create($data + ['geo_county_id' => $get('geo_county_id')])->id),
                    Select::make('geo_service_id')->label('Serviciu (opțional)')->native(false)
                        ->options(fn () => GeoService::where('is_active', true)->orderBy('sort')->get()->mapWithKeys(fn ($s) => [$s->id => $s->label()]))
                        ->helperText('Gol = pagină generală a zonei.'),
                ]),
                Section::make('Publicare')->schema([
                    Select::make('status')->label('Stare')->native(false)->required()->default('draft')
                        ->options(['draft' => 'Ciornă (nu apare pe site)', 'published' => 'Publicată']),
                    Toggle::make('is_indexable')->label('Poate apărea în Google')->default(true)
                        ->helperText('Se aplică doar dacă pagina trece verificările de mai jos; altfel rămâne „noindex”.'),
                    TextEntry::make('quality')->label('Verificare înainte de indexare')->html()
                        ->state(fn (?GeoPage $record) => self::qualityHtml($record)),
                    Select::make('hero_media_id')->label('Fotografie (opțional)')->searchable()->native(false)->allowHtml()
                        ->getSearchResultsUsing(fn (string $search) => Media::where('mime', 'like', 'image/%')
                            ->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
                            ->latest('id')->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => e($m->original_name)])->all())
                        ->getOptionLabelUsing(fn ($value) => Media::find($value)?->original_name)
                        ->helperText('O lucrare reală din zonă, dacă există.'),
                ]),
            ])->columnSpan(1),
        ]);
    }

    protected static function qualityHtml(?GeoPage $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('Se verifică după prima salvare: minimum '.GeoSeo::MIN_WORDS.' cuvinte scrise pentru zonă, '.GeoSeo::MIN_FAQ.' întrebări frecvente, informații de deplasare, descriere Google, fără copierea altei pagini locale.');
        }
        $out = [];
        foreach ($record->translations as $t) {
            $issues = $record->qualityIssues($t->locale);
            $label = strtoupper($t->locale).' — '.count(GeoSeo::words(GeoSeo::text($t))).' cuvinte';
            $out[] = $issues
                ? '<p><strong>'.e($label).'</strong>: nu se indexează încă</p><ul class="fp-issues">'.collect($issues)->map(fn ($i) => '<li>'.e($i).'</li>')->implode('').'</ul>'
                : '<p><strong>'.e($label).'</strong>: ✓ poate fi indexată</p>';
        }

        return new HtmlString(implode('', $out));
    }

    protected static function languageTabs(): array
    {
        $default = Locales::default();

        return Language::orderByDesc('is_default')->orderBy('sort')->get()->map(fn (Language $lang) => Tab::make($lang->native_name)
            ->badge($lang->is_active ? null : 'inactivă')
            ->schema([
                Group::make([
                    TextInput::make('title')->label('Titlu (H1)')->required($lang->code === $default)->maxLength(160)
                        ->placeholder('ex. Tâmplărie PVC în Reghin')
                        ->helperText($lang->code === $default ? null : 'Gol = pagina nu există în această limbă.'),
                    Textarea::make('intro')->label('Introducere')->rows(3)->maxLength(600)
                        ->helperText('Primul paragraf: cui se adresează pagina și ce găsește aici.'),
                    PageForm::blocks(),
                    Textarea::make('travel_info')->label('Deplasare și montaj în zonă')->rows(4)->maxLength(3000)
                        ->helperText('Cum ajunge echipa, programarea măsurătorilor, durata obișnuită a montajului. Fără prețuri sau termene garantate.'),
                    Repeater::make('faq')->label('Întrebări frecvente specifice zonei')->addActionLabel('Adaugă întrebare')
                        ->reorderableWithButtons()->collapsible()->defaultItems(0)
                        ->itemLabel(fn (array $state) => $state['q'] ?? null)
                        ->schema([
                            TextInput::make('q')->label('Întrebarea')->required()->maxLength(200),
                            Textarea::make('a')->label('Răspunsul')->required()->rows(3)->autosize()->maxLength(3000),
                        ]),
                    Section::make('Google')->compact()->collapsed()->schema([
                        TextInput::make('meta_title')->label('Titlu în Google')->maxLength(70)
                            ->helperText('Gol = titlul paginii + „| Ferestre Partner”.'),
                        Textarea::make('meta_description')->label('Descriere în Google')->rows(2)->maxLength(170),
                    ]),
                ])->statePath('tr.'.$lang->code),
            ]))->all();
    }

    public static function table(Table $table): Table
    {
        $default = Locales::default();

        return $table
            ->columns([
                TextColumn::make('title')->label('Pagina')->wrap()
                    ->state(fn (GeoPage $record) => $record->translation($default)?->title)
                    ->description(fn (GeoPage $record) => '/'.$record->path($default).'/')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('translations', fn ($q) => $q->where('title', 'like', "%{$search}%"))),
                TextColumn::make('county.name')->label('Județ')->sortable(),
                TextColumn::make('locality.name')->label('Localitate')->placeholder('—'),
                TextColumn::make('service')->label('Serviciu')->state(fn (GeoPage $record) => $record->service?->label())->placeholder('—'),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'published' ? 'Publicată' : 'Ciornă')
                    ->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                IconColumn::make('indexable')->label('În Google')->boolean()
                    ->state(fn (GeoPage $record) => $record->isIndexable($default))
                    ->tooltip(fn (GeoPage $record) => implode(' ', $record->qualityIssues($default)) ?: 'Trece verificările'),
                TextColumn::make('words')->label('Cuvinte')->alignEnd()
                    ->state(fn (GeoPage $record) => count(GeoSeo::words(GeoSeo::text($record->translation($default))))),
            ])
            ->filters([
                SelectFilter::make('geo_county_id')->label('Județ')->options(fn () => GeoCounty::orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('status')->label('Stare')->options(['draft' => 'Ciorne', 'published' => 'Publicate']),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('view')->label('Vezi')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->url(fn (GeoPage $record) => $record->url($default), shouldOpenInNewTab: true)->visible(fn (GeoPage $record) => ! $record->trashed()),
                EditAction::make()->label('Editează'),
                DeleteAction::make()->label('Șterge'),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('ai_draft')->label('Ciorne cu AI (română)')->icon(Heroicon::OutlinedSparkles)
                    ->visible(fn () => ContentWriter::available())
                    ->modalDescription('Pentru fiecare pagină aleasă, asistentul scrie o ciornă din datele reale ale zonei. Ciornele apar în „Sugestii AI”; nimic nu se schimbă în pagini până nu le aplici. Fiecare pagină înseamnă o cerere plătită.')
                    ->action(function (Collection $records) {
                        $n = 0;
                        foreach ($records->reject->trashed()->take(20) as $page) {
                            ContentWriter::queue('geo_draft', $page, Locales::default());
                            $n++;
                        }
                        Notification::make()->title("Cereri trimise: $n")->body('Ciornele apar în „Sugestii AI” în câteva minute.'.($records->count() > 20 ? ' S-au luat primele 20 de pagini.' : ''))
                            ->actions([Action::make('open')->label('Sugestii AI')->url(AiSuggestionResource::getUrl('index'))])->success()->send();
                    })->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Nicio pagină locală încă')
            ->emptyStateDescription('Creează pagini doar pentru zonele și serviciile unde ai ceva specific de spus (lucrări, particularități, montaj). Mureș e zona principală.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeoPages::route('/'),
            'create' => CreateGeoPage::route('/create'),
            'edit' => EditGeoPage::route('/{record}/edit'),
        ];
    }
}
