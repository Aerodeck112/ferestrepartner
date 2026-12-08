<?php

namespace App\Filament\Resources\Prospects\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Pages\AiSettingsPage;
use App\Filament\Resources\Prospects\ProspectResource;
use App\Filament\Resources\ProspectSearches\ProspectSearchResource;
use App\Models\Prospect;
use App\Models\ProspectList;
use App\Services\Prospecting\CsvImport;
use App\Services\Prospecting\Dedupe;
use App\Services\Prospecting\PlacesSearch;
use App\Support\Configurator;
use App\Support\ProspectExport;
use App\Support\Prospecting;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ListProspects extends ManageRecords
{
    protected static string $resource = ProspectResource::class;

    public function getSubheading(): ?string
    {
        return 'Firme care ar putea deveni parteneri: constructori, dezvoltatori, arhitecți, distribuitori. Nu se trimite nimic automat; propunerile trec prin aprobarea administratorului.';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->searchAction(),
            Action::make('setup')->label('Căutare Google: adaugă cheia')->icon('heroicon-o-key')->color('gray')
                ->visible(fn () => ! PlacesSearch::available() && auth()->user()->can('ai.manage'))
                ->url(fn () => AiSettingsPage::getUrl()),
            CreateAction::make()->label('Adaugă manual')->icon('heroicon-o-plus')
                ->fillForm(fn () => ['country' => 'RO', 'source' => 'manual', 'assigned_to' => auth()->id()])
                ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id(), 'status' => 'new'])
                ->before(function (array $data, CreateAction $action) {
                    $known = (new Dedupe)->find($data);
                    if ($known['company'] || $known['prospect']) {
                        Notification::make()->danger()->persistent()
                            ->title($known['company'] ? 'Firma există deja în CRM: '.$known['company']->name : 'Firma există deja printre prospecți: '.$known['prospect']->name)
                            ->body('Același CUI, același site sau aceeași denumire în aceeași localitate.')->send();
                        $action->halt();
                    }
                })
                ->after(fn (Prospect $record) => $record->log('added', 'Adăugată manual ('.(Prospecting::SOURCES[$record->source] ?? $record->source).').')),
            ActionGroup::make([
                $this->importAction(),
                Action::make('export')->label('Exportă lista afișată (Excel)')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => ProspectExport::download($this->getFilteredTableQuery())),
                Action::make('history')->label('Istoric căutări')->icon('heroicon-o-clock')->url(fn () => ProspectSearchResource::getUrl()),
            ])->label('Mai mult')->icon('heroicon-o-ellipsis-vertical')->color('gray')->button(),
        ];
    }

    protected function searchAction(): Action
    {
        return Action::make('search')->label('Caută firme')->icon('heroicon-o-magnifying-glass')
            ->visible(fn () => PlacesSearch::available())
            ->modalHeading('Caută firme în Google Places')
            ->modalDescription('Rezultatele noi intră în listă „De analizat”. Firmele deja știute, cele din CRM și cele respinse sunt sărite. Datele Google se păstrează cel mult '
                .Prospecting::googleRetentionDays().' de zile dacă nu le confirmați.')
            ->modalSubmitActionLabel('Caută')
            ->fillForm(fn () => ['country' => 'RO', 'radius' => 25, 'max' => 20])
            ->schema([
                Select::make('category')->label('Ce fel de firme')->options(Prospecting::categories())->required()->native(false),
                TextInput::make('keyword')->label('Domeniu de activitate (opțional)')->maxLength(80)->placeholder('ex.: case pasive, hale, hoteluri'),
                Select::make('country')->label('Țara')->options(fn () => collect(Configurator::countries('ro'))->except('OTHER')->all())->required()->native(false)->live(),
                Select::make('county')->label('Județ')->options(fn () => array_combine($n = array_keys(Prospecting::counties()), $n))->searchable()->native(false)
                    ->visible(fn (Get $get) => $get('country') === 'RO'),
                TextInput::make('region')->label('Regiune (opțional)')->maxLength(64)->visible(fn (Get $get) => $get('country') !== 'RO'),
                TextInput::make('city')->label('Localitate (opțional)')->maxLength(96),
                TextInput::make('radius')->label('Raza în jurul localității / reședinței de județ (km)')->numeric()->minValue(0)->maxValue(50)
                    ->helperText('Google o folosește ca preferință, nu ca limită strictă. Maximum 50 km.'),
                Select::make('max')->label('Câte rezultate, cel mult')->options([20 => '20 (o cerere)', 40 => '40 (două cereri)', 60 => '60 (trei cereri)'])->native(false)->required(),
                Text::make('Fiecare cerere către Google Places se taxează conform contului Google Cloud al firmei. Dimensiunea și tipurile de proiecte nu se pot căuta în Google: le completați pe fiecare firmă și le folosiți apoi ca filtre.'),
            ])
            ->action(function (array $data) {
                $p = ['category' => $data['category'], 'keyword' => $data['keyword'] ?? null, 'country' => $data['country'],
                    'county' => $data['country'] === 'RO' ? ($data['county'] ?? null) : ($data['region'] ?? null),
                    'city' => $data['city'] ?? null, 'radius' => (int) ($data['radius'] ?? 0), 'max' => (int) $data['max']];
                $s = app(PlacesSearch::class)->run($p);
                $parts = array_filter([$s->added.' noi', $s->known ? $s->known.' deja în listă' : null, $s->in_crm ? $s->in_crm.' deja în CRM' : null,
                    $s->excluded ? $s->excluded.' respinse anterior sau închise' : null]);
                Notification::make()->title($s->ok ? 'Căutare făcută: '.$s->found.' rezultate' : 'Căutarea nu a reușit')
                    ->body($s->ok ? implode(', ', $parts).'.' : $s->error.($s->added ? ' Au fost totuși adăugate '.$s->added.' firme.' : ''))
                    ->{$s->ok ? 'success' : 'danger'}()->send();
            });
    }

    protected function importAction(): Action
    {
        return Action::make('import')->label('Importă din fișier (CSV)')->icon('heroicon-o-arrow-up-tray')
            ->modalHeading('Importă firme dintr-un fișier CSV')
            ->modalDescription('Prima linie: numele coloanelor. Obligatoriu: denumire. Opțional: categorie, tara, judet, localitate, adresa, site, telefon, email, cui, domeniu, dimensiune, motiv, link sursa. Separator virgulă sau punct și virgulă, codare UTF-8. Cel mult '.CsvImport::MAX_ROWS.' de rânduri.')
            ->modalSubmitActionLabel('Importă')
            ->authorize(fn () => auth()->user()->can('create', Prospect::class))
            ->fillForm(fn () => ['source' => 'directory', 'country' => 'RO', 'assigned_to' => auth()->id()])
            ->schema([
                FileUpload::make('file')->label('Fișier CSV')->required()->disk('local')->directory('imports/prospects')->visibility('private')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])->maxSize(4096),
                Select::make('source')->label('De unde provin datele')->options(collect(Prospecting::SOURCES)->only(['directory', 'registry', 'website', 'csv'])->all())->required()->native(false),
                TextInput::make('source_note')->label('Numele sursei')->required()->maxLength(190)->placeholder('ex.: Lista expozanților Construct Expo 2026'),
                Select::make('category')->label('Categorie, pentru rândurile fără categorie')->options(Prospecting::categories())->required()->native(false),
                Select::make('country')->label('Țara, pentru rândurile fără țară')->options(fn () => collect(Configurator::countries('ro'))->except('OTHER')->all())->required()->native(false),
                Select::make('list_id')->label('Adaugă și în lista (opțional)')->options(fn () => ProspectList::orderBy('name')->pluck('name', 'id'))->native(false),
                Crm::teamSelect(),
                Text::make('Folosiți doar surse pe care aveți dreptul să le folosiți. Adresele de e-mail ale unor persoane nu se păstrează: rămân doar adresele generale ale firmelor.'),
            ])
            ->action(function (array $data) {
                $path = Storage::disk('local')->path($data['file']);
                try {
                    $r = (new CsvImport)->import($path, $data);
                } finally {
                    Storage::disk('local')->delete($data['file']);
                }
                if ($r['errors'] && ! $r['added']) {
                    throw ValidationException::withMessages(['mountedActions.0.data.file' => $r['errors'][0]]);
                }
                Notification::make()->success()->title($r['added'].' firme importate')
                    ->body(implode(' ', array_filter([
                        $r['duplicates'] ? $r['duplicates'].' erau deja printre prospecți.' : null,
                        $r['in_crm'] ? $r['in_crm'].' sunt deja în CRM.' : null,
                        $r['invalid'] ? $r['invalid'].' rânduri fără denumire.' : null,
                        $r['emails_dropped'] ? $r['emails_dropped'].' adrese de e-mail personale sau invalide nu au fost păstrate.' : null,
                        ...$r['errors'],
                    ])) ?: null)->send();
            });
    }
}
