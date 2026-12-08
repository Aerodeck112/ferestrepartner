<?php

namespace App\Filament\Pages;

use App\Filament\Resources\SitePages\Schemas\PageForm;
use App\Models\Media;
use App\Models\Project;
use App\Models\Setting;
use App\Support\HomeSlides;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

/** Home page slider: which project photos rotate in the hero, in what order, and how fast. */
class HomePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = -1;

    protected static ?string $navigationLabel = 'Prima pagină';

    protected static ?string $title = 'Prima pagină — slider';

    protected static ?string $slug = 'prima-pagina';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('content.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'slides' => array_values(Setting::get('home', 'slides', [])),
            'interval' => HomeSlides::interval(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Imagini')
                ->description('Fotografii din lucrările voastre care se schimbă în partea de sus a primei pagini, sub titlu. Alegeți lucrarea, iar fotografia ei principală se completează singură (o puteți schimba). Folosiți fotografii late (peisaj), de cel puțin 1600 px lățime.')
                ->schema([
                    Repeater::make('slides')->hiddenLabel()->maxItems(HomeSlides::MAX)->reorderableWithButtons()->collapsible()
                        ->addActionLabel('Adaugă o imagine')->defaultItems(0)->columns(2)
                        ->itemLabel(fn (array $state) => ($p = Project::find($state['project_id'] ?? null)) ? $p->t('title', 'ro') : 'Imagine')
                        ->schema([
                            Select::make('project_id')->label('Lucrarea (pentru legendă și link)')->native(false)->searchable()
                                ->options(fn () => Project::published()->with('translations')->get()->mapWithKeys(fn (Project $p) => [$p->id => $p->t('title', 'ro')])->sort()->all())
                                ->live()
                                ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                    if ($state && blank($get('media_id')) && ($m = Project::with(['cover', 'media'])->find($state)?->coverImage())) {
                                        $set('media_id', $m->id);
                                    }
                                })
                                ->helperText('Opțional. Fără lucrare, imaginea apare fără legendă.'),
                            Select::make('media_id')->label('Fotografia')->required()->searchable()->allowHtml()->native(false)
                                ->getSearchResultsUsing(fn (string $search) => Media::where('mime', 'like', 'image/%')
                                    ->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
                                    ->latest('id')->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => PageForm::mediaOption($m)])->all())
                                ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? PageForm::mediaOption($m) : null)
                                ->helperText('Caută după numele fișierului sau textul alternativ.'),
                        ]),
                    TextEntry::make('auto')->hiddenLabel()->html()
                        ->visible(fn (Get $get) => blank($get('slides')))
                        ->state(fn () => self::automaticHtml()),
                ]),
            Section::make('Ritm')->schema([
                TextInput::make('interval')->label('Cât stă fiecare imagine')->suffix('secunde')
                    ->numeric()->integer()->minValue(4)->maxValue(15)->required()
                    ->helperText('Derularea se oprește singură când vizitatorul ține mouse-ul pe butoane, când apasă pauză sau când a cerut sistemului mai puțină animație.'),
            ]),
        ]);
    }

    protected static function automaticHtml(): HtmlString
    {
        $items = collect(HomeSlides::get('ro'))->map(fn ($s) => '<li style="display:flex;gap:.6rem;align-items:center;margin:.3rem 0"><img src="'.e($s['media']->fallbackUrl(480)).'" alt="" style="width:72px;height:44px;object-fit:cover;border-radius:3px"><span>'.e($s['title'] ?? 'Fără legendă').'</span></li>')->implode('');

        return new HtmlString('<p style="margin-bottom:.4rem">Nu ați ales nimic, așa că se folosesc automat fotografiile lucrărilor verificate din portofoliu:</p><ul>'.$items.'</ul>');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label('Salvează')->submit('save'),
                    Action::make('view')->label('Vezi pe site')->color('gray')->url(fn () => \App\Support\Locales::url(''))->openUrlInNewTab(),
                ])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $slides = collect($data['slides'] ?? [])->filter(fn ($s) => filled($s['media_id'] ?? null))
            ->map(fn ($s) => ['media_id' => (int) $s['media_id'], 'project_id' => filled($s['project_id'] ?? null) ? (int) $s['project_id'] : null])
            ->values()->all();
        Setting::put('home', 'slides', $slides);
        Setting::put('home', 'slide_interval', (int) $data['interval']);
        Cache::flush(); // rendered page fragments
        Notification::make()->title('Prima pagină salvată')->success()->send();
    }
}
