<?php

namespace App\Filament\Resources\Prospects\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\ProspectProposals\ProspectProposalResource;
use App\Filament\Resources\Prospects\ProspectResource;
use App\Models\Prospect;
use App\Models\ProspectList;
use App\Models\ProspectProposal;
use App\Services\Ai\AiFailed;
use App\Services\Ai\AiUnavailable;
use App\Services\Prospecting\Anaf;
use App\Services\Prospecting\CrmImport;
use App\Services\Prospecting\ProposalWriter;
use App\Services\Prospecting\WebsiteCheck;
use App\Support\Prospecting;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;

/** @property Prospect $record */
class ViewProspect extends ViewRecord
{
    protected static string $resource = ProspectResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return $this->record->categoryLabel().($this->record->place() ? ' · '.$this->record->place() : '');
    }

    protected function getHeaderActions(): array
    {
        $can = fn () => auth()->user()->can('update', $this->record);

        return [
            $this->importAction(),
            Action::make('crm')->label('Vezi în CRM')->icon('heroicon-o-building-office-2')->color('gray')
                ->visible(fn () => (bool) $this->record->company)
                ->url(fn () => CompanyResource::getUrl('view', ['record' => $this->record->company])),
            $this->proposalAction(),
            Crm::taskAction()->label('Follow-up')->visible($can),
            ActionGroup::make([
                $this->confirmAction(),
                Action::make('anaf')->label('Verifică la ANAF')->icon('heroicon-o-building-library')
                    ->visible(fn () => $this->record->country === 'RO')->authorize($can)
                    ->schema(fn () => $this->record->cui ? [] : [TextInput::make('cui')->label('CUI')->required()->maxLength(16)->regex('/^(RO)?\s*\d{2,10}$/i')])
                    ->modalHeading('Verificare în registrul public ANAF')
                    ->modalDescription('Caută firma după CUI în registrul public al operatorilor economici (denumire oficială, sediu, cod CAEN, stare).')
                    ->modalSubmitActionLabel('Verifică')
                    ->action(function (array $data) {
                        if (filled($data['cui'] ?? null)) {
                            $this->record->update(['cui' => $data['cui']]);
                        }
                        $r = app(Anaf::class)->check($this->record);
                        $n = Notification::make();
                        ! $r['ok'] ? $n->danger()->title($r['error'])
                            : (! $r['found'] ? $n->warning()->title('CUI-ul nu apare în registrul ANAF')
                                : $n->{$r['data']['inactive'] ? 'warning' : 'success'}()->title($r['data']['name'])
                                    ->body(($r['data']['inactive'] ? 'Inactivă. ' : 'Activă. ').$r['data']['address']));
                        $n->send();
                        $this->refreshFormData([]);
                    }),
                Action::make('website')->label('Verifică site-ul')->icon('heroicon-o-globe-alt')
                    ->visible(fn () => filled($this->record->website))->authorize($can)
                    ->action(function () {
                        $r = app(WebsiteCheck::class)->check($this->record);
                        Notification::make()->title($r['ok'] ? 'Site-ul răspunde' : ($r['error'] ?? 'Site-ul a răspuns cu o eroare'))
                            ->body($r['title'] ?? null)->{$r['ok'] ? 'success' : 'warning'}()->send();
                    }),
                Action::make('qualify')->label('Marchează potrivită')->icon('heroicon-o-hand-thumb-up')
                    ->visible(fn () => $this->record->status === 'new')->authorize($can)
                    ->action(fn () => ProspectResource::setStatus($this->record, 'qualified')),
                Action::make('reject')->label('Respinge')->icon('heroicon-o-hand-thumb-down')->color('danger')
                    ->visible(fn () => in_array($this->record->status, ['new', 'qualified'], true))->authorize($can)
                    ->schema([TextInput::make('reason')->label('Motiv')->required()->maxLength(190)])
                    ->action(fn (array $data) => ProspectResource::setStatus($this->record, 'rejected', $data['reason'])),
                Action::make('reopen')->label('Redeschide')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn () => $this->record->status === 'rejected')->authorize($can)
                    ->action(fn () => ProspectResource::setStatus($this->record, 'new')),
                Action::make('list')->label('Adaugă într-o listă')->icon('heroicon-o-queue-list')->authorize($can)
                    ->schema([
                        Select::make('list_id')->label('Listă existentă')->options(fn () => ProspectList::orderBy('name')->pluck('name', 'id'))->native(false),
                        TextInput::make('new_list')->label('sau listă nouă')->maxLength(120)->requiredWithout('list_id'),
                    ])
                    ->action(function (array $data) {
                        $list = filled($data['new_list'] ?? null) ? ProspectList::create(['name' => $data['new_list'], 'created_by' => auth()->id()]) : ProspectList::findOrFail($data['list_id']);
                        ProspectResource::addToList(collect([$this->record]), $list);
                        Notification::make()->title('Adăugată în „'.$list->name.'”')->success()->send();
                    }),
                EditAction::make()->label('Editează')->after(fn () => $this->record->log('edited', 'Date modificate.')),
                DeleteAction::make()->label('Șterge'),
            ])->label('Verificări și stare')->icon('heroicon-o-ellipsis-vertical')->color('gray')->button(),
        ];
    }

    protected function confirmAction(): Action
    {
        return Action::make('confirm')->label('Confirmă datele')->icon('heroicon-o-check-badge')
            ->authorize(fn () => auth()->user()->can('update', $this->record))
            ->modalHeading('Confirmă datele firmei')
            ->modalDescription('Verifică denumirea, localitatea și datele de contact pe site-ul oficial al firmei sau la ANAF și corectează-le aici. După confirmare, datele sunt ale echipei: nu se mai șterg automat și pot fi exportate.')
            ->modalSubmitActionLabel('Confirmă')
            ->fillForm(fn () => $this->record->only(['name', 'city', 'county', 'address', 'website', 'phone', 'email']) + ['source' => 'site-ul oficial al firmei'])
            ->schema([
                TextInput::make('name')->label('Denumire')->required()->maxLength(190),
                TextInput::make('city')->label('Localitate')->maxLength(96),
                TextInput::make('county')->label('Județ / regiune')->maxLength(64),
                TextInput::make('address')->label('Adresă')->maxLength(255),
                TextInput::make('website')->label('Site')->maxLength(255),
                TextInput::make('phone')->label('Telefon al firmei')->maxLength(40),
                TextInput::make('email')->label('E-mail al firmei')->email()->maxLength(160)
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if (filled($value) && ! Prospecting::isRoleEmail($value)) {
                            $fail('Păstrăm doar adrese generale ale firmei (office@, contact@, vanzari@ …).');
                        }
                    }),
                Select::make('source')->label('Unde ai verificat')->required()->native(false)
                    ->options(['site-ul oficial al firmei' => 'Site-ul oficial al firmei', 'registrul ANAF' => 'Registrul ANAF',
                        'Registrul Comerțului (ONRC)' => 'Registrul Comerțului (ONRC)', 'discuție directă cu firma' => 'Discuție directă cu firma']),
            ])
            ->action(function (array $data) {
                $source = $data['source'];
                unset($data['source']);
                $this->record->confirm($source, $data);
                Notification::make()->title('Date confirmate')->success()->send();
                $this->refreshFormData([]);
            });
    }

    protected function importAction(): Action
    {
        return Action::make('import')->label('Importă în CRM')->icon('heroicon-o-arrow-right-circle')
            ->visible(fn () => ! $this->record->company_id && $this->record->status !== 'rejected')
            ->authorize(fn () => auth()->user()->can('crm.manage'))
            ->modalHeading('Importă în CRM')
            ->modalDescription('Se creează firma în Companii (sau se leagă de cea existentă, dacă are același CUI, site sau denumire în aceeași localitate).')
            ->modalSubmitActionLabel('Importă')
            ->fillForm(fn () => ['opportunity' => true, 'opportunity_title' => 'Colaborare — '.$this->record->name,
                'follow_up_at' => now(Crm::TZ)->addWeekday()->setTime(10, 0), 'assigned_to' => $this->record->assigned_to ?? auth()->id()])
            ->schema([
                Text::make('Datele vin din Google și nu au fost confirmate. Verifică-le pe site-ul oficial al firmei înainte de import; dacă trebuie corectate, folosește întâi „Confirmă datele” din meniul „Verificări și stare”.')
                    ->visible(fn () => $this->record->google_content)->color('warning'),
                Checkbox::make('confirmed')->label('Am verificat datele pe site-ul oficial al firmei; le confirm odată cu importul.')
                    ->visible(fn () => $this->record->google_content)->accepted(fn () => $this->record->google_content),
                Toggle::make('opportunity')->label('Creează și o oportunitate B2B (etapa „Identificată”)')->live(),
                TextInput::make('opportunity_title')->label('Titlul oportunității')->maxLength(190)->visible(fn (Get $get) => $get('opportunity'))->required(fn (Get $get) => $get('opportunity')),
                TextInput::make('value')->label('Valoare estimată (lei, opțional)')->numeric()->minValue(0)->visible(fn (Get $get) => $get('opportunity')),
                DateTimePicker::make('follow_up_at')->label('Follow-up (gol = fără)')->seconds(false)->timezone(Crm::TZ)->native(false)->minutesStep(15),
                Crm::teamSelect(),
            ])
            ->action(function (array $data) {
                if ($this->record->google_content) {
                    $this->record->confirm('site-ul oficial al firmei (la importul în CRM)');
                }
                $r = app(CrmImport::class)->import($this->record->refresh(), $data);
                if ($r['task']) {
                    Crm::notifyTask($r['task']);
                }
                Notification::make()->success()->title($r['created'] ? 'Firmă creată în CRM' : 'Legată de firma existentă din CRM')->body($r['company']->name)
                    ->actions([Action::make('open')->label('Deschide')->url(CompanyResource::getUrl('view', ['record' => $r['company']]))])->send();
                $this->refreshFormData([]);
            });
    }

    protected function proposalAction(): Action
    {
        $ai = ProposalWriter::aiAvailable();

        return Action::make('proposal')->label('Propunere')->icon('heroicon-o-document-text')->color('gray')
            ->visible(fn () => $this->record->status !== 'rejected')
            ->authorize(fn () => auth()->user()->can('create', ProspectProposal::class))
            ->modalHeading('Pregătește o propunere de colaborare')
            ->modalDescription(($ai ? 'Asistentul AI scrie o ciornă doar din datele firmei noastre și din conținutul aprobat al site-ului. ' : 'Asistentul AI nu este configurat: pornești de la un șablon simplu. ')
                .'Ciorna se editează, apoi trebuie aprobată de administrator. Platforma nu o trimite: o trimiți tu, din e-mailul tău.')
            ->modalSubmitActionLabel('Creează ciorna')
            ->fillForm(fn () => ['locale' => $this->record->country === 'RO' ? 'ro' : ($this->record->country === 'HU' ? 'hu' : 'en'), 'ai' => $ai])
            ->schema([
                Select::make('locale')->label('Limba')->required()->native(false)
                    ->options(fn (Get $get) => $get('ai') ? ProposalWriter::LOCALES : ['ro' => 'Română', 'en' => 'English']),
                Toggle::make('ai')->label('Scrie ciorna cu asistentul AI')->visible($ai)->live(),
                Textarea::make('focus')->label('Pe ce să insiste (opțional)')->rows(2)->maxLength(500)->visible(fn (Get $get) => $get('ai'))
                    ->placeholder('ex.: un ansamblu rezidențial anunțat în zonă; sisteme glisante pentru vile'),
            ])
            ->action(function (array $data) {
                try {
                    $p = app(ProposalWriter::class)->draft($this->record, $data['locale'], (string) ($data['focus'] ?? ''), (bool) ($data['ai'] ?? false));
                } catch (AiUnavailable|AiFailed $e) {
                    Notification::make()->danger()->title('Asistentul AI nu a putut scrie ciorna')
                        ->body($e instanceof AiUnavailable ? 'Asistentul nu este configurat sau bugetul lunar s-a epuizat.' : 'Furnizorul AI a răspuns cu o eroare. Încearcă din nou sau pornește de la șablon.')->send();

                    return;
                }
                $this->redirect(ProspectProposalResource::getUrl('view', ['record' => $p]));
            });
    }
}
