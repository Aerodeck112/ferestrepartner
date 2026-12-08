<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers;
use App\Filament\Resources\Companies\Pages\ManageCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Models\Company;
use App\Models\Opportunity;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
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

/** Companii (brief §13): client firms, builders, architects, developers, distributors. */
class CompanyResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = 'companie';

    protected static ?string $pluralModelLabel = 'Companii';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'companii';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'cui'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(190),
            Select::make('kind')->label('Tip')->options(Company::KINDS)->default('company')->required()->native(false),
            TextInput::make('cui')->label('CUI / cod fiscal')->maxLength(20)
                ->unique(ignoreRecord: true)->validationMessages(['unique' => 'Există deja o companie cu acest CUI.']),
            TextInput::make('reg_com')->label('Nr. Registrul Comerțului')->maxLength(40),
            TextInput::make('phone')->label('Telefon')->tel()->maxLength(40),
            TextInput::make('email')->label('E-mail')->email()->maxLength(190),
            TextInput::make('website')->label('Website')->url()->maxLength(190),
            TextInput::make('address')->label('Adresă')->maxLength(190),
            TextInput::make('city')->label('Localitate')->maxLength(120),
            TextInput::make('county')->label('Județ')->maxLength(120),
            Crm::teamSelect(),
            TagsInput::make('tags')->label('Etichete'),
            Textarea::make('notes')->label('Note interne')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Date firmă')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('kind')->label('Tip')->badge()->color('gray')->formatStateUsing(fn ($state) => Company::KINDS[$state] ?? $state),
                TextEntry::make('cui')->label('CUI')->placeholder('—')->copyable()->helperText(fn (Company $r) => $r->reg_com),
                TextEntry::make('phone')->label('Telefon')->placeholder('—')
                    ->url(fn (Company $r) => $r->phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $r->phone) : null),
                TextEntry::make('email')->label('E-mail')->placeholder('—')->url(fn (Company $r) => $r->email ? 'mailto:'.$r->email : null),
                TextEntry::make('website')->label('Website')->placeholder('—')->url(fn ($state) => $state, shouldOpenInNewTab: true),
                TextEntry::make('location')->label('Adresă')->placeholder('—')
                    ->state(fn (Company $r) => collect([$r->address, Crm::location($r)])->filter()->implode(', ') ?: null),
                TextEntry::make('notes')->label('Note interne')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn ($state) => new \Illuminate\Support\HtmlString(nl2br(e($state)))),
            ]),
            Section::make('Relație')->columnSpan(1)->schema([
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
                TextEntry::make('tags')->label('Etichete')->badge()->placeholder('—'),
                TextEntry::make('pipeline')->label('Oportunități deschise')->placeholder('—')
                    ->state(fn (Company $r) => ($q = $r->opportunities()->whereIn('stage', Opportunity::OPEN))->count()
                        ? $q->count().' · '.Crm::money($r->opportunities()->whereIn('stage', Opportunity::OPEN)->sum('value')) : null),
                TextEntry::make('won')->label('Proiecte')->placeholder('—')
                    ->state(fn (Company $r) => $r->projects()->count() ? $r->projects()->count().' · '.Crm::money($r->projects()->sum('value')) : null),
                TextEntry::make('created_at')->label('În CRM din')->dateTime('d.m.Y', Crm::TZ),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('assignee')->withCount(['contacts', 'leads'])
                ->withCount(['opportunities as open_opportunities_count' => fn (Builder $query) => $query->whereIn('stage', Opportunity::OPEN)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable(['name', 'cui'])->sortable()->weight('medium')
                    ->description(fn (Company $r) => $r->cui ? 'CUI '.$r->cui : null),
                TextColumn::make('kind')->label('Tip')->badge()->color('gray')->formatStateUsing(fn ($state) => Company::KINDS[$state] ?? $state),
                TextColumn::make('city')->label('Localitate')->placeholder('—')->description(fn (Company $r) => $r->county)->toggleable(),
                TextColumn::make('contacts_count')->label('Persoane')->alignCenter(),
                TextColumn::make('leads_count')->label('Solicitări')->alignCenter()->sortable(),
                TextColumn::make('open_opportunities_count')->label('Oportunități')->alignCenter()->sortable(),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Tip')->options(Company::KINDS)->multiple(),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => \App\Filament\Resources\Leads\Actions\LeadActions::team()),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('Nicio companie')
            ->emptyStateDescription('Companiile se creează singure când cineva completează câmpul „Companie” pe site; poți adăuga și manual.');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ContactsRelationManager::class,
            RelationManagers\OpportunitiesRelationManager::class,
            RelationManagers\LeadsRelationManager::class,
            RelationManagers\ProjectsRelationManager::class,
            RelationManagers\CommunicationsRelationManager::class,
            RelationManagers\TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCompanies::route('/'),
            'view' => ViewCompany::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
