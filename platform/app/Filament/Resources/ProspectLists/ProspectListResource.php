<?php

namespace App\Filament\Resources\ProspectLists;

use App\Filament\Crm\Crm;
use App\Filament\Resources\ProspectLists\Pages\ManageProspectLists;
use App\Filament\Resources\Prospects\ProspectResource;
use App\Models\Prospect;
use App\Models\ProspectList;
use App\Support\ProspectExport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Prospecting lists (brief §15 "Liste de prospectare"). */
class ProspectListResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = ProspectList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $modelLabel = 'listă de prospectare';

    protected static ?string $pluralModelLabel = 'Liste de prospectare';

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'prospectare/liste';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nume')->required()->maxLength(120),
            Textarea::make('description')->label('Scop')->rows(3)->maxLength(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('author')->withCount(['prospects', 'prospects as open_count' => fn ($q) => $q->whereIn('status', ['new', 'qualified']),
                'prospects as imported_count' => fn ($q) => $q->where('status', 'imported')]))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Listă')->weight('medium')->searchable()->description(fn (ProspectList $r) => $r->description),
                TextColumn::make('prospects_count')->label('Firme')->alignCenter(),
                TextColumn::make('open_count')->label('În analiză')->alignCenter(),
                TextColumn::make('imported_count')->label('În CRM')->alignCenter(),
                TextColumn::make('author.name')->label('Creată de')->placeholder('—')
                    ->description(fn (ProspectList $r) => $r->created_at->timezone(Crm::TZ)->format('d.m.Y')),
            ])
            ->recordUrl(fn (ProspectList $r) => ProspectResource::getUrl('index', ['filters' => ['lists' => ['values' => [$r->id]], 'status' => ['values' => []]]]))
            ->recordActions([
                Action::make('export')->label('Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->action(fn (ProspectList $r) => ProspectExport::download(Prospect::whereHas('lists', fn ($q) => $q->whereKey($r->id)), 'lista-'.Str::slug($r->name))),
                EditAction::make(), DeleteAction::make()->modalDescription('Se șterge doar lista; firmele rămân.'),
            ])
            ->emptyStateHeading('Nicio listă')
            ->emptyStateDescription('Grupează firmele cu care vrei să lucrezi împreună, de exemplu „Dezvoltatori Mureș 2027”. Le adaugi din lista de firme potențiale.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageProspectLists::route('/')];
    }
}
