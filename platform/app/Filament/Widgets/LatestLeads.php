<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Models\Lead;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestLeads extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Ultimele solicitări';

    public static function canView(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Lead::query()->where('status', '!=', 'spam')->latest()->limit(8))
            ->paginated(false)
            ->recordUrl(fn (Lead $r) => route('filament.admin.resources.leads.view', $r))
            ->columns([
                TextColumn::make('created_at')->label('Primită')->since(),
                TextColumn::make('type')->label('Tip')->badge()->formatStateUsing(fn ($state) => Lead::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'quote' => 'primary', 'configurator' => 'info', default => 'gray' }),
                TextColumn::make('name')->label('Client')->description(fn (Lead $r) => $r->phone ?: $r->email),
                TextColumn::make('city')->label('Localitate')->placeholder('—'),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => LeadInfolist::statusColor($state)),
            ])
            ->emptyStateHeading('Nicio solicitare încă');
    }
}
