<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Filament\Resources\CrmProjects\CrmProjectResource;
use App\Models\CrmProject;
use App\Models\Lead;
use App\Models\LeadTask;
use App\Models\User;
use App\Support\CrmLink;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/** Quick CRM actions shared by the list and the detail page. */
class LeadActions
{
    public static function status(): Action
    {
        return Action::make('status')->label('Schimbă starea')->icon('heroicon-o-arrow-path')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Schimbă etapa')
            ->fillForm(fn (Lead $record) => ['status' => $record->status])
            ->schema([
                Select::make('status')->label('Etapă nouă')->options(Lead::STATUSES)->required()->native(false)->live(),
                Select::make('lost_reason')->label('Motivul pierderii')->options(Lead::LOST_REASONS)->native(false)->required()
                    ->visible(fn (Get $get) => $get('status') === 'lost'),
                Textarea::make('note')->label('Notă (opțional)')->rows(3),
            ])
            ->action(function (Lead $record, array $data) {
                $record->setStatus($data['status'], auth()->user(), $data['note'] ?? null, $data['lost_reason'] ?? null);
                $record->load('activities');
                Notification::make()->title('Stare actualizată')->success()->send();
            });
    }

    /** Execution project for a signed contract (brief §13 "Proiecte"). */
    public static function project(): Action
    {
        return Action::make('project')->label('Creează proiect')->icon('heroicon-o-wrench-screwdriver')->color('success')
            ->authorize('update')->modalSubmitActionLabel('Creează proiectul')
            ->visible(fn (Lead $record) => in_array($record->status, ['negotiation', ...Lead::WON], true) && ! $record->crmProjects()->exists())
            ->modalDescription('Proiectul urmărește execuția: măsurători, producție, livrare, montaj.')
            ->fillForm(fn (Lead $record) => ['name' => trim(($record->company ?: $record->name).($record->city ? ' – '.$record->city : '')),
                'value' => $record->estimated_value, 'installation_on' => null, 'mark_contract' => $record->status === 'negotiation'])
            ->schema([
                TextInput::make('name')->label('Denumire')->required()->maxLength(190),
                TextInput::make('value')->label('Valoare contract (lei)')->numeric()->minValue(0),
                DatePicker::make('installation_on')->label('Montaj estimat')->native(false)->displayFormat('d.m.Y')->locale('ro')->firstDayOfWeek(1),
                Toggle::make('mark_contract')->label('Mută solicitarea la „Contract semnat”')
                    ->visible(fn (Lead $record) => ! in_array($record->status, Lead::WON, true)),
            ])
            ->action(function (Lead $record, array $data, $livewire) {
                if (($data['mark_contract'] ?? false) && ! in_array($record->status, Lead::WON, true)) {
                    $record->setStatus('contract', auth()->user());
                }
                $p = CrmProject::fromLead($record, array_filter(['name' => $data['name'], 'value' => $data['value'] ?? null,
                    'installation_on' => $data['installation_on'] ?? null], fn ($v) => $v !== null && $v !== ''));
                $record->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => 'Proiect creat: '.$p->reference.' · '.$p->name]);
                Notification::make()->title('Proiect creat: '.$p->reference)->success()
                    ->actions([Action::make('open')->label('Deschide')->url(CrmProjectResource::getUrl('view', ['record' => $p]))])->send();
                $record->load('activities');
            });
    }

    public static function note(): Action
    {
        return Action::make('note')->label('Notă internă')->icon('heroicon-o-pencil-square')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Salvează nota')
            ->modalDescription('Vizibilă doar echipei. Apelurile, e-mailurile și întâlnirile cu clientul se notează la „Comunicare”.')
            ->schema([
                Textarea::make('body')->label('Text')->required()->rows(4),
            ])
            ->action(function (Lead $record, array $data) {
                $record->activities()->create(['user_id' => auth()->id(), 'type' => 'note', 'body' => $data['body']]);
                $record->load('activities');
                Notification::make()->title('Notă salvată')->success()->send();
            });
    }

    /** Priority, tags, owner and value in one dialog (the fields the team changes most). */
    /** Spam: out of the pipeline and the reports, no reminders; the contact made from it is removed if nothing else uses it. */
    public static function spam(): Action
    {
        return Action::make('spam')->label('E spam')->icon('heroicon-o-no-symbol')->color('gray')
            ->authorize('update')->visible(fn (Lead $record) => $record->status !== 'spam' && ! $record->trashed())
            ->requiresConfirmation()->modalHeading('Marchezi solicitarea ca spam?')
            ->modalDescription('Dispare din lista de lucru, din Kanban și din rapoarte și ajunge în fila „Spam”, de unde o poți șterge. '
                .'Contactul creat din ea se șterge dacă nu are alte solicitări.')
            ->modalSubmitActionLabel('Da, e spam')
            ->action(function (Lead $record) {
                $record->setStatus('spam', auth()->user());
                Notification::make()->title('Mutată la Spam')->success()->send();
            });
    }

    /** A real request caught by mistake goes back to "Nouă". */
    public static function notSpam(): Action
    {
        return Action::make('notSpam')->label('Nu e spam')->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->authorize('update')->visible(fn (Lead $record) => $record->status === 'spam' && ! $record->trashed())
            ->action(function (Lead $record) {
                $record->setStatus('new', auth()->user(), 'Scoasă din spam.');
                CrmLink::lead($record);   // its contact again
                Notification::make()->title('Solicitarea e din nou în lucru')->success()->send();
            });
    }

    public static function triage(): Action
    {
        return Action::make('triage')->label('Prioritate și etichete')->icon('heroicon-o-flag')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Salvează')
            ->fillForm(fn (Lead $record) => $record->only(['priority', 'tags', 'assigned_to', 'estimated_value']))
            ->schema([
                Select::make('priority')->label('Prioritate')->options(Lead::PRIORITIES)->required()->native(false),
                Select::make('assigned_to')->label('Responsabil')->options(fn () => self::team())->native(false)->searchable(),
                TagsInput::make('tags')->label('Etichete')->suggestions(fn () => Lead::allTags())->placeholder('ex.: B2B, revenire, showroom'),
                TextInput::make('estimated_value')->label('Valoare estimată (lei)')->numeric()->minValue(0),
            ])
            ->action(function (Lead $record, array $data) {
                $before = $record->only(['priority', 'assigned_to']);
                $record->update($data);
                $changes = [];
                if ($before['priority'] !== $record->priority) {
                    $changes[] = 'prioritate: '.Lead::PRIORITIES[$record->priority];
                }
                if ($before['assigned_to'] != $record->assigned_to) {
                    $changes[] = 'responsabil: '.($record->assignee?->name ?? 'nealocat');
                    self::notifyAssignee($record);
                }
                if ($changes) {
                    $record->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => ucfirst(implode('; ', $changes)).'.']);
                }
                $record->load('activities');
                Notification::make()->title('Salvat')->success()->send();
            });
    }

    /** Task or appointment for someone on the team, with a reminder at the due time. */
    public static function task(): Action
    {
        return Action::make('task')->label('Sarcină / programare')->icon('heroicon-o-calendar-days')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Salvează sarcina')
            ->fillForm(fn (Lead $record) => ['type' => 'call', 'assigned_to' => $record->assigned_to ?? auth()->id(),
                'due_at' => now('Europe/Bucharest')->addDay()->setTime(10, 0), 'title' => 'Sună: '.$record->name, 'location' => $record->city])
            ->schema(self::taskFields())
            ->action(function (Lead $record, array $data) {
                $task = $record->tasks()->create($data + ['created_by' => auth()->id()]);
                $record->activities()->create(['user_id' => auth()->id(), 'type' => 'system',
                    'body' => 'Sarcină: '.$task->title.' — '.$task->due_at->timezone('Europe/Bucharest')->format('d.m.Y H:i').($task->assignee ? ' ('.$task->assignee->name.')' : '')]);
                if ($task->assigned_to && $task->assigned_to !== auth()->id()) {
                    Notification::make()->title('Sarcină nouă: '.$task->title)
                        ->body('Termen '.$task->due_at->timezone('Europe/Bucharest')->format('d.m.Y H:i').' · '.$record->name)
                        ->icon('heroicon-o-calendar-days')->sendToDatabase($task->assignee);
                }
                $record->load('activities');
                Notification::make()->title('Sarcină salvată')->success()->send();
            });
    }

    public static function taskFields(bool $withLead = false): array
    {
        return array_values(array_filter([
            $withLead ? Select::make('lead_id')->label('Solicitare (opțional)')->native(false)->searchable()
                ->getSearchResultsUsing(fn (string $search) => Lead::where(fn ($w) => $w->where('name', 'like', "%$search%")->orWhere('reference', 'like', "%$search%")->orWhere('phone', 'like', "%$search%"))
                    ->limit(20)->get()->mapWithKeys(fn ($l) => [$l->id => $l->reference.' · '.$l->name])->all())
                ->getOptionLabelUsing(fn ($value) => ($l = Lead::find($value)) ? $l->reference.' · '.$l->name : null) : null,
            Select::make('type')->label('Tip')->options(LeadTask::TYPES)->required()->native(false)->live()
                ->afterStateUpdated(function (?string $state, Set $set, Get $get, $record = null) {
                    $who = $record instanceof Lead ? $record->name : (($l = Lead::find($get('lead_id'))) ? $l->name : '');
                    $set('title', trim(match ($state) {
                        'call' => 'Sună: ', 'follow_up' => 'Revino la: ', 'measurement' => 'Măsurători: ', 'meeting' => 'Întâlnire: ',
                        'offer' => 'Ofertă pentru: ', 'installation' => 'Montaj: ', default => '',
                    }.$who));
                }),
            TextInput::make('title')->label('Ce trebuie făcut')->required()->maxLength(190),
            DateTimePicker::make('due_at')->label('Când')->required()->seconds(false)->timezone('Europe/Bucharest')->native(false)->minutesStep(15)
                ->displayFormat('d.m.Y, H:i')->locale('ro')->firstDayOfWeek(1),
            Select::make('assigned_to')->label('Cine')->options(fn () => self::team())->native(false)->required(),
            TextInput::make('location')->label('Locul')->maxLength(190)
                ->visible(fn (Get $get) => in_array($get('type'), LeadTask::APPOINTMENTS, true)),
            Textarea::make('notes')->label('Detalii')->rows(3),
        ]));
    }

    /** People who can work on requests. */
    public static function team(): array
    {
        return User::where('is_active', true)->where(fn ($q) => $q->permission('crm.manage')->orWhereHas('roles', fn ($r) => $r->where('name', 'super-admin')))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function notifyAssignee(Lead $lead): void
    {
        if ($lead->assignee && $lead->assigned_to !== auth()->id()) {
            Notification::make()->title('Ți-a fost alocată o solicitare')->body($lead->reference.' · '.$lead->name)
                ->icon('heroicon-o-inbox-arrow-down')
                ->actions([Action::make('open')->label('Deschide')->url(route('filament.admin.resources.leads.view', $lead))])
                ->sendToDatabase($lead->assignee);
        }
    }

    public static function call(): Action
    {
        return Action::make('call')->label('Sună')->icon('heroicon-o-phone')->color('success')
            ->url(fn (Lead $record) => 'tel:'.preg_replace('/[^0-9+]/', '', (string) $record->phone))
            ->visible(fn (Lead $record) => filled($record->phone));
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-oval-left')->color('gray')
            ->url(fn (Lead $record) => 'https://wa.me/'.self::waNumber($record->phone), shouldOpenInNewTab: true)
            ->visible(fn (Lead $record) => filled($record->phone));
    }

    public static function email(): Action
    {
        return Action::make('email')->label('E-mail')->icon('heroicon-o-envelope')->color('gray')
            ->url(fn (Lead $record) => 'mailto:'.$record->email);
    }

    /** Romanian mobile numbers written as 07xx… become 407xx… for wa.me. */
    public static function waNumber(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '0')) {
            $d = '40'.substr($d, 1);
        }

        return $d;
    }
}
