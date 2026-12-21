<?php

namespace App\Filament\Resources\Contacts;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\Pages\ManageContacts;
use App\Filament\Resources\Contacts\Pages\ViewContact;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Models\Contact;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;

/** Contacte (brief §13): one record per person, with all their requests, communications, tasks and projects. */
class ContactResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static ?string $modelLabel = 'contact';

    protected static ?string $pluralModelLabel = 'Contacte';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'contacte';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'phone'];
    }

    public static function clientTypes(): array
    {
        return collect(config('configurator.client_types'))->mapWithKeys(fn ($k) => [$k => trans("configurator.options.client_types.$k", [], 'ro')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nume și prenume')->required()->maxLength(190),
            Crm::companySelect(),
            TextInput::make('phone')->label('Telefon')->tel()->maxLength(40),
            TextInput::make('email')->label('E-mail')->email()->maxLength(190)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->whereNull('deleted_at'))
                ->validationMessages(['unique' => 'Există deja un contact cu acest e-mail.']),
            TextInput::make('position')->label('Funcție')->maxLength(120),
            Select::make('client_type')->label('Tip client')->options(self::clientTypes())->native(false),
            TextInput::make('city')->label('Localitate')->maxLength(120),
            TextInput::make('county')->label('Județ')->maxLength(120),
            Select::make('preferred_contact')->label('Contact preferat')->native(false)
                ->options(collect(Lead::CONTACT_METHODS)->mapWithKeys(fn ($k) => [$k => Lead::label('contact_methods', $k)])->all()),
            Crm::teamSelect(),
            TagsInput::make('tags')->label('Etichete')->columnSpanFull(),
            Textarea::make('notes')->label('Note interne')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Date de contact')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('phone')->label('Telefon')->placeholder('—')->copyable()
                    ->url(fn (Contact $r) => $r->phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $r->phone) : null),
                TextEntry::make('email')->label('E-mail')->placeholder('—')->copyable()->url(fn (Contact $r) => $r->email ? 'mailto:'.$r->email : null),
                TextEntry::make('company.name')->label('Companie')->placeholder('—')->weight('medium')
                    ->url(fn (Contact $r) => $r->company ? CompanyResource::getUrl('view', ['record' => $r->company]) : null)
                    ->helperText(fn (Contact $r) => $r->position),
                TextEntry::make('client_type')->label('Tip client')->placeholder('—')->formatStateUsing(fn ($state) => self::clientTypes()[$state] ?? $state),
                TextEntry::make('location')->label('Localitate')->placeholder('—')->state(fn (Contact $r) => Crm::location($r)),
                TextEntry::make('preferred_contact')->label('Preferă')->placeholder('—')->formatStateUsing(fn ($state) => Lead::label('contact_methods', $state)),
                TextEntry::make('notes')->label('Note interne')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn ($state) => new HtmlString(nl2br(e($state)))),
            ]),
            Section::make('Relație')->columnSpan(1)->schema([
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
                TextEntry::make('tags')->label('Etichete')->badge()->placeholder('—'),
                TextEntry::make('value')->label('Valoare solicitări / proiecte')
                    ->state(fn (Contact $r) => Crm::money($r->leads()->sum('estimated_value') + $r->projects()->sum('value')) ?: null)->placeholder('—'),
                TextEntry::make('created_at')->label('În CRM din')->dateTime('d.m.Y', Crm::TZ),
                TextEntry::make('marketing_consent_at')->label('Acord marketing')->placeholder('Nu')->prefix('Da, din ')
                    ->dateTime('d.m.Y', Crm::TZ)->helperText(fn (Contact $r) => $r->marketing_consent_text),
            ]),
        ]);
    }

    public static function table(Table $table, bool $compact = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company', 'assignee'])->withCount('leads'))
            ->defaultSort('created_at', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('name')->label('Nume')->searchable(['name', 'email', 'phone'])->sortable()->weight('medium')
                    ->description(fn (Contact $r) => $r->position),
                $compact ? null : TextColumn::make('company.name')->label('Companie')->placeholder('—')->searchable(),
                TextColumn::make('phone')->label('Telefon')->placeholder('—'),
                TextColumn::make('email')->label('E-mail')->placeholder('—')->toggleable(),
                $compact ? null : TextColumn::make('client_type')->label('Tip')->badge()->color('gray')->placeholder('—')
                    ->formatStateUsing(fn ($state) => self::clientTypes()[$state] ?? $state)->toggleable(),
                $compact ? null : TextColumn::make('city')->label('Localitate')->placeholder('—')->toggleable()
                    ->description(fn (Contact $r) => $r->county),
                $compact ? null : TextColumn::make('leads_count')->label('Solicitări')->alignCenter()->sortable(),
                $compact ? null : TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—')->toggleable(),
                $compact ? null : TextColumn::make('created_at')->label('Adăugat')->date('d.m.Y', Crm::TZ)->sortable()->toggleable(),
            ])))
            ->filters($compact ? [] : [
                SelectFilter::make('client_type')->label('Tip client')->options(self::clientTypes())->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => LeadActions::team()),
                TernaryFilter::make('marketing')->label('Acord marketing')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('marketing_consent_at'), false: fn (Builder $query) => $query->whereNull('marketing_consent_at')),
                TrashedFilter::make(),
            ])
            ->recordActions($compact ? [] : [EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->toolbarActions($compact ? [] : [
                BulkActionGroup::make([
                    BulkAction::make('spam')->label('Șterge ca spam (cu solicitările lor)')->icon('heroicon-o-no-symbol')->color('danger')
                        ->authorize('deleteAny')->requiresConfirmation()->modalHeading('Ștergi contactele selectate ca spam?')
                        ->modalDescription('Solicitările lor ajung în CRM › Solicitări › Spam (de acolo le ștergi de tot), iar contactele se șterg.')
                        ->modalSubmitActionLabel('Șterge ca spam')
                        ->action(function (Collection $records) {
                            foreach ($records as $contact) {
                                $contact->leads()->get()->each->setStatus('spam', auth()->user());
                                Contact::whereKey($contact->id)->first()?->delete();   // still there only if something else uses it
                            }
                            Notification::make()->title($records->count().' contacte șterse ca spam')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Șterge selecția'),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->label('Șterge definitiv (GDPR)'),
                ]),
            ])
            ->emptyStateHeading('Niciun contact')
            ->emptyStateDescription('Contactele se creează singure din formularele site-ului; poți adăuga și manual.');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\LeadsRelationManager::class,
            RelationManagers\CommunicationsRelationManager::class,
            RelationManagers\TasksRelationManager::class,
            RelationManagers\OpportunitiesRelationManager::class,
            RelationManagers\ProjectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageContacts::route('/'),
            'view' => ViewContact::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
