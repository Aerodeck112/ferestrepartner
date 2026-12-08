<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LeadTasks\LeadTaskResource;
use App\Models\LeadTask;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The signed-in user's open tasks up to the end of today (overdue first). */
class MyTasks extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Sarcinile mele pentru azi';

    public static function canView(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(LeadTask::open()->where('assigned_to', auth()->id())->where('due_at', '<=', now('Europe/Bucharest')->endOfDay()->utc())
                ->with('lead')->orderBy('due_at'))
            ->paginated(false)
            ->columns([
                TextColumn::make('due_at')->label('Când')->dateTime('d.m H:i', 'Europe/Bucharest')
                    ->color(fn (LeadTask $t) => $t->isOverdue() ? 'danger' : null)
                    ->description(fn (LeadTask $t) => $t->isOverdue() ? 'întârziată' : null),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn ($state) => LeadTask::TYPES[$state] ?? $state),
                TextColumn::make('title')->label('Ce')->weight('medium')->description(fn (LeadTask $t) => $t->location),
                TextColumn::make('lead.name')->label('Solicitare')->placeholder('—')
                    ->url(fn (LeadTask $t) => $t->lead ? route('filament.admin.resources.leads.view', $t->lead) : null),
            ])
            ->recordActions([
                Action::make('done')->label('Făcută')->icon('heroicon-o-check')->color('success')->button()
                    ->action(function (LeadTask $t) {
                        $t->update(['done_at' => now()]);
                        $t->lead?->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => 'Sarcină făcută: '.$t->title]);
                    }),
            ])
            ->headerActions([Action::make('all')->label('Toate sarcinile')->url(LeadTaskResource::getUrl('index'))->link()])
            ->emptyStateHeading('Nicio sarcină pentru azi')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
