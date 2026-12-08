<?php

namespace App\Filament\Resources\LeadTasks;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\LeadTasks\Pages\ManageLeadTasks;
use App\Models\LeadTask;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Sarcini și programări: calls to make, follow-ups, measurements and meetings, each with a reminder. */
class LeadTaskResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = LeadTask::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $modelLabel = 'sarcină';

    protected static ?string $pluralModelLabel = 'Sarcini și programări';

    protected static ?string $navigationLabel = 'Sarcini și programări';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'sarcini';

    public static function getNavigationBadge(): ?string
    {
        $n = LeadTask::open()->where('assigned_to', auth()->id())->where('due_at', '<=', now()->endOfDay())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return LeadTask::open()->where('assigned_to', auth()->id())->where('due_at', '<', now())->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sarcinile tale pentru azi și cele întârziate';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(LeadActions::taskFields(withLead: true));
    }

    public static function table(Table $table): Table
    {
        $tz = 'Europe/Bucharest';

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lead', 'assignee', 'contact', 'company', 'opportunity', 'project', 'prospect']))
            ->defaultSort('due_at')
            ->columns([
                TextColumn::make('due_at')->label('Când')->dateTime('D d.m.Y, H:i', $tz)->sortable()
                    ->description(fn (LeadTask $t) => $t->done_at ? 'făcută' : $t->due_at->locale('ro')->diffForHumans())
                    ->color(fn (LeadTask $t) => $t->isOverdue() ? 'danger' : null),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn ($state) => LeadTask::TYPES[$state] ?? $state)
                    ->color(fn ($state) => in_array($state, LeadTask::APPOINTMENTS, true) ? 'info' : 'gray'),
                TextColumn::make('title')->label('Ce')->weight('medium')->searchable()->wrap()
                    ->description(fn (LeadTask $t) => collect([$t->location, Str::limit((string) $t->notes, 80)])->filter()->implode(' · ') ?: null),
                TextColumn::make('about')->label('Despre')->placeholder('—')->wrap()
                    ->state(fn (LeadTask $t) => $t->about()[0] ?? null)
                    ->url(fn (LeadTask $t) => $t->about()[1] ?? null),
                TextColumn::make('assignee.name')->label('Cine')->placeholder('—'),
            ])
            ->recordClasses(fn (LeadTask $t) => $t->done_at ? 'opacity-60' : null)
            ->filters([
                SelectFilter::make('type')->label('Tip')->options(LeadTask::TYPES)->multiple(),
                SelectFilter::make('assigned_to')->label('Cine')->options(fn () => LeadActions::team()),
            ])
            ->recordActions([
                Action::make('done')->label('Făcută')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (LeadTask $t) => ! $t->done_at)->authorize('update')
                    ->action(function (LeadTask $t) {
                        $t->update(['done_at' => now()]);
                        $t->lead?->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => 'Sarcină făcută: '.$t->title]);
                    }),
                Action::make('undo')->label('Redeschide')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (LeadTask $t) => (bool) $t->done_at)->authorize('update')
                    ->action(fn (LeadTask $t) => $t->update(['done_at' => null])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->emptyStateHeading('Nicio sarcină aici')
            ->emptyStateDescription('Adaugă o sarcină de pe fișa unei solicitări („Sarcină / programare”) sau de aici.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeadTasks::route('/')];
    }
}
