<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\KioskCommand;
use App\Models\KioskDevice;
use App\Models\Media;
use App\Models\Setting;
use App\Services\MediaService;
use App\Support\Kiosk;
use App\Support\KioskApp;
use BackedEnum;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The presentation tablet on the showroom table: the tablets running the app (status, commands), setting up a new
 * one (QR code), the maintenance PIN, what it shows while nobody touches it and which parts of the catalogue.
 */
class KioskSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDeviceTablet;

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Tabletă de prezentare';

    protected static ?string $title = 'Tableta de prezentare';

    protected static ?string $slug = 'tableta-de-prezentare';

    public ?array $data = [];

    /** The setup QR code just made (data URI), its pairing code and until when both work. */
    public ?string $qr = null;

    public ?string $pairCode = null;

    public ?int $pairUntil = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('content.manage') ?? false;
    }

    public function mount(): void
    {
        $s = Kiosk::settings();
        $this->form->fill([
            'enabled' => (bool) $s['enabled'],
            'slides' => array_map('strval', (array) $s['slides']),
            'upload' => [],
            'slide_seconds' => (string) $s['slide_seconds'],
            'idle' => (string) $s['idle'],
            'hidden' => array_map('strval', (array) $s['hidden']),
            'portfolio' => (bool) $s['portfolio'],
            'showroom' => (bool) $s['showroom'],
            'featured' => array_values((array) $s['featured']),
            'pin' => null,
            'wifi_ssid' => null,
            'wifi_password' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Tabletele din showroom')
                ->description('Fiecare tabletă cu aplicația Ferestre Partner raportează aici o dată pe minut. Comenzile ajung la ea în cel mult un minut.')
                ->schema(fn () => $this->deviceComponents()),

            Section::make('Pregătește o tabletă nouă')
                ->description('O tabletă resetată la setările din fabrică devine, la prima pornire, tableta de prezentare: '
                    .'rulează doar aplicația Ferestre Partner, fără bara de sus, fără butoanele Android și fără alte aplicații.')
                ->collapsible()->collapsed(fn () => KioskDevice::exists() && ! $this->qr)
                ->columns(2)
                ->schema([
                    TextEntry::make('apk_state')->hiddenLabel()->columnSpanFull()->html()->state(fn () => self::apkHtml()),
                    TextInput::make('wifi_ssid')->label('Numele rețelei Wi-Fi din showroom')->maxLength(32)->dehydrated(false)
                        ->helperText('Opțional. Tableta se conectează singură la această rețea în timpul configurării.'),
                    TextInput::make('wifi_password')->label('Parola Wi-Fi')->password()->revealable()->maxLength(63)->dehydrated(false)
                        ->helperText('Intră doar în codul QR; nu se salvează nicăieri.'),
                    Actions::make([
                        Action::make('makeQr')->label('Generează codul QR')->icon('heroicon-o-qr-code')
                            ->disabled(fn () => ! KioskApp::apk())
                            ->action(fn (Get $get) => $this->makeQr($get('wifi_ssid'), $get('wifi_password'))),
                    ])->columnSpanFull(),
                    View::make('filament.pages.kiosk-qr')->columnSpanFull()->visible(fn () => (bool) $this->qr)
                        ->viewData(fn () => ['qr' => $this->qr, 'code' => $this->pairCode, 'until' => $this->pairUntil]),
                    TextEntry::make('setup')->label('Pașii, pe tabletă')->columnSpanFull()->html()->state(fn () => self::setupHtml()),
                ]),

            Section::make('PIN de administrare')
                ->description('Pe tabletă: șapte atingeri rapide în colțul din stânga sus, apoi PIN-ul, deschid ecranul de administrare '
                    .'(Wi-Fi, reîncărcare, scoaterea din modul de prezentare). Tableta primește PIN-ul de aici și îl verifică și fără internet.')
                ->schema([
                    TextInput::make('pin')->label(fn () => KioskApp::hasPin() ? 'PIN nou (lasă gol ca să rămână cel actual)' : 'PIN (4–8 cifre)')
                        ->password()->revealable()->regex('/^\d{4,8}$/')->maxLength(8)
                        ->validationMessages(['regex' => 'PIN-ul are între 4 și 8 cifre.'])
                        ->helperText(fn () => KioskApp::hasPin() ? 'Un PIN este setat.' : 'Niciun PIN setat: până la setarea lui, ecranul de administrare de pe tabletă se deschide fără PIN.'),
                ]),

            Section::make('Aplicația web a tabletei')
                ->collapsed()
                ->schema([
                    Toggle::make('enabled')->label('Catalogul pentru tabletă este pornit'),
                    TextEntry::make('address')->hiddenLabel()->html()->state(fn () => self::addressHtml()),
                ]),

            Section::make('Prezentarea (când nimeni nu atinge tableta)')
                ->description('Pozele, actele firmei și reclamele rulează pe tot ecranul, una după alta. Un document sau un afiș '
                    .'care nu are forma ecranului se arată întreg, pe un fundal estompat, ca să se poată citi. '
                    .'Un videoclip rulează fără sunet până la capăt.')
                ->columns(2)
                ->schema([
                    FileUpload::make('upload')->label('Încarcă poze, documente sau reclame')->multiple()->maxFiles(20)->columnSpanFull()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'application/pdf'])
                        ->disk('media')->directory(Kiosk::FOLDER.'/'.date('Y'))->visibility('public')->maxSize(200 * 1024)
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'tableta', 60, '')
                            .'-'.Str::lower(Str::random(6)).'.'.strtolower($file->getClientOriginalExtension()))
                        ->helperText(fn () => self::uploadHelp()),
                    Repeater::make('slides')->label('Ce rulează, în ordine')->columnSpanFull()
                        ->simple(Select::make('id')->hiddenLabel()->native(false)->searchable()->required()
                            ->options(fn () => self::mediaOptions()))
                        ->reorderable()->reorderableWithDragAndDrop()->addActionLabel('Adaugă din Biblioteca media')
                        ->defaultItems(0)
                        ->helperText('Trage de mâner ca să schimbi ordinea. Fișierele încărcate mai sus se adaugă la sfârșit când salvezi. '
                            .'Lista goală = se arată automat sliderul de pe prima pagină, afișul de angajare și pozele din showroom.'),
                    Actions::make([
                        Action::make('fillAutomatic')->label('Pornește de la selecția automată')->icon('heroicon-o-sparkles')->color('gray')
                            ->action(function (Get $get, Set $set) {
                                // a repeater's own state: one keyed item per row
                                $set('slides', collect(Kiosk::automaticIds())->mapWithKeys(fn ($id) => [(string) Str::uuid() => ['id' => (string) $id]])->all());
                            }),
                    ])->columnSpanFull()->visible(fn (Get $get) => blank($get('slides'))),
                    Select::make('slide_seconds')->label('Cât stă fiecare poză')->native(false)->required()
                        ->options(['5' => '5 secunde', '8' => '8 secunde', '12' => '12 secunde', '20' => '20 de secunde', '30' => '30 de secunde']),
                    Select::make('idle')->label('Revine la prezentare după')->native(false)->required()
                        ->options(['45' => '45 de secunde fără atingere', '90' => '90 de secunde fără atingere',
                            '180' => '3 minute fără atingere', '300' => '5 minute fără atingere'])
                        ->helperText('Cu 10 secunde înainte apare un mesaj cu butonul „Continui să răsfoiesc”.'),
                ]),

            Section::make('Ce poate răsfoi clientul')
                ->description('Produsele vin din categoriile și paginile site-ului (doar cele publicate și afișate în meniu), '
                    .'lucrările din Portofoliu, pozele din folderul „showroom”. Ce schimbi pe site apare pe tabletă în cel mult 10 minute.')
                ->columns(2)
                ->schema([
                    CheckboxList::make('hidden')->label('Ascunde de pe tabletă')->columnSpanFull()->columns(2)
                        ->options(fn () => self::topCategories())
                        ->helperText('O categorie ascunsă își ascunde și subcategoriile.'),
                    Toggle::make('portfolio')->label('Arată „Lucrări realizate”'),
                    Toggle::make('showroom')->label('Arată „Showroom”'),
                    Select::make('featured')->label('Pe pagina „Profile și culori”')->multiple()->searchable()->native(false)->columnSpanFull()
                        ->options(fn () => self::nodeOptions())
                        ->helperText('Gol = automat: sistemele de profile (Salamander, Aluprof, Reynaers) și pagina Culori, grupate pe categorii.'),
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
        $slides = array_values(array_unique(array_filter(array_map('intval', $d['slides'] ?? []))));
        $added = 0;
        if ($uploads = array_values((array) ($d['upload'] ?? []))) {
            if (! $slides) {               // the first upload: keep what was rolling, then the new files
                $slides = Kiosk::automaticIds();
            }
            $svc = app(MediaService::class);
            foreach ($uploads as $path) {
                $id = $svc->fromDiskPath($path, ['rights' => 'own'])->id;
                if (! in_array($id, $slides, true)) {
                    $slides[] = $id;
                    $added++;
                }
            }
        }
        Setting::put('kiosk', 'enabled', (bool) $d['enabled']);
        Setting::put('kiosk', 'slides', $slides);
        Setting::put('kiosk', 'slide_seconds', (int) $d['slide_seconds']);
        Setting::put('kiosk', 'idle', (int) $d['idle']);
        Setting::put('kiosk', 'hidden', array_values(array_map('intval', $d['hidden'] ?? [])));
        Setting::put('kiosk', 'portfolio', (bool) $d['portfolio']);
        Setting::put('kiosk', 'showroom', (bool) $d['showroom']);
        Setting::put('kiosk', 'featured', array_values(array_filter((array) ($d['featured'] ?? []), 'is_string')));
        if (filled($d['pin'] ?? null)) {
            KioskApp::setPin($d['pin']);
        }
        Kiosk::forget();

        $this->form->fill(array_merge($d, ['slides' => array_map('strval', $slides), 'upload' => [], 'pin' => null]));
        Notification::make()->title('Tableta a fost actualizată')
            ->body(($added ? $added.' fișier(e) noi adăugate în prezentare. ' : '').'Tableta preia schimbările la următoarea revenire în prezentare (cel mult 10 minute).')
            ->success()->send();
    }

    /** @return array<string, string> */
    protected static function mediaOptions(): array
    {
        $label = function (Media $m) {
            $kind = str_starts_with((string) $m->mime, 'video/') ? 'video' : ($m->mime === 'application/pdf' ? 'PDF'
                : ($m->width && $m->height ? $m->width.'×'.$m->height : 'imagine'));

            return ($m->publicAlt() ?: $m->original_name).' — '.$m->folder.' ('.$kind.')';
        };

        return Media::where(fn ($q) => $q->where('mime', 'like', 'image/%')->where('mime', '!=', 'image/svg+xml')->orWhereIn('mime', ['video/mp4', 'application/pdf']))
            ->orderByRaw('folder like ? desc', [Kiosk::FOLDER.'%'])->latest('id')->limit(600)->get()
            ->mapWithKeys(fn (Media $m) => [(string) $m->id => $label($m)])->all();
    }

    /** @return array<string, string> */
    protected static function topCategories(): array
    {
        $root = Category::whereIsRoot()->first();

        return $root ? $root->children()->where('status', 'published')->where('show_in_menu', true)->defaultOrder()->get()
            ->mapWithKeys(fn (Category $c) => [(string) $c->id => $c->label('ro')])->all() : [];
    }

    /** The real limit of this server, so nobody waits for an upload that cannot finish. */
    protected static function uploadHelp(): string
    {
        $bytes = function (string $v): int {
            $n = (int) $v;

            return match (strtolower(substr(trim($v), -1))) {
                'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n
            };
        };
        $limit = min(array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size')), 200 * 1024 ** 2]));

        return 'Documente (certificate, autorizații, diplome, broșuri, fișe de profil): PDF — fiecare pagină rulează ca o imagine (cel mult 20 de pagini) — '
            .'sau scanate ca JPG ori PNG. Reclame: JPG, PNG sau video MP4. Pe acest server un fișier poate avea cel mult '.max(1, (int) floor($limit / 1024 ** 2)).' MB '
            .'(se mărește din cPanel → Select PHP Version → Options: upload_max_filesize și post_max_size).';
    }

    protected static function addressHtml(): HtmlString
    {
        $url = e(url('/tableta').'/');

        return new HtmlString('Adresa pe care o deschizi pe tabletă: <a href="'.$url.'" target="_blank" rel="noopener" class="font-semibold text-primary-600 underline">'
            .$url.'</a>. Pagina nu apare în Google și nu are legătură din site.');
    }

    protected static function setupHtml(): HtmlString
    {
        $apk = e(url('/tableta/aplicatie.apk'));
        $steps = [
            'Tableta trebuie să fie <strong>resetată la setările din fabrică</strong> (o tabletă nouă, scoasă din cutie, este). Nu adăuga niciun cont Google înainte.',
            'Pornește-o. Pe primul ecran („Bun venit” / „Welcome”, cu alegerea limbii) <strong>atinge de 6 ori la rând același loc</strong> pe ecran: se deschide cititorul de coduri QR.',
            'Dacă cere, conectează-o la Wi-Fi. Scanează codul QR de mai sus.',
            'Tableta descarcă aplicația de pe site, verifică semnătura ei și termină singură configurarea (câteva minute). La final se deschide prezentarea Ferestre Partner.',
            'În câteva minute tableta apare mai sus, la „Tabletele din showroom”. Codul QR și codul de asociere sunt bune 24 de ore, pentru o singură tabletă.',
        ];
        $alt = 'Dacă tableta nu deschide cititorul QR după cele 6 atingeri (unele tablete fără serviciile Google nu îl au), se poate configura '
            .'de pe un calculator cu cablu USB, tot pe o tabletă resetată și fără cont adăugat: activează „Opțiuni pentru dezvoltatori” → „Depanare USB”, apoi rulează <br>'
            .'<code>adb install ferestre-partner-tableta.apk</code><br><code>adb shell dpm set-device-owner '.KioskApp::ADMIN.'</code><br>'
            .'Aplicația se descarcă de la <a href="'.$apk.'" class="text-primary-600 underline">'.$apk.'</a>. '
            .'Apoi, pe tabletă: 7 atingeri în colțul din stânga sus → codul de asociere de 6 cifre (butonul de mai sus îl generează).';

        return new HtmlString('<ol class="list-decimal space-y-1 ps-5 text-sm">'.implode('', array_map(fn ($s) => '<li>'.$s.'</li>', $steps)).'</ol>'
            .'<p class="mt-3 text-sm">'.$alt.'</p>'
            .'<p class="mt-3 text-sm">Pune tableta pe un suport cu încărcător: în modul de prezentare ecranul rămâne aprins cât timp tableta se încarcă. '
            .'Actualizările Android se instalează noaptea (02:00–05:00). O versiune nouă a aplicației, publicată pe site, se instalează singură.</p>');
    }

    /** @return list<Component> */
    protected function deviceComponents(): array
    {
        $devices = KioskDevice::orderBy('id')->get();
        if ($devices->isEmpty()) {
            return [TextEntry::make('no_devices')->hiddenLabel()
                ->state('Nicio tabletă asociată încă. Folosește „Pregătește o tabletă nouă” de mai jos.')];
        }

        return $devices->map(fn (KioskDevice $d) => Section::make($d->name)->compact()
            ->description($d->online() ? 'Funcționează' : 'Nu răspunde'.($d->last_seen_at ? ' din '.$d->last_seen_at->diffForHumans() : ''))
            ->icon($d->online() ? 'heroicon-s-check-circle' : 'heroicon-s-exclamation-triangle')
            ->iconColor($d->online() ? 'success' : 'danger')
            ->schema([
                TextEntry::make('device_'.$d->id)->hiddenLabel()->html()->state(self::deviceHtml($d)),
                Actions::make([
                    ...collect(KioskCommand::TYPES)->map(fn ($label, $type) => Action::make('cmd_'.$type.'_'.$d->id)->label($label)
                        ->color('gray')->size('sm')->icon(match ($type) {
                            'reload' => 'heroicon-o-arrow-path', 'clear' => 'heroicon-o-trash', default => 'heroicon-o-power'
                        })
                        ->action(fn () => $this->command($d->id, $type)))->values()->all(),
                    Action::make('rename_'.$d->id)->label('Redenumește')->color('gray')->size('sm')->icon('heroicon-o-pencil')
                        ->schema([TextInput::make('name')->label('Nume')->required()->maxLength(80)->default($d->name)])
                        ->action(function (array $data) use ($d) {
                            $d->update(['name' => $data['name']]);
                        }),
                    Action::make('forget_'.$d->id)->label('Scoate din listă')->color('danger')->size('sm')->icon('heroicon-o-x-mark')
                        ->requiresConfirmation()->modalHeading('Scoți tableta din listă?')
                        ->modalDescription('Tableta nu mai primește comenzi și PIN-ul nou; catalogul continuă să ruleze pe ea. Se asociază din nou cu un cod nou.')
                        ->action(fn () => KioskDevice::whereKey($d->id)->delete()),
                ]),
            ]))->all();
    }

    protected static function deviceHtml(KioskDevice $d): HtmlString
    {
        $row = fn (string $k, ?string $v) => $v === null || $v === '' ? '' : '<div><span class="text-gray-500">'.e($k).':</span> '.e($v).'</div>';
        $state = ['standby' => 'rulează prezentarea', 'app' => 'un client răsfoiește catalogul'][$d->state] ?? null;
        $pending = $d->commands()->whereNull('done_at')->where('created_at', '>', now()->subDay())->pluck('type')
            ->map(fn ($t) => KioskCommand::TYPES[$t] ?? $t)->implode(', ');
        $apk = KioskApp::apk();
        $up = $apk && $d->app_code && $d->app_code < $apk['version_code'] ? ' — se actualizează la '.$apk['version_name'] : '';

        return new HtmlString('<div class="grid gap-1 text-sm sm:grid-cols-2">'
            .$row('Acum', $d->online() ? $state : null)
            .$row('Ultimul raport', $d->last_seen_at?->format('d.m.Y H:i'))
            .$row('Baterie', $d->battery !== null ? $d->battery.'%'.($d->charging ? ', la încărcat' : ', NU este la încărcat') : null)
            .$row('Mod de prezentare blocat', $d->owner ? 'da' : 'nu — tableta nu a fost configurată cu codul QR sau cu adb')
            .$row('Tabletă', trim(($d->model ?? '').($d->android ? ', Android '.$d->android : '')))
            .$row('Aplicația', $d->app_version ? $d->app_version.$up : null)
            .$row('În așteptare', $pending ?: null)
            .$row('Ultima eroare', $d->error)
            .'</div>');
    }

    public function command(int $deviceId, string $type): void
    {
        abort_unless(isset(KioskCommand::TYPES[$type]) && KioskDevice::whereKey($deviceId)->exists(), 404);
        KioskCommand::create(['kiosk_device_id' => $deviceId, 'type' => $type, 'user_id' => auth()->id()]);
        Notification::make()->title('Comanda a fost trimisă')->body('Tableta o primește la următorul raport (cel mult un minut).')->success()->send();
    }

    public function makeQr(?string $ssid, ?string $password): void
    {
        if (! KioskApp::apk()) {
            return;
        }
        $this->pairCode = KioskApp::newPairCode();
        $this->pairUntil = KioskApp::pairExpires();
        $payload = json_encode(KioskApp::provisioning($this->pairCode, $ssid, $password), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->qr = (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'eccLevel' => EccLevel::L,
            'outputBase64' => true,
            'addQuietzone' => true,
        ])))->render($payload);
    }

    protected static function apkHtml(): HtmlString
    {
        $apk = KioskApp::apk();
        if (! $apk) {
            return new HtmlString('<p class="text-sm text-danger-600">Fișierul aplicației Android lipsește de pe server (resources/tableta). '
                .'El vine cu pachetul de actualizare al site-ului.</p>');
        }

        return new HtmlString('<p class="text-sm">Aplicația Android Ferestre Partner, versiunea <strong>'.e($apk['version_name']).'</strong> ('
            .number_format($apk['size'] / 1024, 0, ',', '.').' KB), se descarcă de tabletă direct de pe site.</p>');
    }

    /** @return array<string, string> every catalogue page, under its path */
    protected static function nodeOptions(): array
    {
        $nodes = Kiosk::payload()['nodes'] ?? [];
        $path = function (string $id) use ($nodes) {
            $parts = [];
            for ($n = $nodes[$id] ?? null; $n; $n = $n['parent'] ? ($nodes[$n['parent']] ?? null) : null) {
                array_unshift($parts, $n['title']);
            }

            return implode(' › ', $parts);
        };

        return collect(array_keys($nodes))->mapWithKeys(fn ($id) => [$id => $path($id)])->all();
    }
}
