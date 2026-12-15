<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\MailSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema as DbSchema;

/** Setări › Cron și e-mail: the cron line to add in cPanel (and whether it runs), and the SMTP server for every e-mail. */
class ServerSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Cron și e-mail';

    protected static ?string $title = 'Cron și e-mail (SMTP)';

    protected static ?string $slug = 'cron-si-email';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $s = MailSettings::saved();
        $cur = MailSettings::current();
        $this->form->fill([
            'host' => $s['host'] ?? ($cur['mailer'] === 'smtp' ? $cur['host'] : null),
            'port' => (string) ($s['port'] ?? ($cur['mailer'] === 'smtp' ? $cur['port'] : '465')),
            'encryption' => $s['encryption'] ?: 'ssl',
            'username' => $s['username'] ?? ($cur['mailer'] === 'smtp' ? $cur['username'] : null),
            'password' => null,
            'from_address' => $s['from_address'] ?? (str_ends_with((string) $cur['from'], '@example.com') ? null : $cur['from']),
            'from_name' => $s['from_name'] ?? config('mail.from.name'),
            'test_to' => auth()->user()?->email,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Serverul de e-mail')
                ->description('Datele le găsești în cPanel › Email Accounts › Connect Devices (la contul office@...). Toate e-mailurile platformei '
                    .'pleacă prin acest server: cererile de ofertă, alertele, sugestiile de prospectare, candidaturile. Parola se păstrează criptată.')
                ->columns(2)
                ->schema([
                    TextInput::make('host')->label('Server SMTP (Outgoing Server)')->placeholder('mail.ferestrepartner.ro')->required()->maxLength(190),
                    Select::make('encryption')->label('Securitate')->options(MailSettings::ENCRYPTIONS)->native(false)->required()->live()
                        ->afterStateUpdated(fn ($state, $set) => $set('port', $state === 'ssl' ? '465' : ($state === 'tls' ? '587' : '25'))),
                    TextInput::make('port')->label('Port')->numeric()->minValue(1)->maxValue(65535)->required(),
                    TextInput::make('username')->label('Utilizator (adresa de e-mail)')->maxLength(190)->required(),
                    TextInput::make('password')->label('Parola contului de e-mail')->password()->revealable()->maxLength(190)
                        ->helperText(fn () => filled(Setting::get('mail', 'password')) ? 'Este salvată o parolă. Lasă gol ca să o păstrezi.' : 'Nicio parolă salvată în panou.'),
                    TextInput::make('from_address')->label('Expeditor (adresa)')->email()->required()->maxLength(190)
                        ->helperText('De obicei aceeași cu utilizatorul; multe servere refuză alt expeditor.'),
                    TextInput::make('from_name')->label('Expeditor (numele)')->maxLength(120),
                    TextInput::make('test_to')->label('Trimite e-mailul de test la')->email()->maxLength(190),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Server')->persistTabInQueryString()->tabs([
                Tab::make('Cron')->icon(Heroicon::OutlinedClock)->schema([
                    View::make('filament.pages.server-cron')->viewData($this->cronData()),
                ]),
                Tab::make('E-mail (SMTP)')->icon(Heroicon::OutlinedEnvelope)->schema([
                    View::make('filament.pages.server-mail')->viewData(['cur' => MailSettings::current()]),
                    Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                        ->footer([Actions::make([
                            Action::make('save')->label('Salvează')->submit('save'),
                            Action::make('test')->label('Salvează și trimite un e-mail de test')->color('gray')->icon(Heroicon::OutlinedPaperAirplane)
                                ->action(fn () => $this->sendTest()),
                            Action::make('reset')->label('Folosește din nou datele din .env')->color('gray')->link()
                                ->visible(fn () => filled(Setting::get('mail', 'host')))
                                ->requiresConfirmation()->modalDescription('Datele SMTP salvate în panou se șterg; e-mailurile vor folosi valorile MAIL_ din fișierul .env.')
                                ->action(fn () => $this->resetToEnv()),
                        ])]),
                ]),
            ]),
        ]);
    }

    protected function cronData(): array
    {
        $beat = Cache::get('fp.scheduler.heartbeat');
        $ok = $beat && Carbon::parse($beat)->gt(now()->subMinutes(15));

        return [
            'command' => MailSettings::cronCommand(),
            'beat' => $beat ? Carbon::parse($beat)->timezone('Europe/Bucharest')->format('d.m.Y H:i') : null,
            'ok' => $ok,
            'pending' => DbSchema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failed' => DbSchema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'tasks' => [
                ['La fiecare minut', 'Trimite e-mailurile din coadă (și le reîncearcă pe cele eșuate).'],
                ['La fiecare 10 minute', 'Remindere pentru sarcini și alerte pentru cererile necontactate.'],
                ['Zilnic, noaptea', 'Analiza SEO a paginilor, baza de cunoștințe a asistentului, ștergerea datelor vechi (GDPR).'],
                ['Dimineața', 'Prospectarea automată (la câte zile ai ales) și e-mailul cu sugestii.'],
            ],
        ];
    }

    public function save(): void
    {
        $d = $this->form->getState();
        foreach (['host', 'encryption', 'username', 'from_address', 'from_name'] as $k) {
            Setting::put('mail', $k, trim((string) ($d[$k] ?? '')) ?: null);
        }
        Setting::put('mail', 'port', (int) $d['port']);
        if (filled($d['password'] ?? null)) {
            Setting::put('mail', 'password', $d['password'], encrypt: true);
        }
        $this->data['password'] = null;
        MailSettings::apply();
        Notification::make()->title('Setările de e-mail au fost salvate')->body('Trimite un e-mail de test ca să verifici că merg.')->success()->send();
    }

    protected function sendTest(): void
    {
        $this->save();
        $to = $this->data['test_to'] ?? null;
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Notification::make()->title('Scrie adresa la care trimit e-mailul de test')->warning()->send();

            return;
        }
        try {
            Mail::mailer('smtp')->raw("Acesta este un e-mail de test trimis din panoul Ferestre Partner (Setări › Cron și e-mail).\n\n"
                .'Dacă îl primești, e-mailurile platformei pleacă prin serverul '.config('mail.mailers.smtp.host').'.', function ($m) use ($to) {
                    $m->to($to)->subject('Test e-mail — Ferestre Partner');
                });
            Notification::make()->title('E-mailul de test a plecat')->body('Verifică inbox-ul (și Spam) la '.$to.'.')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('E-mailul de test nu a putut fi trimis')->body(mb_substr($e->getMessage(), 0, 400))->danger()->persistent()->send();
        }
    }

    protected function resetToEnv(): void
    {
        Setting::whereIn('key', ['host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name'])->where('group', 'mail')->delete();
        \Illuminate\Support\Facades\Cache::forget('fp.settings');
        Notification::make()->title('Se folosesc din nou datele din .env')->success()->send();
        $this->redirect(static::getUrl());
    }
}
