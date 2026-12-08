<?php

namespace App\Filament\Resources\CrmProjects;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\CrmProjects\Pages\ManageCrmProjects;
use App\Filament\Resources\CrmProjects\Pages\ViewCrmProject;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Models\CrmProject;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Proiecte (brief §13): the work after a signed contract — measurements, production, delivery, installation. */
class CrmProjectResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = CrmProject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $modelLabel = 'proiect';

    protected static ?string $pluralModelLabel = 'Proiecte în execuție';

    protected static ?string $navigationLabel = 'Proiecte (execuție)';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'proiecte';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'reference'];
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'planning' => 'gray', 'measurements' => 'info', 'production', 'delivery' => 'warning', 'installation' => 'primary',
            'completed' => 'success', 'on_hold' => 'gray', 'cancelled' => 'danger', default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        $date = fn (string $n, string $l) => DatePicker::make($n)->label($l)->native(false)->displayFormat('d.m.Y')->locale('ro')->firstDayOfWeek(1);

        return $schema->columns(2)->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(190)->columnSpanFull()
                ->placeholder('ex.: Casa Pop – Sâncraiu de Mureș'),
            Crm::contactSelect(),
            Crm::companySelect(),
            Select::make('status')->label('Stare')->options(CrmProject::STATUSES)->required()->native(false)->default('planning'),
            TextInput::make('value')->label('Valoare contract (lei)')->numeric()->minValue(0),
            TextInput::make('address')->label('Adresa lucrării')->maxLength(190)->columnSpanFull(),
            TextInput::make('city')->label('Localitate')->maxLength(120),
            TextInput::make('county')->label('Județ')->maxLength(120),
            $date('starts_on', 'Început'),
            $date('installation_on', 'Montaj programat'),
            $date('completed_on', 'Finalizat la'),
            Crm::teamSelect(),
            Textarea::make('notes')->label('Note')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Proiect')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('contact.name')->label('Client')->placeholder('—')->weight('medium')
                    ->url(fn (CrmProject $r) => $r->contact ? ContactResource::getUrl('view', ['record' => $r->contact]) : null)
                    ->helperText(fn (CrmProject $r) => collect([$r->contact?->phone, $r->contact?->email])->filter()->implode(' · ') ?: null),
                TextEntry::make('company.name')->label('Companie')->placeholder('—')
                    ->url(fn (CrmProject $r) => $r->company ? CompanyResource::getUrl('view', ['record' => $r->company]) : null),
                TextEntry::make('where')->label('Adresa lucrării')->placeholder('—')->columnSpanFull()
                    ->state(fn (CrmProject $r) => collect([$r->address, Crm::location($r)])->filter()->implode(', ') ?: null),
                TextEntry::make('lead.reference')->label('Din solicitarea')->placeholder('—')
                    ->url(fn (CrmProject $r) => $r->lead ? LeadResource::getUrl('view', ['record' => $r->lead]) : null),
                TextEntry::make('opportunity.title')->label('Din oportunitatea')->placeholder('—')
                    ->url(fn (CrmProject $r) => $r->opportunity ? OpportunityResource::getUrl('view', ['record' => $r->opportunity]) : null),
                TextEntry::make('notes')->label('Note')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn ($state) => new \Illuminate\Support\HtmlString(nl2br(e($state)))),
            ]),
            Section::make('Execuție')->columnSpan(1)->schema([
                TextEntry::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => CrmProject::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state)),
                TextEntry::make('value')->label('Valoare contract')->placeholder('—')->formatStateUsing(fn ($state) => Crm::money($state)),
                TextEntry::make('starts_on')->label('Început')->placeholder('—')->date('d.m.Y'),
                TextEntry::make('installation_on')->label('Montaj programat')->placeholder('—')->date('d.m.Y'),
                TextEntry::make('completed_on')->label('Finalizat')->placeholder('—')->date('d.m.Y'),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
            ]),
        ]);
    }

    public static function table(Table $table, bool $compact = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contact', 'company', 'assignee']))
            ->defaultSort('created_at', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('name')->label('Proiect')->searchable(['name', 'reference'])->weight('medium')->wrap()->grow()->width('35%')
                    ->description(fn (CrmProject $r) => collect([$r->reference, $compact ? null : ($r->company?->name ?? $r->contact?->name)])->filter()->implode(' · ')),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => CrmProject::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state)),
                $compact ? null : TextColumn::make('city')->label('Localitate')->placeholder('—')->toggleable(),
                TextColumn::make('value')->label('Valoare')->formatStateUsing(fn ($state) => Crm::money($state))->placeholder('—')->sortable(),
                TextColumn::make('installation_on')->label('Montaj')->date('d.m.Y')->placeholder('—')->sortable(),
                $compact ? null : TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—'),
            ])))
            ->filters($compact ? [] : [
                SelectFilter::make('status')->label('Stare')->options(CrmProject::STATUSES)->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => \App\Filament\Resources\Leads\Actions\LeadActions::team()),
                TrashedFilter::make(),
            ])
            ->recordActions($compact ? [] : [\Filament\Actions\ActionGroup::make([self::statusAction(), EditAction::make(), DeleteAction::make(), RestoreAction::make()])])
            ->emptyStateHeading('Niciun proiect')
            ->emptyStateDescription('Proiectele se creează din solicitarea cu contract semnat („Creează proiect”) sau dintr-o oportunitate câștigată.');
    }

    public static function statusAction(): Action
    {
        return Action::make('status')->label('Schimbă starea')->icon('heroicon-o-arrow-path')->color('gray')
            ->authorize('update')->modalSubmitActionLabel('Salvează')
            ->fillForm(fn (CrmProject $record) => $record->only(['status', 'installation_on']))
            ->schema([
                Select::make('status')->label('Stare')->options(CrmProject::STATUSES)->required()->native(false),
                DatePicker::make('installation_on')->label('Montaj programat')->native(false)->displayFormat('d.m.Y')->locale('ro')->firstDayOfWeek(1),
            ])
            ->action(function (CrmProject $record, array $data) {
                $record->update($data);
                // keep the request's pipeline in step with delivery
                $map = ['production' => 'production', 'delivery' => 'production', 'installation' => 'installation', 'completed' => 'completed'];
                if ($record->lead && isset($map[$record->status]) && $record->lead->status !== $map[$record->status]
                    && array_search($record->lead->status, array_keys(\App\Models\Lead::STATUSES)) < array_search($map[$record->status], array_keys(\App\Models\Lead::STATUSES))) {
                    $record->lead->setStatus($map[$record->status], auth()->user(), 'Din proiectul '.$record->reference);
                }
                Notification::make()->title('Stare actualizată')->success()->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\TasksRelationManager::class,
            RelationManagers\CommunicationsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCrmProjects::route('/'),
            'view' => ViewCrmProject::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
