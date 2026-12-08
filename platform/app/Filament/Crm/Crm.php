<?php

namespace App\Filament\Crm;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Models\Communication;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmProject;
use App\Models\Lead;
use App\Models\LeadTask;
use App\Models\Opportunity;
use App\Models\Prospect;
use App\Support\Configurator;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/** Fields and actions shared by the CRM screens (contacts, companies, opportunities, projects, requests). */
class Crm
{
    public const TZ = 'Europe/Bucharest';

    /** Foreign key used by communications / tasks for each kind of record. */
    public static function key(Model $record): string
    {
        return match (true) {
            $record instanceof Lead => 'lead_id',
            $record instanceof Contact => 'contact_id',
            $record instanceof Company => 'company_id',
            $record instanceof Opportunity => 'opportunity_id',
            $record instanceof CrmProject => 'crm_project_id',
            $record instanceof Prospect => 'prospect_id',
        };
    }

    public static function title(Model $record): string
    {
        return match (true) {
            $record instanceof Lead, $record instanceof Contact, $record instanceof Company, $record instanceof CrmProject,
            $record instanceof Prospect => $record->name,
            $record instanceof Opportunity => $record->title,
            default => '',
        };
    }

    /** Hide a link field inside a relation manager whose owner already is that record. */
    public static function ownedBy(string $key): \Closure
    {
        return fn ($livewire) => $livewire instanceof RelationManager && self::key($livewire->getOwnerRecord()) === $key;
    }

    public static function contactSelect(): Select
    {
        return Select::make('contact_id')->label('Persoană de contact')->native(false)
            ->relationship('contact', 'name')->searchable(['name', 'email', 'phone'])
            ->getOptionLabelFromRecordUsing(fn (Contact $record) => $record->name.($record->email ? ' · '.$record->email : ($record->phone ? ' · '.$record->phone : '')))
            ->createOptionForm(self::contactQuickFields())->createOptionModalHeading('Contact nou')->hidden(self::ownedBy('contact_id'));
    }

    public static function companySelect(): Select
    {
        return Select::make('company_id')->label('Companie')->native(false)
            ->relationship('company', 'name')->searchable(['name', 'cui'])
            ->createOptionForm([
                TextInput::make('name')->label('Denumire')->required()->maxLength(190),
                Select::make('kind')->label('Tip')->options(Company::KINDS)->default('company')->required()->native(false),
                TextInput::make('cui')->label('CUI')->maxLength(20),
            ])->createOptionModalHeading('Companie nouă')->hidden(self::ownedBy('company_id'));
    }

    public static function contactQuickFields(): array
    {
        return [
            TextInput::make('name')->label('Nume')->required()->maxLength(190),
            TextInput::make('phone')->label('Telefon')->tel()->maxLength(40),
            TextInput::make('email')->label('E-mail')->email()->maxLength(190),
            TextInput::make('position')->label('Funcție')->maxLength(120),
        ];
    }

    public static function teamSelect(string $name = 'assigned_to', string $label = 'Responsabil'): Select
    {
        return Select::make($name)->label($label)->options(fn () => LeadActions::team())->native(false)->searchable();
    }

    public static function communicationFields(): array
    {
        return [
            ToggleButtons::make('channel')->label('Canal')->options(Communication::CHANNELS)->icons(Communication::ICONS)
                ->inline()->required()->default('call'),
            ToggleButtons::make('direction')->label('Cine a inițiat')->options(Communication::DIRECTIONS)->inline()->required()->default('out')
                ->colors(['out' => 'gray', 'in' => 'info']),
            DateTimePicker::make('occurred_at')->label('Când')->required()->seconds(false)->timezone(self::TZ)->native(false)
                ->displayFormat('d.m.Y, H:i')->locale('ro')->firstDayOfWeek(1)->default(now()),
            TextInput::make('subject')->label('Subiect')->maxLength(190)->placeholder('ex.: Discuție ofertă, confirmare măsurători'),
            Textarea::make('summary')->label('Ce s-a discutat / ce urmează')->required()->rows(4),
        ];
    }

    /** "Înregistrează comunicare" on any CRM record. */
    public static function logAction(): Action
    {
        return Action::make('communication')->label('Comunicare')->icon('heroicon-o-chat-bubble-left-right')->color('gray')
            ->modalHeading('Înregistrează o comunicare')->modalSubmitActionLabel('Salvează')
            ->authorize(fn ($record) => auth()->user()->can('update', $record))
            ->fillForm(fn () => ['channel' => 'call', 'direction' => 'out', 'occurred_at' => now()])
            ->schema(self::communicationFields())
            ->action(function (Model $record, array $data) {
                self::log($record, $data);
                Notification::make()->title('Comunicare salvată')->success()->send();
            });
    }

    public static function log(Model $record, array $data): Communication
    {
        $c = Communication::create($data + [self::key($record) => $record->id, 'user_id' => auth()->id()]);
        if ($record instanceof Lead) {
            $record->activities()->create(['user_id' => auth()->id(), 'type' => $c->channel === 'email' ? 'email' : 'call',
                'body' => Communication::CHANNELS[$c->channel].($c->subject ? ' — '.$c->subject : '').': '.$c->summary]);
            if ($record->status === 'new' && $c->direction === 'out') {
                $record->setStatus('contacted', auth()->user());
            }
            $record->load('activities');
        }

        return $c;
    }

    /** "Sarcină / programare" for contacts, companies, opportunities and projects (requests have their own). */
    public static function taskAction(): Action
    {
        return Action::make('task')->label('Sarcină / programare')->icon('heroicon-o-calendar-days')->color('gray')
            ->modalSubmitActionLabel('Salvează sarcina')
            ->authorize(fn ($record) => auth()->user()->can('update', $record))
            ->fillForm(fn (Model $record) => ['type' => 'call', 'assigned_to' => $record->assigned_to ?? auth()->id(),
                'due_at' => now(self::TZ)->addDay()->setTime(10, 0), 'title' => 'Sună: '.self::title($record), 'location' => $record->city ?? null])
            ->schema(LeadActions::taskFields())
            ->action(function (Model $record, array $data) {
                $task = LeadTask::create($data + [self::key($record) => $record->id, 'created_by' => auth()->id()]);
                self::notifyTask($task);
                Notification::make()->title('Sarcină salvată')->success()->send();
            });
    }

    public static function notifyTask(LeadTask $task): void
    {
        if ($task->assigned_to && $task->assigned_to !== auth()->id() && $task->assignee) {
            Notification::make()->title('Sarcină nouă: '.$task->title)
                ->body('Termen '.$task->due_at->timezone(self::TZ)->format('d.m.Y H:i'))
                ->icon('heroicon-o-calendar-days')->sendToDatabase($task->assignee);
        }
    }

    /** Call / WhatsApp / e-mail buttons for any record with phone and email. */
    public static function reachActions(): array
    {
        return [
            Action::make('call')->label('Sună')->icon('heroicon-o-phone')->color('success')
                ->url(fn ($record) => 'tel:'.preg_replace('/[^0-9+]/', '', (string) $record->phone))->visible(fn ($record) => filled($record->phone)),
            Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-oval-left')->color('gray')
                ->url(fn ($record) => 'https://wa.me/'.LeadActions::waNumber($record->phone), shouldOpenInNewTab: true)->visible(fn ($record) => filled($record->phone)),
            Action::make('email')->label('E-mail')->icon('heroicon-o-envelope')->color('gray')
                ->url(fn ($record) => 'mailto:'.$record->email)->visible(fn ($record) => filled($record->email)),
        ];
    }

    public static function money($v): ?string
    {
        return $v === null ? null : number_format((float) $v, 0, ',', '.').' lei';
    }

    public static function location($r): ?string
    {
        $country = $r->country && $r->country !== 'RO' ? Configurator::countryName($r->country, 'ro') : null;

        return collect([$r->city, $r->county ? 'jud. '.$r->county : null, $country])->filter()->implode(', ') ?: null;
    }
}
