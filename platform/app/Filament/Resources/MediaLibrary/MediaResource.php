<?php

namespace App\Filament\Resources\MediaLibrary;

use App\Filament\Resources\MediaLibrary\Pages\EditMedia;
use App\Filament\Resources\MediaLibrary\Pages\ListMedia;
use App\Models\Language;
use App\Models\Media;
use App\Services\MediaUsage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

class MediaResource extends Resource
{
    protected static ?string $model = Media::class;

    protected static ?string $slug = 'biblioteca-media';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolderOpen;

    protected static ?string $modelLabel = 'imagine';

    protected static ?string $pluralModelLabel = 'Bibliotecă media';

    protected static ?string $navigationLabel = 'Bibliotecă media';

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 3;

    public const RIGHTS = [
        'own' => 'Fotografie proprie',
        'third-party-confirmed' => 'Terț — drept de folosire confirmat',
        'supplier' => 'Material de la producător (Salamander, Aluprof, Reynaers, Cortizo…)',
        'unknown' => 'Neclar — de verificat',
    ];

    public static function getNavigationBadge(): ?string
    {
        $n = Media::where('mime', 'like', 'image/%')->needsAlt()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Imagini fără text alternativ (sau cu unul generat din numele fișierului)';
    }

    public static function getRecordTitle(?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return $record?->original_name ?: basename((string) $record?->path);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make([
                Section::make('Text alternativ și legendă')
                    ->description('Textul alternativ descrie ce se vede în imagine, pentru cititoare de ecran și Google (ex.: „Ferestre PVC antracit la o casă din Târgu Mureș”). Nu scrie „imagine cu…”. Româna e cea mai importantă; celelalte limbi, dacă lipsesc, folosesc româna.')
                    ->schema([Tabs::make('Limbi')->contained(false)->tabs(
                        Language::orderByDesc('is_default')->orderBy('sort')->get()->map(fn (Language $l) => Tab::make($l->native_name ?? strtoupper($l->code))
                            ->badge($l->is_active ? null : 'inactivă')
                            ->schema([
                                TextInput::make('alt.'.$l->code)->label('Text alternativ')->maxLength(160)
                                    ->live(debounce: 500)->hint(fn (?string $state) => mb_strlen((string) $state).' / 125'),
                                Textarea::make('caption.'.$l->code)->label('Legendă (opțional, apare sub imagine)')->rows(2)->maxLength(300),
                            ]))->all()
                    )]),
                Section::make('Previzualizare')->schema([
                    ImageEntry::make('preview')->hiddenLabel()->state(fn (Media $record) => $record->fallbackUrl(1280))
                        ->imageHeight(420)->extraImgAttributes(['style' => 'object-fit:contain;max-width:100%']),
                ]),
            ])->columnSpan(2),
            Group::make([
                Section::make('Drepturi')->schema([
                    Select::make('rights')->label('Proveniență')->options(self::RIGHTS)->required()->native(false),
                ]),
                Section::make('Fișier')->schema([
                    TextEntry::make('original_name')->label('Nume original'),
                    TextEntry::make('dims')->label('Dimensiuni')->state(fn (Media $record) => $record->width ? $record->width.' × '.$record->height.' px' : '—'),
                    TextEntry::make('size')->label('Mărime')->formatStateUsing(fn ($state) => Number::fileSize((int) $state, 1)),
                    TextEntry::make('variants_info')->label('Variante optimizate')
                        ->state(fn (Media $record) => collect($record->variants ?? [])->map(fn ($v, $f) => strtoupper($f).': '.implode(', ', array_keys($v)).' px')->implode(' · ') ?: 'niciuna'),
                    TextEntry::make('url')->label('Adresă')->state(fn (Media $record) => $record->url())->copyable()->limit(60),
                ]),
                Section::make('Unde este folosită')->schema([
                    TextEntry::make('usage')->hiddenLabel()->html()
                        ->state(fn (Media $record) => self::usageHtml($record)),
                ]),
            ])->columnSpan(1),
        ]);
    }

    public static function usageHtml(Media $m): HtmlString
    {
        $rows = MediaUsage::of($m);
        if (! $rows) {
            return new HtmlString('<span>Nefolosită — poate fi ștearsă.</span>');
        }

        return new HtmlString('<ul style="margin:0;padding-left:1rem;list-style:disc">'.collect($rows)->map(fn ($r) => '<li>'.e($r['type']).': '
            .($r['url'] ? '<a href="'.e($r['url']).'" style="text-decoration:underline">'.e($r['label']).'</a>' : e($r['label'])).'</li>')->implode('').'</ul>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('mime', 'like', 'image/%'))
            ->defaultSort('id', 'desc')
            ->contentGrid(['md' => 3, 'xl' => 4, '2xl' => 5])
            ->columns([
                Stack::make([
                    ImageColumn::make('thumb')->state(fn (Media $record) => $record->fallbackUrl(480))
                        ->imageHeight(150)->extraImgAttributes(['loading' => 'lazy', 'style' => 'width:100%;object-fit:cover;border-radius:4px']),
                    TextColumn::make('alt_ro')->state(fn (Media $record) => $record->hasWeakAlt() ? 'Fără text alternativ potrivit' : $record->altText('ro'))
                        ->color(fn (Media $record) => $record->hasWeakAlt() ? 'warning' : null)
                        ->icon(fn (Media $record) => $record->hasWeakAlt() ? 'heroicon-m-exclamation-triangle' : null)
                        ->limit(60)->weight('medium')
                        ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('alt', 'like', "%{$search}%")->orWhere('original_name', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%"))),
                    TextColumn::make('meta')->state(fn (Media $record) => trim(($record->width ? $record->width.'×'.$record->height.' · ' : '').Number::fileSize((int) $record->size, 0).' · '.($record->original_name ?: basename($record->path))))
                        ->size('xs')->color('gray')->limit(60),
                ])->space(2),
            ])
            ->filters([
                Filter::make('needs_alt')->label('Doar cele fără text alternativ potrivit')->toggle()
                    ->query(fn (Builder $query) => $query->needsAlt()),
                SelectFilter::make('rights')->label('Proveniență')->options(self::RIGHTS),
                SelectFilter::make('source')->label('Sursă')->options(['legacy' => 'Preluate de pe site-ul vechi', 'proiecte' => 'Lucrări (încărcate în admin)', 'pagini' => 'Pagini (încărcate în admin)', 'portfolio' => 'Portofoliu importat'])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('path', 'like', $data['value'].'/%') : $query),
            ])
            ->recordActions([
                EditAction::make()->label('Text alternativ'),
                Action::make('delete')->label('Șterge')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription('Fișierul original și variantele optimizate se șterg definitiv.')
                    ->visible(fn (Media $record) => auth()->user()->can('delete', $record))
                    ->action(function (Media $record) {
                        if ($n = MediaUsage::count($record)) {
                            Notification::make()->title('Imaginea este folosită în '.$n.' loc(uri)')->body('Scoate-o mai întâi din pagini/lucrări.')->danger()->send();

                            return;
                        }
                        $record->delete();
                        Notification::make()->title('Imaginea a fost ștearsă')->success()->send();
                    }),
            ])
            ->paginated([20, 40, 80])->defaultPaginationPageOption(40);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
            'edit' => EditMedia::route('/{record}/edit'),
        ];
    }
}
