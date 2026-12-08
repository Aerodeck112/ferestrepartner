<?php

namespace App\Filament\Resources\Communications;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers\CommunicationsRelationManager;
use App\Filament\Resources\Communications\Pages\ManageCommunications;
use App\Models\Communication;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Istoric comunicări (brief §13): every call, e-mail, message and meeting the team logged, across all clients. */
class CommunicationResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Communication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $modelLabel = 'comunicare';

    protected static ?string $pluralModelLabel = 'Istoric comunicări';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'comunicari';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(2)->schema([
                Crm::contactSelect(),
                Crm::companySelect(),
                Select::make('lead_id')->label('Solicitare')->native(false)->relationship('lead', 'reference')->searchable(['reference', 'name'])
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->reference.' · '.$record->name),
                Select::make('opportunity_id')->label('Oportunitate')->native(false)->relationship('opportunity', 'title')->searchable(),
                Select::make('crm_project_id')->label('Proiect')->native(false)->relationship('project', 'name')->searchable(['name', 'reference']),
            ]),
            ...Crm::communicationFields(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return CommunicationsRelationManager::configureTable($table, extraFilters: [
                Filter::make('period')->schema([
                    DatePicker::make('from')->label('De la')->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('until')->label('Până la')->native(false)->displayFormat('d.m.Y'),
                ])->columns(2)->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('occurred_at', '>=', \Carbon\Carbon::parse($d, Crm::TZ)->startOfDay()->utc()))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('occurred_at', '<=', \Carbon\Carbon::parse($d, Crm::TZ)->endOfDay()->utc()))),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCommunications::route('/')];
    }
}
