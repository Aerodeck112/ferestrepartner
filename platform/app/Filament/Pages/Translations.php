<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Filament\Resources\Languages\LanguageResource;
use App\Filament\Resources\SitePages\PageResource;
use App\Filament\Resources\TranslationTerms\TranslationTermResource;
use App\Models\Language;
use App\Models\Page as SitePage;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Services\Ai\ContentWriter;
use App\Services\PageSaver;
use App\Services\TranslationTransfer;
use App\Support\Locales;
use App\Support\Translations as Tr;
use App\Support\UiStrings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Translation Manager (brief §16): coverage per language, review / approval, changes of the Romanian source,
 * localized addresses, Excel round-trip for translators. AI-assisted translation (and descriptions for Google) create
 * „Sugestii AI” that a person applies; the buttons exist only while an AI provider is configured and within budget.
 */
class Translations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Traduceri';

    protected static ?string $title = 'Traduceri';

    protected static ?string $slug = 'traduceri';

    protected string $view = 'filament.pages.translations';

    public const WITHOUT_ZIP = 'Până atunci, traducerile se pot scrie direct în pagini, în tabul fiecărei limbi.';

    public const STATE_LABELS = ['missing' => 'Lipsă', 'draft' => 'Ciornă', 'review' => 'De revizuit', 'approved' => 'Aprobată', 'outdated' => 'De actualizat'];

    public const STATE_COLORS = ['missing' => 'gray', 'draft' => 'gray', 'review' => 'warning', 'approved' => 'success', 'outdated' => 'danger'];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('translations.manage') ?? false;
    }

    /** Languages other than the source, active first. */
    public static function targets(): \Illuminate\Support\Collection
    {
        return Language::where('code', '!=', Locales::default())->orderByDesc('is_active')->orderBy('sort')->get();
    }

    protected static function localeOptions(): array
    {
        return self::targets()->mapWithKeys(fn ($l) => [$l->code => $l->native_name.($l->is_active ? '' : ' (inactivă)')])->all();
    }

    /** Coverage cards (published pages only; drafts are not part of the site yet). */
    public function getStats(): array
    {
        $default = Locales::default();
        $pages = SitePage::published()->with('translations')->get();
        $projects = Project::published()->with('translations')->get();
        $out = [];
        foreach (self::targets() as $lang) {
            $counts = array_fill_keys(array_keys(self::STATE_LABELS), 0);
            $noDesc = 0;
            $termPages = 0;
            foreach ($pages as $p) {
                $counts[Tr::state($p, $lang->code)]++;
                $t = $p->translations->firstWhere('locale', $lang->code);
                if ($t && $t->isPublic() && blank($t->meta_description)) {
                    $noDesc++;
                }
                if ($t && Tr::terminologyIssues($p->translations->firstWhere('locale', $default), $t)) {
                    $termPages++;
                }
            }
            [$ui, $uiTotal] = UiStrings::coverage($lang->code);
            $out[] = [
                'lang' => $lang, 'total' => $pages->count(), 'counts' => $counts,
                'public' => $counts['review'] + $counts['approved'] + $counts['outdated'],
                'no_desc' => $noDesc, 'term_pages' => $termPages,
                'projects' => $projects->filter(fn ($p) => $p->hasTranslation($lang->code))->count(), 'projects_total' => $projects->count(),
                'ui' => $ui, 'ui_total' => $uiTotal,
            ];
        }

        return $out;
    }

    public function table(Table $table): Table
    {
        $default = Locales::default();
        $columns = [
            TextColumn::make('ro_title')->label('Pagina (română)')->wrap()
                ->state(fn (SitePage $record) => $record->translations->firstWhere('locale', $default)?->title ?? '#'.$record->id)
                ->description(fn (SitePage $record) => '/'.ltrim(($record->translations->firstWhere('locale', $default)?->path ?? '').'/', '/'))
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('translations', fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%"))),
            TextColumn::make('status')->label('Pagina')->badge()
                ->formatStateUsing(fn ($state) => $state === 'published' ? 'Publicată' : 'Ciornă')
                ->color(fn ($state) => $state === 'published' ? 'success' : 'gray')->toggleable(isToggledHiddenByDefault: true),
        ];
        foreach (self::targets() as $lang) {
            $code = $lang->code;
            $columns[] = TextColumn::make("lang_$code")->label(strtoupper($code))->badge()->alignCenter()
                ->tooltip($lang->native_name.($lang->is_active ? '' : ' — limbă inactivă'))
                ->state(fn (SitePage $record) => Tr::state($record, $code))
                ->formatStateUsing(fn ($state) => self::STATE_LABELS[$state] ?? $state)
                ->color(fn ($state) => self::STATE_COLORS[$state] ?? 'gray')
                ->toggleable(isToggledHiddenByDefault: ! $lang->is_active);
        }

        return $table
            ->query(SitePage::query()->with('translations')->orderBy(
                PageTranslation::select('path')->whereColumn('page_id', 'pages.id')->where('locale', $default)->limit(1)
            ))
            ->columns($columns)
            ->recordUrl(fn (SitePage $record) => PageResource::getUrl('edit', ['record' => $record]))
            ->filters([
                Filter::make('state')
                    ->schema([
                        Select::make('locale')->label('Limba')->options(self::localeOptions())->native(false),
                        Select::make('state')->label('Situația traducerii')->native(false)->options(self::STATE_LABELS + ['no_desc' => 'Fără descriere Google']),
                    ])->columns(2)->columnSpan(2)
                    ->query(fn (Builder $query, array $data) => self::filterState($query, $data['locale'] ?? null, $data['state'] ?? null))
                    ->indicateUsing(fn (array $data) => filled($data['locale'] ?? null) && filled($data['state'] ?? null)
                        ? strtoupper($data['locale']).': '.(self::STATE_LABELS[$data['state']] ?? 'Fără descriere Google') : null),
                SelectFilter::make('status')->label('Pagina')->options(['published' => 'Publicate', 'draft' => 'Ciorne'])->default('published'),
            ])
            ->filtersFormColumns(3)
            ->toolbarActions([
                BulkActionGroup::make([
                    $this->statusBulk('approved', 'Aprobă traducerile', Heroicon::OutlinedCheckBadge, 'success',
                        'Confirmi că traducerile au fost verificate de un vorbitor nativ față de textul românesc actual.'),
                    $this->statusBulk('review', 'Marchează „De revizuit”', Heroicon::OutlinedEye, 'warning', null),
                    $this->statusBulk('draft', 'Ascunde de pe site (ciornă)', Heroicon::OutlinedEyeSlash, 'danger',
                        'Versiunile alese nu vor mai apărea pe site, în sitemap și în hreflang până le publici din nou.'),
                    BulkAction::make('sync')->label('Marchează la zi cu româna')->icon(Heroicon::OutlinedArrowPath)
                        ->modalDescription('Folosește când modificarea din română nu schimbă sensul traducerii (ex. o corectură).')
                        ->schema([self::localesField()])
                        ->action(fn (Collection $records, array $data) => $this->sync($records, $data['locales'])),
                    BulkAction::make('slugs')->label('Adrese traduse din titlu')->icon(Heroicon::OutlinedLink)
                        ->modalDescription('Adresa paginii în limba aleasă se generează din titlul tradus (ex. /en/about-us/). Adresa veche trimite automat (301) la cea nouă, inclusiv pentru subpagini. Fă asta după ce titlul a fost verificat.')
                        ->schema([Select::make('locale')->label('Limba')->options(self::localeOptions())->required()->native(false)])
                        ->action(fn (Collection $records, array $data) => $this->localizeSlugs($records, $data['locale'])),
                    BulkAction::make('ai_translate')->label('Traduce cu AI')->icon(Heroicon::OutlinedSparkles)
                        ->visible(fn () => ContentWriter::available())
                        ->modalDescription('Pentru fiecare pagină aleasă se cere o traducere furnizorului AI, folosind dicționarul tehnic. Rezultatele apar în „Sugestii AI”; nimic nu ajunge pe site până nu le aplici. Fiecare pagină înseamnă o cerere plătită (vezi Partner AI › Setări).')
                        ->schema([
                            Select::make('locale')->label('Limba')->options(self::localeOptions())->required()->native(false),
                            Radio::make('scope')->label('Ce pagini')->default('needed')->required()->options([
                                'needed' => 'Doar cele fără traducere, cu traducere ciornă sau de actualizat',
                                'all' => 'Toate paginile alese (și cele deja traduse)',
                            ]),
                        ])
                        ->action(fn (Collection $records, array $data) => $this->queueAi('translation', $records, $data['locale'], $data['scope'] === 'all'))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('ai_meta')->label('Descrieri Google cu AI')->icon(Heroicon::OutlinedSparkles)
                        ->visible(fn () => ContentWriter::available())
                        ->modalDescription('Se propune descrierea afișată în Google pentru paginile care există în limba aleasă. Rezultatele apar în „Sugestii AI”, pentru verificare.')
                        ->schema([
                            Select::make('locale')->label('Limba')->options(Language::orderBy('sort')->pluck('native_name', 'code')->all())->required()->native(false),
                            Radio::make('scope')->label('Ce pagini')->default('needed')->required()->options([
                                'needed' => 'Doar cele fără descriere', 'all' => 'Toate paginile alese',
                            ]),
                        ])
                        ->action(fn (Collection $records, array $data) => $this->queueAi('meta', $records, $data['locale'], $data['scope'] === 'all'))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('export')->label('Export Excel pentru traducător')->icon(Heroicon::OutlinedArrowDownTray)
                        ->schema([Select::make('locale')->label('Limba')->options(self::localeOptions())->required()->native(false)])
                        ->action(fn (Collection $records, array $data) => $this->download($data['locale'], $records->modelKeys())),
                ])->label('Acțiuni pe paginile alese'),
            ])
            ->emptyStateHeading('Nicio pagină în această situație')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50);
    }

    protected static function localesField(): CheckboxList
    {
        return CheckboxList::make('locales')->label('Limbile')->options(self::localeOptions())->required()->columns(4)
            ->default(fn () => Locales::active()->pluck('code')->reject(fn ($c) => $c === Locales::default())->values()->all());
    }

    public static function filterState(Builder $query, ?string $locale, ?string $state): Builder
    {
        if (blank($locale) || blank($state)) {
            return $query;
        }
        $default = Locales::default();
        $outdated = 'NOT (page_translations.source_hash <=> (select r.content_hash from page_translations r where r.page_id = page_translations.page_id and r.locale = ?))';

        return match ($state) {
            'missing' => $query->whereDoesntHave('translations', fn ($q) => $q->where('locale', $locale)),
            'draft' => $query->whereHas('translations', fn ($q) => $q->where('locale', $locale)->where('status', 'draft')),
            'outdated' => $query->whereHas('translations', fn ($q) => $q->where('locale', $locale)->where('status', '!=', 'draft')->whereRaw($outdated, [$default])),
            'review', 'approved' => $query->whereHas('translations', fn ($q) => $q->where('locale', $locale)->where('status', $state)->whereRaw("NOT ($outdated)", [$default])),
            'no_desc' => $query->whereHas('translations', fn ($q) => $q->where('locale', $locale)->where('status', '!=', 'draft')
                ->where(fn ($q) => $q->whereNull('meta_description')->orWhere('meta_description', ''))),
            default => $query,
        };
    }

    protected function statusBulk(string $status, string $label, $icon, string $color, ?string $confirm): BulkAction
    {
        return BulkAction::make("status_$status")->label($label)->icon($icon)->color($color)
            ->modalDescription($confirm)->schema([self::localesField()])
            ->action(function (Collection $records, array $data) use ($status) {
                $n = 0;
                foreach (PageTranslation::whereIn('page_id', $records->modelKeys())->whereIn('locale', $data['locales'])->get() as $t) {
                    $t->status = $status;
                    if ($status === 'approved') { // approval = checked against the current Romanian text
                        $t->source_hash = PageTranslation::where('page_id', $t->page_id)->where('locale', Locales::default())->value('content_hash');
                    }
                    $n += (int) $t->isDirty();
                    $t->save();
                }
                PageSaver::flushCaches();
                Notification::make()->title("Traduceri actualizate: $n")->success()->send();
            })->deselectRecordsAfterCompletion();
    }

    protected function sync(Collection $records, array $locales): void
    {
        $n = 0;
        foreach (PageTranslation::whereIn('page_id', $records->modelKeys())->whereIn('locale', $locales)->get() as $t) {
            $t->source_hash = PageTranslation::where('page_id', $t->page_id)->where('locale', Locales::default())->value('content_hash');
            $n += (int) $t->isDirty();
            $t->save();
        }
        Notification::make()->title("Marcate la zi: $n")->success()->send();
    }

    protected function localizeSlugs(Collection $records, string $locale): void
    {
        $saver = app(PageSaver::class);
        $changed = [];
        // parents first, so each child gets its final parent path once
        $ordered = $records->load('translations')->sortBy(fn ($p) => substr_count((string) $p->translations->firstWhere('locale', $locale)?->path, '/'));
        foreach ($ordered as $page) {
            if ($path = $saver->localizeSlug($page->fresh(), $locale)) {
                $changed[] = $path;
            }
        }
        Notification::make()->title(count($changed) ? 'Adrese schimbate: '.count($changed) : 'Nicio adresă de schimbat')
            ->body(count($changed) ? 'Adresele vechi trimit automat (301) la cele noi. Exemple: '.collect($changed)->take(3)->map(fn ($p) => Locales::url($p, $locale))->implode(', ') : null)
            ->success()->send();
    }

    /** At most this many AI requests from one click (each one is billed). */
    public const AI_BATCH = 40;

    protected function queueAi(string $kind, Collection $records, string $locale, bool $all): void
    {
        $records->load('translations');
        $todo = $records->filter(function (SitePage $p) use ($kind, $locale, $all) {
            $t = $p->translations->firstWhere('locale', $locale);
            if ($kind === 'meta') {
                return $t && ($all || blank($t->meta_description));
            }

            return $locale !== Locales::default() && ($all || in_array(Tr::state($p, $locale), ['missing', 'draft', 'outdated'], true));
        });
        $skipped = $todo->count() > self::AI_BATCH ? $todo->count() - self::AI_BATCH : 0;
        foreach ($todo->take(self::AI_BATCH) as $page) {
            ContentWriter::queue($kind, $page, $locale);
        }
        $n = min($todo->count(), self::AI_BATCH);
        Notification::make()->title($n ? "Cereri trimise: $n" : 'Nicio pagină de tratat')
            ->body($n ? 'Rezultatele apar în „Sugestii AI” în câteva minute.'.($skipped ? " Restul de $skipped pagini: alege-le într-un pas următor." : '') : 'Paginile alese sunt deja traduse / au descriere. Alege „Toate paginile alese” pentru a le reface.')
            ->actions($n ? [Action::make('open')->label('Sugestii AI')->url(AiSuggestionResource::getUrl('index'))] : [])
            ->{$n ? 'success' : 'warning'}()->send();
    }

    public function download(string $locale, ?array $pageIds = null)
    {
        if (! \App\Support\Xlsx::guard('Fișierul Excel pentru traducător nu se poate genera pe acest server', self::WITHOUT_ZIP)) {
            return null;
        }
        $file = tempnam(sys_get_temp_dir(), 'fptr').'.xlsx';
        app(TranslationTransfer::class)->writeTo($file, $locale, $pageIds);

        return response()->download($file, 'traduceri-'.$locale.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Export Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->modalDescription('Toate paginile, cu textul în română și traducerea actuală. Traducătorul completează coloana „Traducere nouă”.')
                ->schema([Select::make('locale')->label('Limba')->options(self::localeOptions())->required()->native(false)])
                ->action(fn (array $data) => $this->download($data['locale'])),
            Action::make('import')->label('Import traduceri')->icon(Heroicon::OutlinedArrowUpTray)
                ->modalDescription('Fișierul exportat de aici, completat de traducător. Textele importate apar pe site ca „De revizuit”. O pagină nouă se creează doar dacă toate textele ei sunt traduse.')
                ->schema([
                    Select::make('locale')->label('Limba')->options(self::localeOptions())->required()->native(false),
                    FileUpload::make('file')->label('Fișier Excel (.xlsx)')->required()->disk('local')->directory('imports')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(10 * 1024),
                ])
                ->action(function (array $data) {
                    $path = Storage::disk('local')->path($data['file']);
                    if (! \App\Support\Xlsx::guard('Fișierul Excel nu se poate citi pe acest server', self::WITHOUT_ZIP)) {
                        Storage::disk('local')->delete($data['file']);

                        return;
                    }
                    try {
                        $r = app(TranslationTransfer::class)->import($path, $data['locale']);
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Fișierul nu a putut fi citit')->body('Folosește fișierul exportat din această pagină (.xlsx), fără coloane mutate.')->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                    Notification::make()->title("Import: {$r['updated']} pagini actualizate, {$r['created']} pagini noi")
                        ->body($r['skipped'] ? 'Sărite: '.implode('; ', array_slice($r['skipped'], 0, 6)).(count($r['skipped']) > 6 ? ' …' : '') : null)
                        ->{$r['skipped'] ? 'warning' : 'success'}()->persistent()->send();
                }),
            ActionGroup::make([
                Action::make('ai')->label('Sugestii AI')->icon(Heroicon::OutlinedSparkles)->url(AiSuggestionResource::getUrl('index')),
                Action::make('ui')->label('Texte interfață')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->url(UiTexts::getUrl()),
                Action::make('terms')->label('Dicționar tehnic')->icon(Heroicon::OutlinedBookOpen)->url(TranslationTermResource::getUrl()),
                Action::make('langs')->label('Limbi')->icon(Heroicon::OutlinedGlobeAlt)->url(LanguageResource::getUrl())
                    ->visible(fn () => auth()->user()?->can('settings.manage') ?? false),
            ])->label('Mai mult')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),
        ];
    }
}
