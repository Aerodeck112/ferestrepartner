<?php

namespace App\Filament\Resources\Opportunities;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Opportunities\Pages\ManageOpportunities;
use App\Filament\Resources\Opportunities\Pages\ViewOpportunity;
use App\Models\CrmProject;
use App\Models\Lead;
use App\Models\Opportunity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Oportunități B2B (brief §13): longer sales with firms, with stage, value, chance and expected close. */
class OpportunityResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Opportunity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $modelLabel = 'oportunitate';

    protected static ?string $pluralModelLabel = 'Oportunități B2B';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'oportunitati';

    protected static ?string $recordTitleAttribute = 'title';

    public static function stageColor(?string $s): string
    {
        return match ($s) {
            'identified' => 'gray', 'contacted', 'meeting' => 'info', 'proposal', 'negotiation' => 'warning', 'won' => 'success', 'lost' => 'danger', default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Denumire')->required()->maxLength(190)->columnSpanFull()
                ->placeholder('ex.: Bloc P+4 Tudor – tâmplărie aluminiu, acord-cadru 2027'),
            Crm::companySelect()->required(fn ($livewire) => ! Crm::ownedBy('contact_id')($livewire)),
            Crm::contactSelect(),
            Select::make('kind')->label('Tip')->options(Opportunity::KINDS)->required()->native(false)->default('project'),
            Select::make('stage')->label('Etapă')->options(Opportunity::STAGES)->required()->native(false)->default('identified')->live()
                ->afterStateUpdated(fn (?string $state, Set $set) => $set('probability', Opportunity::PROBABILITY[$state] ?? null)),
            Select::make('lost_reason')->label('Motivul pierderii')->options(Lead::LOST_REASONS)->native(false)
                ->visible(fn (Get $get) => $get('stage') === 'lost')->required(fn (Get $get) => $get('stage') === 'lost'),
            TextInput::make('value')->label('Valoare estimată (lei)')->numeric()->minValue(0)
                ->helperText('Estimarea echipei. Nu este vizibilă clientului.'),
            TextInput::make('probability')->label('Șansă (%)')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                ->helperText('Se completează din etapă; o poți ajusta.'),
            DatePicker::make('expected_close_on')->label('Decizie estimată')->native(false)->displayFormat('d.m.Y')->locale('ro')->firstDayOfWeek(1),
            Crm::teamSelect(),
            TextInput::make('next_step')->label('Pasul următor')->maxLength(190)->columnSpanFull(),
            Textarea::make('notes')->label('Note')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Oportunitate')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('company.name')->label('Companie')->placeholder('—')->weight('medium')
                    ->url(fn (Opportunity $r) => $r->company ? CompanyResource::getUrl('view', ['record' => $r->company]) : null),
                TextEntry::make('contact.name')->label('Persoană de contact')->placeholder('—')
                    ->url(fn (Opportunity $r) => $r->contact ? ContactResource::getUrl('view', ['record' => $r->contact]) : null)
                    ->helperText(fn (Opportunity $r) => collect([$r->contact?->phone, $r->contact?->email])->filter()->implode(' · ') ?: null),
                TextEntry::make('kind')->label('Tip')->formatStateUsing(fn ($state) => Opportunity::KINDS[$state] ?? $state),
                TextEntry::make('lead.reference')->label('Pornită din solicitarea')->placeholder('—')
                    ->url(fn (Opportunity $r) => $r->lead ? \App\Filament\Resources\Leads\LeadResource::getUrl('view', ['record' => $r->lead]) : null),
                TextEntry::make('next_step')->label('Pasul următor')->placeholder('—')->columnSpanFull()->weight('medium'),
                TextEntry::make('notes')->label('Note')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn ($state) => new \Illuminate\Support\HtmlString(nl2br(e($state)))),
            ]),
            Section::make('Urmărire')->columnSpan(1)->schema([
                TextEntry::make('stage')->label('Etapă')->badge()->formatStateUsing(fn ($state) => Opportunity::STAGES[$state] ?? $state)
                    ->color(fn ($state) => self::stageColor($state))
                    ->helperText(fn (Opportunity $r) => $r->lost_reason ? 'motiv: '.Lead::LOST_REASONS[$r->lost_reason] : null),
                TextEntry::make('value')->label('Valoare estimată')->placeholder('—')->formatStateUsing(fn ($state) => Crm::money($state))
                    ->helperText(fn (Opportunity $r) => $r->value ? 'ponderată cu șansa de '.$r->probability.'%: '.Crm::money($r->weighted()) : null),
                TextEntry::make('expected_close_on')->label('Decizie estimată')->placeholder('—')->date('d.m.Y')
                    ->color(fn (Opportunity $r) => $r->expected_close_on?->isPast() && in_array($r->stage, Opportunity::OPEN, true) ? 'danger' : null),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
                TextEntry::make('created_at')->label('Creată')->dateTime('d.m.Y', Crm::TZ),
            ]),
        ]);
    }

    public static function table(Table $table, bool $compact = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company', 'assignee']))
            ->defaultSort('expected_close_on')
            ->columns(array_values(array_filter([
                TextColumn::make('title')->label('Oportunitate')->searchable()->weight('medium')->wrap()->grow()->width('40%')
                    ->description(fn (Opportunity $r) => $compact ? $r->next_step : collect([$r->company?->name, $r->next_step])->filter()->implode(' · ')),
                TextColumn::make('stage')->label('Etapă')->badge()->formatStateUsing(fn ($state) => Opportunity::STAGES[$state] ?? $state)
                    ->color(fn ($state) => self::stageColor($state)),
                $compact ? null : TextColumn::make('kind')->label('Tip')->formatStateUsing(fn ($state) => Opportunity::KINDS[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('value')->label('Valoare')->formatStateUsing(fn ($state) => Crm::money($state))->placeholder('—')->sortable()
                    ->description(fn (Opportunity $r) => $r->value ? $r->probability.'% · '.Crm::money($r->weighted()) : null),
                TextColumn::make('expected_close_on')->label('Decizie')->date('d.m.Y')->placeholder('—')->sortable()
                    ->color(fn (Opportunity $r) => $r->expected_close_on?->isPast() && in_array($r->stage, Opportunity::OPEN, true) ? 'danger' : null),
                $compact ? null : TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—'),
            ])))
            ->filters($compact ? [] : [
                SelectFilter::make('stage')->label('Etapă')->options(Opportunity::STAGES)->multiple(),
                SelectFilter::make('kind')->label('Tip')->options(Opportunity::KINDS)->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => \App\Filament\Resources\Leads\Actions\LeadActions::team()),
                TrashedFilter::make(),
            ])
            ->recordActions($compact ? [] : [\Filament\Actions\ActionGroup::make([self::stageAction(), EditAction::make(), DeleteAction::make(), RestoreAction::make()])])
            ->emptyStateHeading('Nicio oportunitate')
            ->emptyStateDescription('Adaugă colaborările cu constructori, arhitecți, dezvoltatori sau distribuitori: valoare, șansă, pasul următor.');
    }

    public static function stageAction(): Action
    {
        return Action::make('stage')->label('Schimbă etapa')->icon('heroicon-o-arrow-path')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Salvează')
            ->fillForm(fn (Opportunity $record) => ['stage' => $record->stage, 'next_step' => $record->next_step, 'project' => true])
            ->schema([
                Select::make('stage')->label('Etapă nouă')->options(Opportunity::STAGES)->required()->native(false)->live(),
                Select::make('lost_reason')->label('Motivul pierderii')->options(Lead::LOST_REASONS)->native(false)->required()
                    ->visible(fn (Get $get) => $get('stage') === 'lost'),
                TextInput::make('next_step')->label('Pasul următor')->maxLength(190)->visible(fn (Get $get) => ! in_array($get('stage'), ['won', 'lost'], true)),
                Toggle::make('project')->label('Creează proiectul de execuție')->visible(fn (Get $get, Opportunity $record) => $get('stage') === 'won' && ! $record->projects()->exists()),
            ])
            ->action(function (Opportunity $record, array $data) {
                $record->update(array_intersect_key($data, array_flip(['stage', 'lost_reason', 'next_step'])));
                if ($record->stage === 'won' && ($data['project'] ?? false) && ! $record->projects()->exists()) {
                    $p = CrmProject::create(['name' => $record->title, 'opportunity_id' => $record->id, 'company_id' => $record->company_id,
                        'contact_id' => $record->contact_id, 'value' => $record->value, 'assigned_to' => $record->assigned_to, 'lead_id' => $record->lead_id]);
                    Notification::make()->title('Oportunitate câștigată — proiect creat')->body($p->reference)->success()->send();

                    return;
                }
                Notification::make()->title('Etapă actualizată')->success()->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\CommunicationsRelationManager::class,
            RelationManagers\TasksRelationManager::class,
            RelationManagers\ProjectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOpportunities::route('/'),
            'view' => ViewOpportunity::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
