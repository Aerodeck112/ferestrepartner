<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Models\Lead;
use App\Models\User;
use App\Support\LeadExport;
use App\Support\LeadScore;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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
                    ->color(fn ($state) => match ($state) {
                        'quote' => 'primary', 'configurator' => 'info', default => 'gray'
                    }),
                TextColumn::make('reference')->label('Nr.')->searchable()->toggleable()->fontFamily('mono')->size('sm'),
                TextColumn::make('name')->label('Client')->weight('medium')->searchable(['name', 'email', 'phone', 'company', 'city', 'reference'])
                    ->description(fn (Lead $r) => $r->phone ?: $r->email),
                TextColumn::make('city')->label('Localitate')->placeholder('—')->toggleable(),
                TextColumn::make('products')->label('Produse')->placeholder('—')->toggleable()->wrap()->limit(60)
                    ->state(fn (Lead $r) => $r->type === 'configurator' ? trans_choice(':n element|:n elemente', count($r->items ?? []), ['n' => count($r->items ?? [])], 'ro') : $r->products)
                    ->formatStateUsing(fn ($state) => is_string($state) && ! in_array($state, Lead::PRODUCTS, true) ? $state : collect((array) $state)->map(fn ($k) => trans("forms.options.products.$k", [], 'ro'))->implode(', ')),
                TextColumn::make('files_count')->label('Fișiere')->state(fn (Lead $r) => $r->files->count() ?: null)->placeholder('—')
                    ->icon(fn ($state) => $state ? 'heroicon-o-paper-clip' : null)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Etapă')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => LeadInfolist::statusColor($state)),
                TextColumn::make('priority')->label('Prioritate')->badge()->sortable()->toggleable()
                    ->formatStateUsing(fn ($state) => Lead::PRIORITIES[$state] ?? $state)->color(fn ($state) => LeadInfolist::priorityColor($state)),
                TextColumn::make('score')->label('Scor')->sortable()->badge()->toggleable()
                    ->color(fn ($state) => LeadScore::color($state))
                    ->tooltip(fn (Lead $r) => collect($r->score_reasons ?? [])->map(fn ($x) => '+'.$x[0].' '.$x[1])->implode("\n")),
                TextColumn::make('tags')->label('Etichete')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('estimated_value')->label('Valoare')->money('RON', locale: 'ro')->sortable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—')->toggleable(),
                TextColumn::make('locale')->label('Limba')->formatStateUsing(fn ($state) => strtoupper($state))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Etapă')->options(Lead::STATUSES)->multiple(),
                Filter::make('open')->label('Doar în lucru (fără finalizate, pierdute, spam)')->toggle()
                    ->query(fn (Builder $query) => $query->whereIn('status', Lead::OPEN)),
                SelectFilter::make('priority')->label('Prioritate')->options(Lead::PRIORITIES)->multiple(),
                SelectFilter::make('tags')->label('Etichetă')->options(fn () => array_combine(Lead::allTags(), Lead::allTags()) ?: [])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $t) => $q->whereJsonContains('tags', $t))),
                SelectFilter::make('client_type')->label('Cine solicită')
                    ->options(collect(config('configurator.client_types'))->mapWithKeys(fn ($k) => [$k => trans("configurator.options.client_types.$k", [], 'ro')])->all()),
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
                ActionGroup::make([LeadActions::status(), Crm::logAction(), LeadActions::note(), LeadActions::task(), LeadActions::triage(), LeadActions::call(), LeadActions::whatsapp(), LeadActions::email(),
                    LeadActions::spam(), LeadActions::notSpam(), DeleteAction::make()->label('Șterge')]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('export')->label('Exportă selecția (Excel)')->icon('heroicon-o-arrow-down-tray')
                        ->action(fn (Collection $records) => LeadExport::download(Lead::whereKey($records->modelKeys()))),
                    BulkAction::make('assign')->label('Alocă')->icon('heroicon-o-user')->authorize('update')
                        ->schema([Select::make('assigned_to')->label('Responsabil')->options(fn () => LeadActions::team())->required()->native(false)])
                        ->action(function (Collection $records, array $data) {
                            foreach ($records as $r) {
                                $r->update(['assigned_to' => $data['assigned_to']]);
                                LeadActions::notifyAssignee($r);
                            }
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('spam')->label('Marchează ca spam')->icon('heroicon-o-no-symbol')->color('gray')
                        ->requiresConfirmation()->authorize('update')
                        ->action(fn (Collection $records) => $records->each->setStatus('spam', auth()->user()))->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()->label('Șterge selecția'),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->label('Șterge definitiv (GDPR)'),
                ]),
            ])
            ->emptyStateHeading('Nicio solicitare încă')
            ->emptyStateDescription('Mesajele din formularul de contact și cererile de ofertă apar aici imediat ce sunt trimise.');
    }
}
