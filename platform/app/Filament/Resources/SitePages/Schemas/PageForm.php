<?php

namespace App\Filament\Resources\SitePages\Schemas;

use App\Models\Language;
use App\Models\Media;
use App\Models\Page;
use App\Services\PageSaver;
use App\Support\Locales;
use App\Support\Translations;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class PageForm
{
    public const TEMPLATES = [
        'default' => 'Pagină de conținut', 'legal' => 'Pagină legală', 'home' => 'Pagina principală',
        'contact' => 'Contact', 'quote' => 'Solicită ofertă', 'configurator' => 'Configurator', 'portfolio' => 'Portofoliu',
        'careers' => 'Carieră (cu formular de aplicare)',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Conținut')
                ->description('Româna este obligatorie. Pentru celelalte limbi, lasă titlul gol dacă pagina nu există în limba respectivă.')
                ->schema([Tabs::make('Limbi')->contained(false)->tabs(self::languageTabs())])
                ->columnSpan(2),

            Group::make([
                Section::make('Publicare')->schema([
                    Select::make('status')->label('Stare')->required()->default('draft')->native(false)
                        ->options(['draft' => 'Ciornă (nu apare pe site)', 'published' => 'Publicată']),
                    DateTimePicker::make('published_at')->label('Data publicării')->seconds(false)
                        ->helperText('Se completează automat la prima publicare.'),
                    Toggle::make('is_indexable')->label('Poate apărea în Google')->default(true),
                    Toggle::make('in_sitemap')->label('Inclusă în sitemap')->default(true),
                ]),
                Section::make('Structură')->schema([
                    Select::make('template')->label('Tip pagină')->required()->default('default')->native(false)
                        ->options(fn (?Page $record) => $record && in_array($record->template, PageSaver::SYSTEM_TEMPLATES, true)
                            ? self::TEMPLATES
                            : array_intersect_key(self::TEMPLATES, array_flip(['default', 'legal'])))
                        ->disabled(fn (?Page $record) => $record && in_array($record->template, PageSaver::SYSTEM_TEMPLATES, true))
                        ->dehydrated(fn (?Page $record) => ! ($record && in_array($record->template, PageSaver::SYSTEM_TEMPLATES, true))),
                    Select::make('parent_id')->label('Pagina-părinte')->native(false)->searchable()
                        ->options(fn (?Page $record) => self::parentOptions($record))
                        ->placeholder('— niciuna (pagină de prim nivel) —')
                        ->helperText('Adresa paginii începe cu adresa părintelui. Dacă o schimbi la o pagină publicată, adresa veche trimite automat (301) la cea nouă.')
                        ->hidden(fn (?Page $record) => $record?->template === 'home'),
                    TextInput::make('sort')->label('Ordine între pagini surori')->numeric()->default(0),
                ]),
            ])->columnSpan(1),
        ]);
    }

    protected static function parentOptions(?Page $record): array
    {
        $exclude = [];
        if ($record) { // a page cannot move under itself or its own subtree
            $queue = [$record->id];
            while ($queue) {
                $id = array_shift($queue);
                $exclude[] = $id;
                $queue = array_merge($queue, Page::where('parent_id', $id)->pluck('id')->all());
            }
        }

        return Page::with(['translations' => fn ($q) => $q->where('locale', Locales::default())])
            ->whereNotIn('id', $exclude)->where('template', '!=', 'home')->get()
            ->sortBy(fn ($p) => $p->translations->first()?->path)
            ->mapWithKeys(function ($p) {
                $t = $p->translations->first();
                $depth = substr_count((string) $t?->path, '/');

                return [$p->id => str_repeat('— ', $depth).($t?->title ?? '#'.$p->id)];
            })->all();
    }

    protected static function languageTabs(): array
    {
        $default = Locales::default();

        return Language::orderByDesc('is_default')->orderBy('sort')->get()->map(function (Language $lang) use ($default) {
            $req = $lang->code === $default;

            return Tab::make($lang->native_name ?? strtoupper($lang->code))
                ->badge($lang->is_active ? null : 'inactivă')
                ->schema([
                    Group::make([
                        Grid::make(2)->schema([
                            TextInput::make('title')->label('Titlu')->required($req)->maxLength(160)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) {
                                    if (blank($get('slug')) && filled($state)) {
                                        $set('slug', Str::slug($state));
                                    }
                                }),
                            TextInput::make('slug')->label('Adresă (ultima parte a URL-ului)')->maxLength(120)
                                ->rule('nullable')->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                                ->validationMessages(['regex' => 'Doar litere mici fără diacritice, cifre și cratime.'])
                                ->helperText(fn (?Page $record) => ($p = $record?->translations->firstWhere('locale', $lang->code)?->path) !== null
                                    ? 'Adresa actuală: '.Locales::url($p, $lang->code)
                                    : 'Se completează automat din titlu.')
                                ->hidden(fn (?Page $record) => $record?->template === 'home'),
                        ]),
                        Grid::make(2)->visible(! $req)->schema([
                            Select::make('status')->label('Stare traducere')->native(false)->selectablePlaceholder(false)
                                ->options(Translations::STATES)->default('review')->helperText(Translations::STATES_HELP),
                            Group::make([
                                TextEntry::make('sync')->label('Față de textul în română')
                                    ->state(fn (?Page $record) => self::syncState($record, $lang->code)),
                                Toggle::make('mark_synced')->label('Am verificat traducerea față de textul românesc actual')
                                    ->visible(fn (?Page $record) => $record && Translations::state($record, $lang->code) === 'outdated'),
                            ]),
                        ]),
                        TextEntry::make('terms')->label('Dicționar tehnic pentru această pagină')->html()
                            ->state(fn (?Page $record) => self::termsHint($record, $lang->code))
                            ->visible(fn (?Page $record) => ! $req && filled(self::termsHint($record, $lang->code))),
                        self::blocks(),
                        Section::make('SEO și rezumat')->collapsed()->compact()->schema([
                            TextInput::make('meta_title')->label('Titlu în Google')->maxLength(70)
                                ->live(debounce: 500)->hint(fn (?string $state) => mb_strlen((string) $state).' / 60')
                                ->helperText('Gol = titlul paginii + „| Ferestre Partner”.'),
                            Textarea::make('meta_description')->label('Descriere în Google')->rows(2)->maxLength(170)
                                ->live(debounce: 500)->hint(fn (?string $state) => mb_strlen((string) $state).' / 155')
                                ->helperText('Gol = începutul primului paragraf.'),
                            Textarea::make('excerpt')->label('Rezumat (pentru liste de pagini)')->rows(2)->maxLength(300),
                        ]),
                    ])->statePath('tr.'.$lang->code),
                ]);
        })->all();
    }

    protected static function syncState(?Page $record, string $locale): string
    {
        return match ($record ? Translations::state($record, $locale) : 'missing') {
            'missing' => 'Pagina nu are încă versiune în această limbă.',
            'outdated' => 'Textul în română s-a modificat după ultima actualizare a acestei traduceri. Actualizează traducerea sau confirmă mai jos că e încă valabilă.',
            default => 'La zi cu versiunea în română.',
        };
    }

    /** Terms from the technical dictionary that appear in the Romanian page, with the equivalent to use. */
    protected static function termsHint(?Page $record, string $locale): ?string
    {
        static $cache = [];
        if (! $record) {
            return null;
        }
        $key = $record->id.$locale;
        if (! array_key_exists($key, $cache)) {
            $ro = $record->translations->firstWhere('locale', Locales::default());
            $terms = Translations::termsIn(implode(' ', Translations::texts($ro)), $locale);
            $cache[$key] = $terms ? '<ul class="fp-terms">'.collect($terms)->map(fn ($t) => '<li><strong>'.e($t['term']).'</strong> → '
                .($t['keep'] ? 'nu se traduce' : e($t['expected'] ?: '— lipsește din dicționar'))
                .($t['approved'] ? '' : ' <em>(propus, de verificat)</em>').'</li>')->implode('').'</ul>' : null;
        }

        return $cache[$key];
    }

    public static function blocks(): Builder
    {
        // a formatted text is held by the editor as a document tree while the form is open: read its words
        $words = function ($v) use (&$words): string {
            if (! is_array($v)) {
                return strip_tags((string) $v);
            }

            return trim(($v['text'] ?? '').' '.implode(' ', array_map($words, array_filter($v, 'is_array'))));
        };
        $preview = fn (?array $state, string $fallback, string $key = 'text') => filled($t = trim($words($state[$key] ?? ''))) ? Str::limit(preg_replace('/\s+/', ' ', $t), 80) : $fallback;

        return Builder::make('blocks')->label('Blocuri de conținut')
            ->addActionLabel('Adaugă bloc')->addBetweenActionLabel('Inserează bloc aici')
            ->collapsible()->collapsed()->cloneable()->reorderableWithButtons()->blockNumbers(false)
            ->blockPickerColumns(3)
            ->blocks([
                Block::make('heading')->label(fn (?array $state) => $state === null ? 'Titlu de secțiune' : '§ '.$preview($state, 'Titlu'))
                    ->icon('heroicon-o-hashtag')
                    ->schema([
                        Grid::make(5)->schema([
                            Select::make('level')->label('Mărime')->native(false)->default('2')->selectablePlaceholder(false)
                                ->options(['2' => 'Titlu secțiune', '3' => 'Subtitlu', '4' => 'Titlu mic', '5' => 'Etichetă', '6' => 'Etichetă mică']),
                            TextInput::make('text')->label('Text')->required()->maxLength(200)->columnSpan(3),
                            Select::make('align')->label('Aliniere')->native(false)->placeholder('stânga')->options(['center' => 'centrat', 'right' => 'dreapta']),
                        ]),
                    ]),
                Block::make('paragraph')->label(fn (?array $state) => $state === null ? 'Paragraf' : $preview($state, 'Paragraf'))
                    ->icon('heroicon-o-bars-3-bottom-left')
                    ->schema([
                        RichEditor::make('text')->hiddenLabel()->required()
                            ->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['undo', 'redo']])
                            ->helperText('Selectează cuvintele și apasă B pentru text îngroșat. Enter = rând nou în același paragraf.'),
                        Select::make('align')->label('Aliniere')->native(false)->placeholder('stânga')->options(['center' => 'centrat', 'right' => 'dreapta'])->columnSpan(1),
                        Hidden::make('format'),
                    ]),
                Block::make('list')->label(fn (?array $state) => $state === null ? 'Listă' : 'Listă: '.Str::limit(implode(' · ', array_slice(Arr::flatten((array) ($state['items'] ?? [])), 0, 3)), 70))
                    ->icon('heroicon-o-list-bullet')
                    ->schema([
                        Repeater::make('items')->label('Elemente')->simple(TextInput::make('item')->required()->maxLength(300))
                            ->addActionLabel('Adaugă element')->reorderableWithButtons()->minItems(1)->defaultItems(1),
                        Toggle::make('ordered')->label('Listă numerotată (pași în ordine)'),
                    ]),
                Block::make('image')->label(fn (?array $state) => $state === null ? 'Imagine' : 'Imagine'.(filled($state['alt'] ?? null) ? ': '.Str::limit($state['alt'], 60) : ''))
                    ->icon('heroicon-o-photo')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('media_id')->label('Alege din bibliotecă')->searchable()->allowHtml()->native(false)
                                ->getSearchResultsUsing(fn (string $search) => Media::where('mime', 'like', 'image/%')
                                    ->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
                                    ->latest('id')->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => self::mediaOption($m)])->all())
                                ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? self::mediaOption($m) : null)
                                ->helperText('Caută după numele fișierului sau textul alternativ.'),
                            FileUpload::make('upload')->label('sau încarcă o imagine nouă')
                                ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/avif'])
                                ->disk('media')->directory('pagini/'.date('Y'))->visibility('public')->maxSize(20 * 1024)
                                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'imagine', 60, '')
                                    .'-'.Str::lower(Str::random(6)).'.'.strtolower($file->getClientOriginalExtension())),
                        ]),
                        TextInput::make('alt')->label('Text alternativ (ce se vede în imagine)')->maxLength(200)
                            ->helperText('Pentru cititoare de ecran și Google. Gol = textul alternativ din bibliotecă.'),
                        Grid::make(4)->schema([
                            Select::make('w')->label('Lățime (din coloană)')->native(false)->placeholder('toată lățimea')
                                ->options(collect(range(10, 95, 5))->mapWithKeys(fn ($v) => [$v => $v.'%'])->all()),
                            Select::make('align')->label('Aliniere')->native(false)->placeholder('stânga')->options(['center' => 'centrat', 'right' => 'dreapta']),
                            TextInput::make('caption')->label('Text sub imagine')->maxLength(120),
                            TextInput::make('href')->label('La click, deschide pagina')->maxLength(500)->placeholder('gol = mărește poza')
                                ->rule('nullable')->rule('regex:#^(/|https?://)#')
                                ->validationMessages(['regex' => 'Adresa trebuie să înceapă cu / sau https://.']),
                        ]),
                    ]),
                Block::make('button')->label(fn (?array $state) => $state === null ? 'Link / buton' : 'Link: '.$preview($state, 'Link'))
                    ->icon('heroicon-o-link')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('text')->label('Text')->required()->maxLength(80),
                            TextInput::make('href')->label('Adresă')->required()->maxLength(500)
                                ->placeholder('/solicita-oferta/ sau https://…')
                                ->rule('regex:#^(/|https?://|mailto:|tel:)#')
                                ->validationMessages(['regex' => 'Adresa trebuie să înceapă cu /, https://, mailto: sau tel:.']),
                            Select::make('align')->label('Aliniere')->native(false)->placeholder('stânga')->options(['center' => 'centrat', 'right' => 'dreapta']),
                        ]),
                    ]),
                Block::make('faq')->label(fn (?array $state) => $state === null ? 'Întrebări frecvente' : 'Întrebări frecvente ('.count($state['items'] ?? []).')')
                    ->icon('heroicon-o-question-mark-circle')
                    ->schema([
                        Repeater::make('items')->label('Întrebări')->addActionLabel('Adaugă întrebare')->reorderableWithButtons()
                            ->minItems(1)->defaultItems(1)->collapsible()
                            ->itemLabel(fn (array $state) => $state['q'] ?? null)
                            ->schema([
                                TextInput::make('q')->label('Întrebarea')->required()->maxLength(200)
                                    ->helperText('Cum ar întreba un client, ex. „Ce profil PVC aleg pentru o casă pasivă?”'),
                                RichEditor::make('a')->label('Răspunsul')->required()->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['undo', 'redo']])
                                    ->helperText('Răspuns verificat, fără promisiuni comerciale. Apare pe pagină și în datele structurate FAQPage.'),
                                Select::make('media_id')->label('Poză în răspuns (opțional)')->searchable()->allowHtml()->native(false)
                                    ->getSearchResultsUsing(fn (string $search) => self::mediaSearch($search))
                                    ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? self::mediaOption($m) : null),
                                Hidden::make('alt'),
                            ]),
                    ]),
                Block::make('video')->label(fn (?array $state) => $state === null ? 'Video YouTube' : 'Video: '.$preview($state, 'YouTube', 'src'))
                    ->icon('heroicon-o-play')
                    ->schema([
                        TextInput::make('src')->label('Link YouTube')->required()->url()->maxLength(300)
                            ->rule('regex:#^https://(www\.)?(youtube\.com/watch\?v=|youtu\.be/)#')
                            ->validationMessages(['regex' => 'Introdu un link YouTube (youtube.com/watch?v=… sau youtu.be/…).'])
                            ->helperText('Video-ul se încarcă doar după ce vizitatorul apasă „Redă” (fără cookie-uri YouTube înainte).'),
                        TextInput::make('title')->label('Titlul video-ului')->maxLength(150),
                    ]),
                Block::make('row')->label(fn (?array $state) => $state === null ? 'Început rând cu coloane' : '▥ Rând cu coloane: '.(is_array($state['cols'] ?? null) ? implode(' / ', $state['cols']) : ($state['cols'] ?? '')).' %')
                    ->icon('heroicon-o-view-columns')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('cols')->label('Lățimea coloanelor (%)')->required()->default('50, 50')->columnSpan(2)
                                ->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : $state)
                                ->rule('regex:/^\s*\d+(\.\d+)?(\s*[,;\/ ]\s*\d+(\.\d+)?)*\s*$/')
                                ->validationMessages(['regex' => 'Scrie lățimile separate prin virgulă, ex. 50, 50 sau 33, 33, 33.'])
                                ->helperText('Blocurile de după acest bloc intră în prima coloană; „Coloana următoare” trece la următoarea; „Sfârșit rând” închide rândul.'),
                            Select::make('valign')->label('Aliniere verticală')->native(false)->placeholder('sus')->options(['middle' => 'la mijloc', 'bottom' => 'jos']),
                        ]),
                        Hidden::make('max'),
                    ]),
                Block::make('col')->label('↦ Coloana următoare')->icon('heroicon-o-arrow-right')->schema([]),
                Block::make('row_end')->label('▭ Sfârșit rând cu coloane')->icon('heroicon-o-stop')->schema([]),
                Block::make('gallery')->label(fn (?array $state) => $state === null ? 'Galerie foto' : 'Galerie foto ('.count($state['items'] ?? []).' poze)')
                    ->icon('heroicon-o-squares-2x2')
                    ->schema([
                        Select::make('cols')->label('Poze pe rând')->native(false)->default('4')->selectablePlaceholder(false)->options(['2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6']),
                        Repeater::make('items')->label('Poze')->addActionLabel('Adaugă poză')->reorderableWithButtons()->minItems(1)->collapsible()->grid(2)
                            ->schema([
                                Select::make('media_id')->label('Imagine din bibliotecă')->required()->searchable()->allowHtml()->native(false)
                                    ->getSearchResultsUsing(fn (string $search) => self::mediaSearch($search))
                                    ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? self::mediaOption($m) : null),
                                TextInput::make('caption')->label('Text sub poză')->maxLength(120),
                                Hidden::make('alt'),
                            ]),
                    ]),
                Block::make('banner')->label(fn (?array $state) => $state === null ? 'Poză lată (bandă)' : 'Poză lată'.(filled($state['text'] ?? null) ? ': '.Str::limit($state['text'], 50) : ''))
                    ->icon('heroicon-o-rectangle-group')
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('media_id')->label('Imagine din bibliotecă')->required()->searchable()->allowHtml()->native(false)
                                ->getSearchResultsUsing(fn (string $search) => self::mediaSearch($search))
                                ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? self::mediaOption($m) : null)->columnSpan(2),
                            Select::make('r')->label('Proporție')->native(false)->default('1.78')->selectablePlaceholder(false)
                                ->options(['1' => 'pătrat', '1.33' => '4:3', '1.5' => '3:2', '1.78' => '16:9', '2' => '2:1', '2.4' => 'panoramic', '3' => '3:1', '4' => '4:1']),
                        ]),
                        Textarea::make('text')->label('Text scris pe poză (opțional)')->rows(2)->maxLength(220),
                    ]),
                Block::make('spacer')->label('Spațiu')->icon('heroicon-o-arrows-up-down')
                    ->schema([Select::make('h')->label('Înălțime')->native(false)->default('50')->selectablePlaceholder(false)->options(['25' => 'mic', '50' => 'mediu', '75' => 'mare', '100' => 'foarte mare'])]),
                Block::make('divider')->label('Linie despărțitoare')->icon('heroicon-o-minus')->schema([]),
            ]);
    }

    public static function mediaSearch(string $search): array
    {
        return Media::where('mime', 'like', 'image/%')
            ->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
            ->latest('id')->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => self::mediaOption($m)])->all();
    }

    public static function mediaOption(Media $m): string
    {
        $name = e(Str::limit($m->altText('ro') ?: ($m->original_name ?: basename($m->path)), 60));

        return '<span style="display:flex;gap:.6rem;align-items:center"><img src="'.e($m->fallbackUrl(480)).'" alt="" style="width:56px;height:40px;object-fit:cover;border-radius:3px" loading="lazy"><span>'.$name.'</span></span>';
    }
}
