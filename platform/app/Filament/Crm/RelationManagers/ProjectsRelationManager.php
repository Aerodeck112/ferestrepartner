<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Resources\CrmProjects\CrmProjectResource;
use App\Models\CrmProject;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Proiecte';

    protected static ?string $modelLabel = 'proiect';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->projects()->count() ?: '') ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return CrmProjectResource::form($schema);
    }

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return CrmProjectResource::table($table, compact: true)
            ->recordUrl(fn (CrmProject $record) => CrmProjectResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                CreateAction::make()->label('Proiect nou')
                    ->fillForm(fn () => ['status' => 'planning', 'assigned_to' => $owner->assigned_to ?? auth()->id(),
                        'name' => $owner instanceof \App\Models\Opportunity ? $owner->title : null,
                        'city' => $owner->city ?? null, 'county' => $owner->county ?? null,
                        'company_id' => $owner->company_id ?? null, 'contact_id' => $owner->contact_id ?? null]),
            ])
            ->recordActions([])->toolbarActions([]);
    }
}
