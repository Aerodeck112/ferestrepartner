<?php

namespace App\Filament\Pages;

use App\Filament\Resources\SitePages\Schemas\PageForm;
use App\Models\Media;
use App\Models\Page as SitePage;
use App\Support\Locales;
use App\Models\Setting;
use App\Support\HomeSlides;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

/** Home page slider: photo, title and button of each slide (per language), their order, and how fast they change. */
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
            Section::make('Slide-uri')
                ->description('Sliderul din partea de sus a primei pagini, cu aspectul celui de pe site-ul vechi: o fotografie pe toată lățimea, un titlu mare și un buton alb. Folosiți fotografii late (peisaj), de cel puțin 1600 px lățime.')
                ->schema([
                    Repeater::make('slides')->hiddenLabel()->maxItems(HomeSlides::MAX)->reorderableWithButtons()->collapsible()
                        ->addActionLabel('Adaugă un slide')->defaultItems(0)->columns(2)
                        ->itemLabel(fn (array $state) => str_replace("\n", ' ', (string) ($state['heading']['ro'] ?? '')) ?: 'Slide')
                        ->schema([
                            Select::make('media_id')->label('Fotografia')->required()->searchable()->allowHtml()->native(false)->columnSpanFull()
                                ->getSearchResultsUsing(fn (string $search) => Media::where('mime', 'like', 'image/%')
                                    ->where(fn ($q) => $q->where('original_name', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
                                    ->latest('id')->limit(30)->get()->mapWithKeys(fn (Media $m) => [$m->id => PageForm::mediaOption($m)])->all())
                                ->getOptionLabelUsing(fn ($value) => ($m = Media::find($value)) ? PageForm::mediaOption($m) : null)
                                ->helperText('Caută după numele fișierului sau textul alternativ.'),
                            Textarea::make('heading.ro')->label('Titlu')->required()->rows(3)->maxLength(120)
                                ->helperText('Fiecare rând scris aici apare pe un rând separat în slider.'),
                            TextInput::make('button.ro')->label('Textul butonului')->maxLength(40)
                                ->helperText('Gol = numele paginii alese mai jos.'),
                            Select::make('page_id')->label('Butonul deschide pagina')->native(false)->searchable()->columnSpanFull()
                                ->options(fn () => SitePage::published()->with('translations')->get()
                                    ->mapWithKeys(fn (SitePage $p) => [$p->id => ($p->translation('ro')?->title ?? '—').' ('.($p->translation('ro')?->path !== null ? '/'.$p->translation('ro')->path : '').')'])->sort()->all())
                                ->helperText('În celelalte limbi, butonul duce la versiunea paginii în limba respectivă.'),
                            Section::make('Traduceri')->collapsed()->compact()->columnSpanFull()
                                ->description('Gol = se afișează textul în română (așa era și pe site-ul vechi). Butonul folosește numele paginii traduse.')
                                ->schema(fn () => Locales::all()->pluck('code')->reject(fn ($c) => $c === Locales::default())->flatMap(fn ($c) => [
                                    Textarea::make("heading.$c")->label('Titlu — '.strtoupper($c))->rows(2)->maxLength(120),
                                    TextInput::make("button.$c")->label('Buton — '.strtoupper($c))->maxLength(40),
                                ])->all())->columns(2),
                        ]),
                    TextEntry::make('auto')->hiddenLabel()->html()
                        ->visible(fn (Get $get) => blank($get('slides')))
                        ->state(fn () => self::automaticHtml()),
                ]),
            Section::make('Ritm')->schema([
                TextInput::make('interval')->label('Cât stă fiecare slide')->suffix('secunde')
                    ->numeric()->integer()->minValue(4)->maxValue(15)->required()
                    ->helperText('Pe site-ul vechi: 9 secunde. Derularea se oprește când vizitatorul navighează cu tastatura în slider, când apasă pauză sau când a cerut sistemului mai puțină animație.'),
            ]),
        ]);
    }

    protected static function automaticHtml(): HtmlString
    {
        $items = collect(HomeSlides::get('ro'))->map(fn ($s) => '<li style="display:flex;gap:.6rem;align-items:center;margin:.3rem 0"><img src="'.e($s['media']->fallbackUrl(480)).'" alt="" style="width:72px;height:44px;object-fit:cover;border-radius:3px"><span>'.e($s['title'] ?? 'Fără legendă').'</span></li>')->implode('');

        return new HtmlString('<p style="margin-bottom:.4rem">Nu ați ales niciun slide, așa că se folosesc automat fotografiile lucrărilor verificate din portofoliu, cu numele lucrării ca titlu:</p><ul>'.$items.'</ul>');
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
        $clean = fn ($v) => array_filter(array_map(fn ($x) => trim((string) $x), (array) $v), 'strlen');
        $slides = collect($data['slides'] ?? [])->filter(fn ($s) => filled($s['media_id'] ?? null))
            ->map(fn ($s) => ['media_id' => (int) $s['media_id'], 'page_id' => filled($s['page_id'] ?? null) ? (int) $s['page_id'] : null,
                'heading' => $clean($s['heading'] ?? []), 'button' => $clean($s['button'] ?? []),
                'project_id' => filled($s['project_id'] ?? null) ? (int) $s['project_id'] : null])
            ->values()->all();
        Setting::put('home', 'slides', $slides);
        Setting::put('home', 'slide_interval', (int) $data['interval']);
        Cache::flush(); // rendered page fragments
        Notification::make()->title('Prima pagină salvată')->success()->send();
    }
}
