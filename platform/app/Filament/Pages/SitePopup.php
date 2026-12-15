<?php

namespace App\Filament\Pages;

use App\Models\Media;
use App\Models\PageTranslation;
use App\Models\Setting;
use App\Support\Promo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** The popup visitors see when they enter the site (Romanian pages). */
class SitePopup extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Popup site';

    protected static ?string $title = 'Popup la intrarea în site';

    protected static ?string $slug = 'popup-site';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('content.manage') ?? false;
    }

    public function mount(): void
    {
        $s = Promo::settings();
        $this->form->fill(['enabled' => (bool) $s['enabled'], 'title' => $s['title'], 'text' => $s['text'], 'button' => $s['button'],
            'link' => $s['link'], 'quote' => (bool) $s['quote'], 'media' => array_map('strval', (array) $s['media']),
            'delay' => (string) $s['delay'], 'days' => (string) $s['days'], 'again' => false]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Ce apare')
                ->description('Fereastra apare după câteva secunde, o singură dată pentru fiecare vizitator, doar pe paginile în limba română. Nu apare peste '
                    .'bannerul de cookie-uri, pe paginile cu formulare (ofertă, contact, configurator, carieră) și nici pe pagina pe care o recomandă. '
                    .'Pe telefon apare jos, mică, fără să acopere pagina. Scrie doar ce este adevărat: fără prețuri sau promisiuni neverificate.')
                ->columns(2)
                ->schema([
                    Toggle::make('enabled')->label('Afișează popup-ul pe site')->columnSpanFull(),
                    TextInput::make('title')->label('Titlu')->required()->maxLength(90)->columnSpanFull(),
                    Textarea::make('text')->label('Text')->rows(3)->maxLength(320)->columnSpanFull(),
                    TextInput::make('button')->label('Textul butonului')->maxLength(40),
                    Select::make('link')->label('Duce la pagina')->native(false)->searchable()->required()
                        ->options(fn () => PageTranslation::where('locale', 'ro')->where('path', '!=', '')->orderBy('path')
                            ->with('page')->get()->filter(fn ($t) => $t->page?->status === 'published')
                            ->mapWithKeys(fn ($t) => [$t->path => $t->title.' — /'.$t->path.'/'])->all()),
                    Toggle::make('quote')->label('Arată și butonul „Solicită ofertă”')->columnSpanFull(),
                    Select::make('media')->label('Poze (una sau două)')->multiple()->maxItems(2)->native(false)->searchable()->columnSpanFull()
                        ->options(fn () => Media::where('mime', 'like', 'image/%')->where('mime', '!=', 'image/svg+xml')->latest('id')->limit(400)->get()
                            ->mapWithKeys(fn ($m) => [(string) $m->id => ($m->publicAlt() ?: $m->original_name).' ('.$m->folder.')'])->all())
                        ->helperText('Pozele vin din Biblioteca media. Cele de acum sunt din folderul „showroom”.'),
                    Select::make('delay')->label('Apare după')->native(false)->required()
                        ->options(['2' => '2 secunde', '4' => '4 secunde', '8' => '8 secunde', '15' => '15 secunde']),
                    Select::make('days')->label('Același vizitator îl mai vede')->native(false)->required()
                        ->options(['1' => 'după o zi', '7' => 'după 7 zile', '30' => 'după 30 de zile', '0' => 'niciodată (doar o dată)']),
                    Toggle::make('again')->label('Arată-l din nou tuturor (și celor care l-au închis)')->columnSpanFull()
                        ->helperText('Bifează când schimbi mesajul, ca să-l vadă și vizitatorii care l-au închis deja.'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Salvează')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        foreach (['title', 'text', 'button', 'link'] as $k) {
            Setting::put('promo', $k, trim((string) ($d[$k] ?? '')));
        }
        Setting::put('promo', 'enabled', (bool) $d['enabled']);
        Setting::put('promo', 'quote', (bool) $d['quote']);
        Setting::put('promo', 'media', array_values(array_map('intval', $d['media'] ?? [])));
        Setting::put('promo', 'delay', (int) $d['delay']);
        Setting::put('promo', 'days', (int) $d['days']);
        if ($d['again'] ?? false) {
            Setting::put('promo', 'version', (int) Promo::settings()['version'] + 1);
            $this->data['again'] = false;
        }
        Notification::make()->title('Popup salvat')->body($d['enabled'] ? 'Apare pe site pentru vizitatorii noi.' : 'Popup-ul este oprit.')->success()->send();
    }
}
