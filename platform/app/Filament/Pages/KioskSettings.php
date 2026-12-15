<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Media;
use App\Models\Setting;
use App\Services\MediaService;
use App\Support\Kiosk;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** The showroom tablet: what it shows while nobody touches it, how long, and which parts of the catalogue. */
class KioskSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDeviceTablet;

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Tabletă showroom';

    protected static ?string $title = 'Tableta din showroom';

    protected static ?string $slug = 'tableta-showroom';

    public ?array $data = [];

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
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Deschide tableta')
                ->schema([
                    Toggle::make('enabled')->label('Aplicația pentru tabletă este pornită'),
                    TextEntry::make('address')->hiddenLabel()->html()->state(fn () => self::addressHtml()),
                ]),

            Section::make('Prezentarea (când nimeni nu atinge tableta)')
                ->description('Pozele, actele firmei și reclamele rulează pe tot ecranul, una după alta. Un document sau un afiș '
                    .'care nu are forma ecranului se arată întreg, pe un fundal estompat, ca să se poată citi. '
                    .'Un videoclip rulează fără sunet până la capăt.')
                ->columns(2)
                ->schema([
                    FileUpload::make('upload')->label('Încarcă poze, acte sau reclame')->multiple()->maxFiles(20)->columnSpanFull()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4'])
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
                ]),

            Section::make('Cum se pregătește tableta')->collapsed()
                ->schema([TextEntry::make('setup')->hiddenLabel()->html()->state(fn () => self::setupHtml())]),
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
        Kiosk::forget();

        $this->form->fill(array_merge($d, ['slides' => array_map('strval', $slides), 'upload' => []]));
        Notification::make()->title('Tableta a fost actualizată')
            ->body(($added ? $added.' fișier(e) noi adăugate în prezentare. ' : '').'Tableta preia schimbările la următoarea revenire în prezentare (cel mult 10 minute).')
            ->success()->send();
    }

    /** @return array<string, string> */
    protected static function mediaOptions(): array
    {
        $label = function (Media $m) {
            $kind = str_starts_with((string) $m->mime, 'video/') ? 'video' : ($m->width && $m->height ? $m->width.'×'.$m->height : 'imagine');

            return ($m->publicAlt() ?: $m->original_name).' — '.$m->folder.' ('.$kind.')';
        };

        return Media::where(fn ($q) => $q->where('mime', 'like', 'image/%')->where('mime', '!=', 'image/svg+xml')->orWhere('mime', 'video/mp4'))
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

        return 'Acte de firmă (certificate, autorizații, diplome): scanate sau fotografiate ca JPG sau PNG; PDF-urile nu se pot afișa în prezentare. '
            .'Reclame: JPG, PNG sau video MP4. Pe acest server un fișier poate avea cel mult '.max(1, (int) floor($limit / 1024 ** 2)).' MB '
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
        $url = e(url('/tableta').'/');
        $steps = [
            'Conectează tableta la Wi-Fi-ul din showroom și ține-o la încărcat (suport cu cablu).',
            'Deschide în Chrome adresa <strong>'.$url.'</strong>.',
            'Din meniul Chrome (⋮) alege <strong>Adaugă pe ecranul de pornire</strong> / <strong>Instalează aplicația</strong>. Pornește apoi tableta din pictograma „Ferestre Partner”: se deschide pe tot ecranul, fără bara browserului.',
            'Lasă aplicația deschisă un minut, cu internet: își copiază pozele pe tabletă și merge mai departe chiar dacă pică Wi-Fi-ul.',
            'Setări Android → Afișaj: ecranul să nu se stingă (timp de inactivitate maxim sau „Mod zi”). Aplicația cere și ea ecranului să rămână aprins.',
            'Ca clientul să nu poată ieși din aplicație: Setări → Securitate → <strong>Fixarea aplicației</strong> (Screen pinning). Pentru deblocare se ține apăsat Înapoi + Recente și se cere PIN-ul.',
            'Orientarea poate fi orizontală sau verticală; aplicația se adaptează singură.',
        ];

        return new HtmlString('<ol class="list-decimal space-y-1 ps-5 text-sm">'.implode('', array_map(fn ($s) => '<li>'.$s.'</li>', $steps)).'</ol>'
            .'<p class="mt-3 text-sm">Când nimeni nu atinge ecranul, rulează prezentarea. La prima atingere se deschid cele două canaturi și apar produsele. '
            .'Butonul „Prezentare” din dreapta sus pornește din nou prezentarea.</p>');
    }
}
