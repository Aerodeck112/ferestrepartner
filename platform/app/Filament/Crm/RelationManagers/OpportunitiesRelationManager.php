<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Models\Opportunity;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OpportunitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'opportunities';

    protected static ?string $title = 'Oportunități B2B';

    protected static ?string $modelLabel = 'oportunitate';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->opportunities()->whereIn('stage', Opportunity::OPEN)->count() ?: '') ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return OpportunityResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return OpportunityResource::table($table, compact: true)
            ->recordUrl(fn (Opportunity $record) => OpportunityResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                CreateAction::make()->label('Oportunitate nouă')
                    ->fillForm(fn () => ['stage' => 'identified', 'kind' => 'project', 'assigned_to' => $this->getOwnerRecord()->assigned_to ?? auth()->id()]),
            ])
            ->recordActions([])->toolbarActions([]);
    }
}
