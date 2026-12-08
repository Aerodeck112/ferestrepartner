<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Models\LeadTask;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Sarcini și programări';

    protected static ?string $modelLabel = 'sarcină';

    protected static ?string $pluralModelLabel = 'sarcini';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->tasks()->whereNull('done_at')->count() ?: '') ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(LeadActions::taskFields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('due_at')->label('Când')->dateTime('D d.m.Y, H:i', Crm::TZ)
                    ->color(fn (LeadTask $t) => $t->isOverdue() ? 'danger' : null)
                    ->description(fn (LeadTask $t) => $t->done_at ? 'făcută' : $t->due_at->locale('ro')->diffForHumans()),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn ($state) => LeadTask::TYPES[$state] ?? $state)
                    ->color(fn ($state) => in_array($state, LeadTask::APPOINTMENTS, true) ? 'info' : 'gray'),
                TextColumn::make('title')->label('Ce')->wrap()->description(fn (LeadTask $t) => $t->location),
                TextColumn::make('assignee.name')->label('Cine')->placeholder('—'),
            ])
            ->recordClasses(fn (LeadTask $t) => $t->done_at ? 'opacity-60' : null)
            ->headerActions([
                CreateAction::make()->label('Sarcină nouă')
                    ->fillForm(fn () => ['type' => 'call', 'assigned_to' => $this->getOwnerRecord()->assigned_to ?? auth()->id(),
                        'due_at' => now(Crm::TZ)->addDay()->setTime(10, 0), 'title' => 'Sună: '.Crm::title($this->getOwnerRecord())])
                    ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()])
                    ->after(fn (LeadTask $record) => Crm::notifyTask($record)),
            ])
            ->recordActions([
                Action::make('done')->label('Făcută')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (LeadTask $record) => ! $record->done_at)->authorize('update')
                    ->action(fn (LeadTask $record) => $record->update(['done_at' => now()])),
                EditAction::make(), DeleteAction::make(),
            ])
            ->emptyStateHeading('Nicio sarcină')
            ->emptyStateDescription('Programează un apel, o întâlnire sau măsurători, cu reminder.');
    }
}
