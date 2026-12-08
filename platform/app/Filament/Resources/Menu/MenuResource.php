<?php

namespace App\Filament\Resources\Menu;

use App\Filament\Resources\Menu\Pages\CreateMenuItem;
use App\Filament\Resources\Menu\Pages\EditMenuItem;
use App\Filament\Resources\Menu\Pages\ListMenuItems;
use App\Models\Category;
use App\Models\Language;
use App\Models\Page;
use App\Services\PageSaver;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The "Produse și servicii" mega-menu = the category tree (nested set). Each item links to a page; order and nesting
 * are edited here, page content in "Pagini".
 */
class MenuResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'meniu';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static ?string $modelLabel = 'element de meniu';

    protected static ?string $pluralModelLabel = 'Meniu „Produse și servicii”';

    protected static ?string $navigationLabel = 'Meniu';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 2;

    public static function getRecordTitle(?\Illuminate\Database\Eloquent\Model $record): ?string
    {
        return $record?->translation('ro')?->name;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Denumire')
                ->description('Româna este obligatorie. Pentru celelalte limbi, gol = se afișează denumirea paginii în limba respectivă sau, dacă lipsește, cea în română.')
                ->schema([Tabs::make('Limbi')->contained(false)->tabs(
                    Language::orderByDesc('is_default')->orderBy('sort')->get()->map(fn (Language $l) => Tab::make($l->native_name ?? strtoupper($l->code))
                        ->badge($l->is_active ? null : 'inactivă')
                        ->schema([Group::make([
                            TextInput::make('name')->label('Denumire')->required($l->code === Locales::default())->maxLength(120),
                            TextInput::make('menu_label')->label('Text scurt în meniu (opțional)')->maxLength(60),
                        ])->statePath('tr.'.$l->code)]))->all()
                )])
                ->columnSpan(2),
            Section::make('Legătură și poziție')->schema([
                Select::make('page_id')->label('Pagina deschisă la click')->required()->searchable()->native(false)
                    ->options(fn () => Page::with(['translations' => fn ($q) => $q->where('locale', Locales::default())])->get()
                        ->sortBy(fn ($p) => $p->translations->first()?->path)
                        ->mapWithKeys(fn ($p) => [$p->id => ($p->translations->first()?->title ?? '#'.$p->id).'  —  /'.ltrim(($p->translations->first()?->path ?? '').'/', '/').($p->status === 'draft' ? '  (ciornă)' : '')]))
                    ->helperText('Conținutul paginii se editează la Conținut › Pagini.'),
                Select::make('parent_id')->label('Sub elementul')->required()->native(false)->searchable()
                    ->options(fn (?Category $record) => self::parentOptions($record))
                    ->hidden(fn (?Category $record) => $record?->isRoot()),
                Toggle::make('show_in_menu')->label('Afișat în meniu')->default(true),
                Select::make('status')->label('Stare')->native(false)->required()->default('published')
                    ->options(['published' => 'Activ', 'draft' => 'Ascuns (ciornă)']),
            ])->columnSpan(1),
        ]);
    }

    protected static function parentOptions(?Category $record): array
    {
        return Category::withDepth()->with('translations')->defaultOrder()->get()
            ->reject(fn ($c) => $record && ($c->id === $record->id || $c->isDescendantOf($record)))
            ->mapWithKeys(fn ($c) => [$c->id => str_repeat('— ', $c->depth).$c->label('ro')])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->select('categories.*')
                ->selectRaw('(select count(1) - 1 from categories as _d where categories._lft between _d._lft and _d._rgt) as depth')
                ->with(['translations', 'page.translations'])->orderBy('_lft'))
            ->columns([
                TextColumn::make('name')->label('Element')
                    ->state(fn (Category $record) => str_repeat('—  ', (int) $record->depth).$record->label('ro'))
                    ->weight(fn (Category $record) => $record->depth <= 1 ? 'bold' : null)
                    ->description(fn (Category $record) => ($p = $record->page?->translation('ro')?->path) !== null ? '/'.ltrim($p.'/', '/') : 'fără pagină'),
                ToggleColumn::make('show_in_menu')->label('În meniu')
                    ->afterStateUpdated(fn () => PageSaver::flushCaches())
                    ->disabled(fn (Category $record) => $record->isRoot()),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'published' ? 'Activ' : 'Ascuns')
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'warning'),
                TextColumn::make('page.status')->label('Pagina')->badge()
                    ->formatStateUsing(fn (?string $state) => $state === 'published' ? 'publicată' : 'ciornă')
                    ->color(fn (?string $state) => $state === 'published' ? 'gray' : 'warning'),
            ])
            ->recordActions([
                Action::make('up')->label('Mută mai sus')->iconButton()->tooltip('Mută mai sus')->icon('heroicon-m-arrow-up')->color('gray')
                    ->visible(fn (Category $record) => ! $record->isRoot() && $record->getPrevSibling())
                    ->action(fn (Category $record) => tap($record->up(), fn () => PageSaver::flushCaches())),
                Action::make('down')->label('Mută mai jos')->iconButton()->tooltip('Mută mai jos')->icon('heroicon-m-arrow-down')->color('gray')
                    ->visible(fn (Category $record) => ! $record->isRoot() && $record->getNextSibling())
                    ->action(fn (Category $record) => tap($record->down(), fn () => PageSaver::flushCaches())),
                EditAction::make()->iconButton(),
                Action::make('delete')->label('Șterge')->iconButton()->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription('Elementul dispare din meniu. Pagina legată rămâne (o poți șterge separat la Pagini).')
                    ->visible(fn (Category $record) => ! $record->isRoot() && $record->isLeaf())
                    ->action(function (Category $record) {
                        DB::transaction(fn () => tap($record->translations()->delete(), fn () => $record->delete()));
                        PageSaver::flushCaches();
                        Notification::make()->title('Elementul a fost scos din meniu')->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    public static function fill(Category $c): array
    {
        $data = $c->only(['page_id', 'parent_id', 'show_in_menu', 'status']);
        foreach ($c->translations as $t) {
            $data['tr'][$t->locale] = $t->only(['name', 'menu_label']);
        }

        return $data;
    }

    public static function persist(Category $c, array $data): Category
    {
        DB::transaction(function () use ($c, $data) {
            $c->fill(collect($data)->only(['page_id', 'show_in_menu', 'status'])->all());
            $parentId = $data['parent_id'] ?? null;
            if (! $c->exists) {
                $parentId ??= Category::whereIsRoot()->value('id');
                $parentId ? $c->appendToNode(Category::findOrFail($parentId)) : $c->makeRoot(); // first item = the menu root
            } elseif (! $c->isRoot() && $parentId && (int) $parentId !== (int) $c->parent_id) {
                $c->appendToNode(Category::findOrFail($parentId));
            }
            $c->save();
            foreach ($data['tr'] ?? [] as $locale => $f) {
                if (blank($f['name'] ?? null)) {
                    if ($locale !== Locales::default()) {
                        $c->translations()->where('locale', $locale)->delete();
                    }

                    continue;
                }
                $c->saveTranslation($locale, ['name' => trim($f['name']), 'menu_label' => filled($f['menu_label'] ?? null) ? trim($f['menu_label']) : null]);
            }
        });
        PageSaver::flushCaches();

        return $c->refresh();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenuItems::route('/'),
            'create' => CreateMenuItem::route('/create'),
            'edit' => EditMenuItem::route('/{record}/edit'),
        ];
    }
}
