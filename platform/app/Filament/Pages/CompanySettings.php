<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;

/** Company facts used on the site (header, footer, contact page, schema.org, e-mails) and where new requests are sent. */
class CompanySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?string $navigationLabel = 'Date firmă și notificări';

    protected static ?string $title = 'Date firmă și notificări';

    protected static ?string $slug = 'setari/firma';

    public ?array $data = [];

    protected const COMPANY = ['legal_name', 'brand', 'vat_id', 'trade_register', 'founded', 'street', 'city', 'county', 'postal_code',
        'phone', 'email', 'whatsapp', 'facebook', 'instagram', 'google_review_url', 'geo_lat', 'geo_lng', 'maps_query'];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $data = [];
        foreach (self::COMPANY as $k) {
            $data['company'][$k] = Setting::get('company', $k);
        }
        foreach (['ro', 'en', 'hu', 'fr'] as $l) {
            $data['hours'][$l] = Setting::get('company', 'hours', [])[$l] ?? null;
        }
        foreach (['ga4_id', 'gtm_id', 'meta_pixel_id', 'ads_conversion'] as $k) {
            $data['tracking'][$k] = Setting::get('tracking', $k);
        }
        $data['retention_spam_days'] = (int) Setting::get('leads', 'retention_spam_days', 30);
        $data['retention_closed_months'] = (int) Setting::get('leads', 'retention_closed_months', 24);
        $data['alert_new_hours'] = (int) Setting::get('leads', 'alert_new_hours', 4);
        $data['alert_offer_days'] = (int) Setting::get('leads', 'alert_offer_days', 7);
        $data['notify_emails'] = array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('leads', 'notify_emails')))));
        $this->form->fill($data);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Solicitări')
                ->description('Cine primește e-mail la fiecare mesaj de contact sau cerere de ofertă (dacă lista e goală, se folosește e-mailul firmei) și cât timp se păstrează datele (GDPR).')
                ->columns(2)
                ->schema([
                    TagsInput::make('notify_emails')->label('Adrese de e-mail')->placeholder('adaugă o adresă și apasă Enter')
                        ->nestedRecursiveRules(['email'])->columnSpanFull(),
                    TextInput::make('retention_spam_days')->label('Spam și coș: ștergere definitivă după')->suffix('zile')
                        ->numeric()->integer()->minValue(1)->maxValue(365)->required(),
                    TextInput::make('retention_closed_months')->label('Solicitări închise (finalizate/pierdute): ștergere după')->suffix('luni')
                        ->numeric()->integer()->minValue(1)->maxValue(120)->required(),
                    TextInput::make('alert_new_hours')->label('Alertă: solicitare necontactată după')->suffix('ore')
                        ->numeric()->integer()->minValue(1)->maxValue(168)->required()
                        ->helperText('Alertele pentru solicitări se trimit între 8:00 și 20:00, cel mult o dată pe zi pentru aceeași solicitare.'),
                    TextInput::make('alert_offer_days')->label('Alertă: ofertă transmisă fără răspuns după')->suffix('zile')
                        ->numeric()->integer()->minValue(1)->maxValue(90)->required(),
                ]),
            Section::make('Măsurare și marketing')
                ->description('Opțional. Când completezi un cod, site-ul afișează bannerul de cookie-uri, iar instrumentul se încarcă doar pentru vizitatorii care acceptă. Gol = nimic nu se încarcă și nu apare niciun banner.')
                ->columns(2)->collapsed(fn () => blank(Setting::get('tracking', 'ga4_id')) && blank(Setting::get('tracking', 'gtm_id')) && blank(Setting::get('tracking', 'meta_pixel_id')) && blank(Setting::get('tracking', 'ads_conversion')))
                ->schema([
                    TextInput::make('tracking.ga4_id')->label('Google Analytics 4')->placeholder('G-XXXXXXXXXX')
                        ->rule('nullable')->rule('regex:/^G-[A-Z0-9]{4,16}$/')->validationMessages(['regex' => 'Format: G-XXXXXXXXXX']),
                    TextInput::make('tracking.gtm_id')->label('Google Tag Manager')->placeholder('GTM-XXXXXXX')
                        ->rule('nullable')->rule('regex:/^GTM-[A-Z0-9]{4,12}$/')->validationMessages(['regex' => 'Format: GTM-XXXXXXX'])
                        ->helperText('Dacă folosești Tag Manager, GA4 se configurează acolo.'),
                    TextInput::make('tracking.meta_pixel_id')->label('Meta (Facebook) Pixel')->placeholder('123456789012345')
                        ->rule('nullable')->rule('regex:/^[0-9]{10,20}$/')->validationMessages(['regex' => 'Doar cifre (10–20).']),
                    TextInput::make('tracking.ads_conversion')->label('Google Ads — conversie „Solicitare”')->placeholder('AW-123456789/AbCdEfGhIj')
                        ->rule('nullable')->rule('regex:/^AW-[0-9]{6,12}\/[A-Za-z0-9_-]{4,40}$/')->validationMessages(['regex' => 'Format: AW-123456789/eticheta-conversiei'])
                        ->helperText('Din Google Ads › Obiective › Conversii › Etichetă. Se trimite doar cu acordul de marketing, la fiecare formular trimis.'),
                ]),
            Section::make('Firmă')->columns(2)->schema([
                TextInput::make('company.legal_name')->label('Denumire legală')->required(),
                TextInput::make('company.brand')->label('Brand')->required(),
                TextInput::make('company.vat_id')->label('CUI'),
                TextInput::make('company.trade_register')->label('Nr. Registrul Comerțului'),
                TextInput::make('company.founded')->label('Anul înființării')->numeric()->minValue(1900)->maxValue((int) date('Y'))
                    ->helperText('Din el se calculează „ani de experiență” pe site.'),
            ]),
            Section::make('Contact și adresă')->columns(2)->schema([
                TextInput::make('company.phone')->label('Telefon')->tel()->required(),
                TextInput::make('company.email')->label('E-mail')->email()->required(),
                TextInput::make('company.whatsapp')->label('WhatsApp (număr)')->tel(),
                TextInput::make('company.street')->label('Stradă și număr'),
                TextInput::make('company.city')->label('Localitate'),
                TextInput::make('company.county')->label('Județ'),
                TextInput::make('company.postal_code')->label('Cod poștal'),
                TextInput::make('company.maps_query')->label('Căutare pentru hartă')->placeholder('Ferestre Partner, Strada Livezeni 4A, Târgu Mureș')
                    ->helperText('Textul după care Google Maps găsește showroomul pe pagina Contact.'),
                TextInput::make('company.geo_lat')->label('Latitudine')->numeric(),
                TextInput::make('company.geo_lng')->label('Longitudine')->numeric(),
            ]),
            Section::make('Program')->columns(2)->schema([
                TextInput::make('hours.ro')->label('Română')->required(),
                TextInput::make('hours.en')->label('English'),
                TextInput::make('hours.hu')->label('Magyar'),
                TextInput::make('hours.fr')->label('Français'),
            ]),
            Section::make('Rețele sociale și recenzii')->columns(2)->schema([
                TextInput::make('company.facebook')->label('Facebook')->url(),
                TextInput::make('company.instagram')->label('Instagram')->url(),
                TextInput::make('company.google_review_url')->label('Link „Lasă o recenzie” Google')->url(),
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
        $data = $this->form->getState();
        foreach (self::COMPANY as $k) {
            $v = $data['company'][$k] ?? null;
            Setting::put('company', $k, $k === 'founded' && $v ? (int) $v : ($v === '' ? null : $v));
        }
        $hours = array_filter($data['hours'] ?? []);
        Setting::put('company', 'hours', $hours);
        Setting::put('leads', 'notify_emails', implode(', ', $data['notify_emails'] ?? []));
        foreach (['ga4_id', 'gtm_id', 'meta_pixel_id'] as $k) {
            Setting::put('tracking', $k, filled($data['tracking'][$k] ?? null) ? strtoupper(trim($data['tracking'][$k])) : null);
        }
        Setting::put('tracking', 'ads_conversion', filled($data['tracking']['ads_conversion'] ?? null) ? trim($data['tracking']['ads_conversion']) : null);
        Setting::put('leads', 'retention_spam_days', (int) $data['retention_spam_days']);
        Setting::put('leads', 'retention_closed_months', (int) $data['retention_closed_months']);
        Setting::put('leads', 'alert_new_hours', (int) $data['alert_new_hours']);
        Setting::put('leads', 'alert_offer_days', (int) $data['alert_offer_days']);
        Cache::flush(); // nav, page fragments and the settings cache read these values
        Notification::make()->title('Setări salvate')->success()->send();
    }
}
