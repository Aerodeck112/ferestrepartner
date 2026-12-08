<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Models\Lead;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['assignee', 'files']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Lead $record) => route('filament.admin.resources.leads.view', $record))
            ->poll('60s')
            ->columns([
                TextColumn::make('created_at')->label('Primită')->dateTime('d.m.Y H:i', 'Europe/Bucharest')->sortable()
                    ->description(fn (Lead $r) => $r->created_at->locale('ro')->diffForHumans()),
                TextColumn::make('type')->label('Tip')->badge()
                    ->formatStateUsing(fn ($state) => Lead::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'quote' => 'primary', 'configurator' => 'info', default => 'gray' }),
                TextColumn::make('reference')->label('Nr.')->searchable()->toggleable()->fontFamily('mono')->size('sm'),
                TextColumn::make('name')->label('Client')->weight('medium')->searchable(['name', 'email', 'phone', 'company', 'city', 'reference'])
                    ->description(fn (Lead $r) => $r->phone ?: $r->email),
                TextColumn::make('city')->label('Localitate')->placeholder('—')->toggleable(),
                TextColumn::make('products')->label('Produse')->placeholder('—')->toggleable()->wrap()->limit(60)
                    ->state(fn (Lead $r) => $r->type === 'configurator' ? trans_choice(':n element|:n elemente', count($r->items ?? []), ['n' => count($r->items ?? [])], 'ro') : $r->products)
                    ->formatStateUsing(fn ($state) => is_string($state) && ! in_array($state, \App\Models\Lead::PRODUCTS, true) ? $state : collect((array) $state)->map(fn ($k) => trans("forms.options.products.$k", [], 'ro'))->implode(', ')),
                TextColumn::make('files_count')->label('Fișiere')->state(fn (Lead $r) => $r->files->count() ?: null)->placeholder('—')
                    ->icon(fn ($state) => $state ? 'heroicon-o-paper-clip' : null)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Stare')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => LeadInfolist::statusColor($state)),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—')->toggleable(),
                TextColumn::make('locale')->label('Limba')->formatStateUsing(fn ($state) => strtoupper($state))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(Lead::STATUSES)->multiple(),
                SelectFilter::make('type')->label('Tip')->options(Lead::TYPES),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => User::pluck('name', 'id')),
                Filter::make('period')->label('Perioadă')->schema([
                    DatePicker::make('from')->label('De la'), DatePicker::make('until')->label('Până la'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([LeadActions::status(), LeadActions::note(), LeadActions::call(), LeadActions::whatsapp(), LeadActions::email()]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('export')->label('Exportă CSV')->icon('heroicon-o-arrow-down-tray')
                        ->action(fn (Collection $records) => self::csv($records)),
                    BulkAction::make('spam')->label('Marchează ca spam')->icon('heroicon-o-no-symbol')->color('gray')
                        ->requiresConfirmation()->authorize('update')
                        ->action(fn (Collection $records) => $records->each->setStatus('spam', auth()->user())),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->label('Șterge definitiv (GDPR)'),
                ]),
            ])
            ->emptyStateHeading('Nicio solicitare încă')
            ->emptyStateDescription('Mesajele din formularul de contact și cererile de ofertă apar aici imediat ce sunt trimise.');
    }

    protected static function csv(Collection $records): StreamedResponse
    {
        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8 BOM
            fputcsv($out, ['ID', 'Data', 'Tip', 'Stare', 'Nume', 'Telefon', 'E-mail', 'Companie', 'Localitate', 'Județ', 'Produse', 'Servicii', 'Tip proiect', 'Elemente', 'Mesaj', 'Responsabil', 'Sursă'], ';');
            foreach ($records as $l) {
                $o = fn ($g, $v) => collect((array) $v)->map(fn ($k) => trans("forms.options.$g.$k", [], 'ro'))->implode(', ');
                fputcsv($out, [$l->id, $l->created_at->timezone('Europe/Bucharest')->format('Y-m-d H:i'), $l->type, Lead::STATUSES[$l->status] ?? $l->status,
                    $l->name, $l->phone, $l->email, $l->company, $l->city, $l->county, $o('products', $l->products), $o('services', $l->services),
                    $l->project_type ? trans("forms.options.project_types.{$l->project_type}", [], 'ro') : '', $l->openings, $l->message,
                    $l->assignee?->name, $l->utm['utm_source'] ?? ''], ';');
            }
            fclose($out);
        }, 'solicitari-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
