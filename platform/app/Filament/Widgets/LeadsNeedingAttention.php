<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Models\Lead;
use App\Models\Setting;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Requests waiting too long for a first answer, and offers nobody followed up (same thresholds as the alerts). */
class LeadsNeedingAttention extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Necesită atenție';

    public static function canView(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public static function query(): Builder
    {
        $hours = max(1, (int) Setting::get('leads', 'alert_new_hours', 4));
        $days = max(1, (int) Setting::get('leads', 'alert_offer_days', 7));

        return Lead::query()->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('status', 'new')->where('created_at', '<', now()->subHours($hours)))
            ->orWhere(fn ($w) => $w->where('status', 'offer_sent')->where('stage_changed_at', '<', now()->subDays($days))
                ->whereDoesntHave('activities', fn ($a) => $a->whereIn('type', ['call', 'email', 'note'])->where('created_at', '>=', now()->subDays($days)))));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(self::query()->with('assignee')->orderByRaw("status = 'new' desc")->orderBy('created_at'))
            ->paginated([5, 10, 25])->defaultPaginationPageOption(5)
            ->recordUrl(fn (Lead $r) => route('filament.admin.resources.leads.view', $r))
            ->columns([
                TextColumn::make('why')->label('De ce')->badge()
                    ->state(fn (Lead $r) => $r->status === 'new' ? 'Necontactată' : 'Ofertă fără răspuns')
                    ->color(fn (Lead $r) => $r->status === 'new' ? 'danger' : 'warning'),
                TextColumn::make('name')->label('Client')->description(fn (Lead $r) => $r->reference.($r->phone ? ' · '.$r->phone : '')),
                TextColumn::make('since')->label('De când')
                    ->state(fn (Lead $r) => ($r->status === 'new' ? $r->created_at : $r->stage_changed_at)?->locale('ro')->diffForHumans()),
                TextColumn::make('score')->label('Scor')->badge()->color(fn ($state) => \App\Support\LeadScore::color($state)),
                TextColumn::make('status')->label('Etapă')->badge()->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => LeadInfolist::statusColor($state)),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
            ])
            ->emptyStateHeading('Totul e la zi')
            ->emptyStateDescription('Nicio solicitare necontactată și nicio ofertă rămasă fără răspuns.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
