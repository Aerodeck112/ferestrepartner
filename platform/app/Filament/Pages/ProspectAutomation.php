<?php

namespace App\Filament\Pages;

use App\Models\ProspectDigest;
use App\Models\Setting;
use App\Services\Prospecting\Outreach;
use App\Services\Prospecting\PlacesSearch;
use App\Services\Prospecting\ProposalWriter;
use App\Support\Prospecting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Settings and history of the automatic prospecting e-mail (brief §15). */
class ProspectAutomation extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Prospectare automată';

    protected static ?string $title = 'Prospectare automată';

    protected static ?string $slug = 'prospectare-automata';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (auth()->user()?->can('prospecting.manage') ?? false) && Outreach::installed();
    }

    public function mount(): void
    {
        $s = Outreach::settings();
        $this->form->fill(['enabled' => $s['enabled'], 'recipients' => $s['recipients'], 'days' => (string) $s['days'], 'count' => (string) $s['count'],
            'categories' => $s['categories'], 'next_county' => Outreach::nextCounty()]);
    }

    public function form(Schema $schema): Schema
    {
        $counties = Outreach::counties();

        return $schema->statePath('data')->components([
            Section::make('Cum funcționează')
                ->description('La fiecare câteva zile, platforma ia următorul județ la rând și caută în Google firme din categoriile alese. Pe site-ul fiecărei firme '
                    .'caută adresa de e-mail publicată (office@, contact@ sau una cu numele firmei; adresele unor persoane nu se păstrează). Apoi alege cele mai '
                    .'potrivite firme și scrie câte o propunere de colaborare'.(ProposalWriter::aiAvailable() ? ' cu asistentul AI' : ' (asistentul AI nu este configurat: se folosește un text standard)')
                    .'. Primești un e-mail cu sugestiile. Mesajul către o firmă pleacă doar după ce apeși „Sunt de acord — trimite” la acea firmă.')
                ->schema([
                    Toggle::make('enabled')->label('Pornită'),
                    TagsInput::make('recipients')->label('Unde vin sugestiile')->placeholder('adaugă o adresă și apasă Enter')->required()
                        ->nestedRecursiveRules(['email']),
                    Select::make('days')->label('Cât de des')->native(false)->required()
                        ->options(['1' => 'În fiecare zi', '2' => 'La 2 zile', '3' => 'La 3 zile', '5' => 'La 5 zile', '7' => 'O dată pe săptămână', '14' => 'La 2 săptămâni']),
                    Select::make('count')->label('Câte firme pe e-mail')->native(false)->required()
                        ->options(array_combine($n = ['3', '4', '5', '6', '8', '10'], $n)),
                    CheckboxList::make('categories')->label('Ce fel de firme')->options(Prospecting::categories())->columns(2)->required()
                        ->helperText('Fiecare categorie înseamnă o cerere către Google Places, taxată pe contul Google Cloud al firmei.'),
                    Select::make('next_county')->label('Următorul județ')->native(false)->searchable()->options(array_combine($counties, $counties))
                        ->helperText('Județele se iau pe rând, în ordine alfabetică. După ultimul, se reia de la Alba.'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        $s = Outreach::settings();

        return $schema->components([
            View::make('filament.pages.prospect-automation')->viewData([
                'digests' => ProspectDigest::latest('id')->limit(10)->get(),
                'last' => $s['last_run'],
                'days' => $s['days'],
                'places' => PlacesSearch::available(),
            ]),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label('Salvează')->submit('save'),
                    Action::make('runNow')->label('Rulează acum')->color('gray')->icon('heroicon-o-play')
                        ->requiresConfirmation()->modalHeading('Rulez acum prospectarea automată?')
                        ->modalDescription(fn () => 'Caută în județul '.Outreach::nextCounty().' și trimite sugestiile pe e-mail. Durează 1–2 minute. Cererile către Google se taxează.')
                        ->action(fn () => $this->runNow()),
                ])]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        Setting::put('prospecting', 'auto_enabled', (bool) $d['enabled']);
        Setting::put('prospecting', 'auto_recipients', implode(', ', array_map(fn ($e) => mb_strtolower(trim($e)), $d['recipients'] ?? [])));
        Setting::put('prospecting', 'auto_days', (int) $d['days']);
        Setting::put('prospecting', 'auto_count', (int) $d['count']);
        Setting::put('prospecting', 'auto_categories', array_values($d['categories'] ?? []));
        Setting::put('prospecting', 'auto_next_county', $d['next_county']);
        Notification::make()->title('Setări salvate')->success()->send();
    }

    protected function runNow(): void
    {
        @set_time_limit(300);
        $d = app(Outreach::class)->run();
        $n = count($d->proposal_ids ?? []);
        Notification::make()->title('Județul '.$d->county.': '.$n.' firme sugerate')
            ->body(($d->sent_at ? 'E-mailul a plecat la '.$d->recipients.'.' : 'E-mailul NU a putut fi trimis.').($d->error ? ' '.$d->error : ''))
            ->{$d->sent_at ? 'success' : 'warning'}()->persistent()->send();
        $this->mount();
    }
}
