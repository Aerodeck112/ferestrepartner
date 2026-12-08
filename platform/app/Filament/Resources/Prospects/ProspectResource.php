<?php

namespace App\Filament\Resources\Prospects;

use App\Filament\Crm\Crm;
use App\Filament\Crm\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Prospects\Pages\ListProspects;
use App\Filament\Resources\Prospects\Pages\ViewProspect;
use App\Filament\Resources\Prospects\RelationManagers\ChecksRelationManager;
use App\Filament\Resources\Prospects\RelationManagers\ProposalsRelationManager;
use App\Models\Prospect;
use App\Models\ProspectExclusion;
use App\Models\ProspectList;
use App\Support\Configurator;
use App\Support\ProspectExport;
use App\Support\Prospecting;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/** Partner Business Intelligence (brief §15): firms that could become partners, before they enter the CRM. */
class ProspectResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = Prospect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $modelLabel = 'firmă potențială';

    protected static ?string $pluralModelLabel = 'Firme potențiale';

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'prospectare/firme';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationBadge(): ?string
    {
        return (string) (Prospect::where('status', 'new')->count() ?: '') ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Denumire')->required()->maxLength(190),
            Select::make('category')->label('Categorie')->options(Prospecting::categories())->required()->native(false),
            Select::make('country')->label('Țara')->options(fn () => collect(Configurator::countries('ro'))->except('OTHER')->all())
                ->default('RO')->required()->native(false)->live(),
            TextInput::make('county')->label(fn (Get $get) => $get('country') === 'RO' ? 'Județ' : 'Regiune')->maxLength(64)
                ->datalist(fn (Get $get) => $get('country') === 'RO' ? array_keys(Prospecting::counties()) : []),
            TextInput::make('city')->label('Localitate')->maxLength(96),
            TextInput::make('address')->label('Adresă')->maxLength(255),
            TextInput::make('website')->label('Site')->maxLength(255)->rule('regex:/^(https?:\/\/)?[^\s\/]+\.[^\s]+$/i')
                ->validationMessages(['regex' => 'Scrie adresa site-ului, de exemplu firma.ro.']),
            TextInput::make('phone')->label('Telefon al firmei')->tel()->maxLength(40)->helperText('Centrala sau numărul comercial public, nu un număr personal.'),
            TextInput::make('email')->label('E-mail al firmei')->email()->maxLength(160)
                ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                    if (filled($value) && ! Prospecting::isRoleEmail($value)) {
                        $fail('Păstrăm doar adrese generale ale firmei (office@, contact@, vanzari@ …). Adresele unei persoane se adaugă la Contacte, după ce există o relație.');
                    }
                })
                ->helperText('Doar adrese generale: office@, contact@, vanzari@ …'),
            TextInput::make('cui')->label('CUI')->maxLength(16),
            TextInput::make('activity')->label('Domeniu de activitate')->maxLength(190),
            Select::make('size')->label('Dimensiune orientativă')->options(Prospecting::SIZES)->native(false),
            CheckboxList::make('project_types')->label('Tipuri de proiecte')->options(Prospecting::PROJECT_TYPES)->columns(2)->columnSpanFull(),
            Textarea::make('reason')->label('De ce ar putea fi partener')->rows(2)->maxLength(1000)->columnSpanFull(),
            Select::make('source')->label('Sursa informației')->native(false)->required()->default('manual')
                ->options(fn (?Prospect $record) => $record?->source === 'google_places' ? Prospecting::SOURCES : collect(Prospecting::SOURCES)->except('google_places')->all())
                ->disabled(fn (?Prospect $record) => $record?->source === 'google_places')->live(),
            TextInput::make('source_note')->label('Detalii sursă')->maxLength(190)->placeholder('ex.: Catalogul expozanților Construct Expo 2026')
                ->required(fn (Get $get) => in_array($get('source'), ['directory', 'csv'], true)),
            TextInput::make('source_url')->label('Link sursă')->url()->maxLength(500)->columnSpanFull(),
            Crm::teamSelect(),
            Textarea::make('notes')->label('Note interne')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Firma')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('category')->label('Categorie')->badge()->color('gray')->formatStateUsing(fn ($state, Prospect $r) => $r->categoryLabel()),
                TextEntry::make('place')->label('Unde')->state(fn (Prospect $r) => $r->place() ?: null)->placeholder('—'),
                TextEntry::make('address')->label('Adresă')->placeholder('—'),
                TextEntry::make('website')->label('Site')->placeholder('—')->url(fn ($state) => $state, shouldOpenInNewTab: true),
                TextEntry::make('phone')->label('Telefon al firmei')->placeholder('—')
                    ->url(fn (Prospect $r) => $r->phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $r->phone) : null),
                TextEntry::make('email')->label('E-mail al firmei')->placeholder('—'),
                TextEntry::make('cui')->label('CUI')->placeholder('—')->copyable()
                    ->helperText(fn (Prospect $r) => match ($r->registry_status) {
                        'active' => 'Activă la ANAF', 'inactive' => 'Inactivă la ANAF', 'not_found' => 'Negăsit la ANAF', default => null
                    }),
                TextEntry::make('activity')->label('Domeniu de activitate')->placeholder('—')
                    ->helperText(fn (Prospect $r) => $r->caen && ! str_contains((string) $r->activity, (string) $r->caen) ? 'CAEN '.$r->caen : null),
                TextEntry::make('size')->label('Dimensiune orientativă')->placeholder('Necunoscută')->formatStateUsing(fn ($state) => Prospecting::SIZES[$state] ?? $state),
                TextEntry::make('project_types')->label('Tipuri de proiecte')->badge()->color('gray')->placeholder('—')
                    ->formatStateUsing(fn ($state) => Prospecting::PROJECT_TYPES[$state] ?? $state),
                TextEntry::make('reason')->label('De ce ar putea fi partener')->placeholder('— (completați la editare)')->columnSpanFull(),
                TextEntry::make('notes')->label('Note interne')->placeholder('—')->columnSpanFull()
                    ->formatStateUsing(fn ($state) => new HtmlString(nl2br(e($state)))),
            ]),
            Section::make('Evaluare')->columnSpan(1)->schema([
                TextEntry::make('score')->label('Scor de oportunitate')->badge()->size('lg')
                    ->formatStateUsing(fn ($state, Prospect $r) => $state.' / 100 · '.(Prospecting::RELEVANCE[$r->relevance] ?? ''))
                    ->color(fn (Prospect $r) => self::relevanceColor($r->relevance))
                    ->helperText('Estimare după reguli fixe, nu o predicție. Se recalculează când se schimbă datele.'),
                TextEntry::make('score_reasons')->label('De unde vine scorul')
                    ->state(fn (Prospect $r) => new HtmlString('<ul class="fp-reasons">'.collect((array) $r->score_reasons)
                        ->map(fn ($x) => '<li><span>'.($x['points'] > 0 ? '+' : '').$x['points'].'</span> '.e($x['text']).'</li>')->implode('').'</ul>')),
                TextEntry::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => Prospecting::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state))
                    ->helperText(fn (Prospect $r) => $r->status === 'rejected' ? $r->rejected_reason : null),
                TextEntry::make('company.name')->label('Firmă în CRM')->placeholder('—')
                    ->url(fn (Prospect $r) => $r->company ? CompanyResource::getUrl('view', ['record' => $r->company]) : null),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
                TextEntry::make('lists.name')->label('Liste')->badge()->color('gray')->placeholder('—'),
            ]),
            Section::make('Sursă și verificare')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('source')->label('Sursa informației')->formatStateUsing(fn ($state) => Prospecting::SOURCES[$state] ?? $state)
                    ->helperText(fn (Prospect $r) => $r->source_note)
                    ->url(fn (Prospect $r) => $r->source_url, shouldOpenInNewTab: true),
                TextEntry::make('verified_at')->label('Data verificării')->dateTime('d.m.Y H:i', Crm::TZ)->placeholder('Neconfirmată încă')
                    ->helperText(fn (Prospect $r) => $r->verified_at ? 'de '.($r->verifier?->name ?? '—').' pe '.$r->verified_source : null),
                TextEntry::make('google_notice')->label('Date Google')->columnSpanFull()->color('warning')
                    ->visible(fn (Prospect $r) => $r->google_content)
                    ->state(fn (Prospect $r) => 'Denumirea, adresa, telefonul și site-ul vin din Google Places și nu au fost confirmate. Condițiile Google nu permit păstrarea lor: dacă nu le confirmați pe site-ul oficial al firmei sau la ANAF, se șterg automat pe '
                        .$r->google_expires_at?->timezone(Crm::TZ)->format('d.m.Y').'. Până atunci nu apar în exporturi.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['assignee']))
            ->defaultSort('score', 'desc')
            ->columns([
                TextColumn::make('name')->label('Firmă')->searchable(['name', 'cui', 'domain', 'city'])->sortable()->weight('medium')->wrap()
                    ->description(fn (Prospect $r) => $r->place() ?: null),
                TextColumn::make('category')->label('Categorie')->badge()->color('gray')->formatStateUsing(fn ($state, Prospect $r) => $r->categoryLabel()),
                TextColumn::make('score')->label('Scor')->sortable()->badge()->alignCenter()
                    ->color(fn (Prospect $r) => self::relevanceColor($r->relevance))
                    ->tooltip(fn (Prospect $r) => collect((array) $r->score_reasons)->map(fn ($x) => ($x['points'] > 0 ? '+' : '').$x['points'].' '.$x['text'])->implode("\n")),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => Prospecting::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state)),
                TextColumn::make('source')->label('Sursă')->formatStateUsing(fn ($state) => Prospecting::SOURCES[$state] ?? $state)->toggleable()
                    ->description(fn (Prospect $r) => $r->google_content ? 'neconfirmată · se șterge pe '.$r->google_expires_at?->timezone(Crm::TZ)->format('d.m') : null),
                TextColumn::make('verified_at')->label('Verificată')->date('d.m.Y', Crm::TZ)->placeholder('—')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('website')->label('Site')->placeholder('—')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (Prospect $r) => $r->domain ?: $r->website)->url(fn ($state) => $state, shouldOpenInNewTab: true),
                TextColumn::make('assignee.name')->label('Responsabil')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Adăugată')->date('d.m.Y', Crm::TZ)->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(Prospecting::STATUSES)->multiple()->default(['new', 'qualified']),
                SelectFilter::make('category')->label('Categorie')->options(Prospecting::categories())->multiple(),
                SelectFilter::make('relevance')->label('Relevanță')->options(Prospecting::RELEVANCE)->multiple(),
                SelectFilter::make('country')->label('Țara')->options(fn () => collect(Configurator::countries('ro'))->except('OTHER')->all())->multiple(),
                SelectFilter::make('county')->label('Județ')->options(fn () => array_combine($n = array_keys(Prospecting::counties()), $n))->multiple()->searchable(),
                Filter::make('city')->schema([TextInput::make('city')->label('Localitate')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['city'] ?? null, fn ($q, $v) => $q->where('city', 'like', '%'.$v.'%')))
                    ->indicateUsing(fn (array $data) => ($data['city'] ?? null) ? 'Localitate: '.$data['city'] : null),
                SelectFilter::make('size')->label('Dimensiune')->options(Prospecting::SIZES)->multiple(),
                SelectFilter::make('project_types')->label('Tipuri de proiecte')->options(Prospecting::PROJECT_TYPES)->multiple()
                    ->query(fn (Builder $query, array $data) => $query->when($data['values'] ?? [], fn ($q, $v) => $q->where(function ($w) use ($v) {
                        foreach ($v as $type) {
                            $w->orWhereJsonContains('project_types', $type);
                        }
                    }))),
                SelectFilter::make('source')->label('Sursă')->options(Prospecting::SOURCES)->multiple(),
                SelectFilter::make('lists')->label('Listă')->relationship('lists', 'name')->multiple()->preload(),
                TernaryFilter::make('confirmed')->label('Date confirmate')->trueLabel('Confirmate')->falseLabel('Neconfirmate')
                    ->queries(true: fn ($q) => $q->whereNotNull('verified_at'), false: fn ($q) => $q->whereNull('verified_at')),
                SelectFilter::make('assigned_to')->label('Responsabil')->options(fn () => LeadActions::team()),
            ])
            ->filtersFormColumns(3)
            ->recordUrl(fn (Prospect $r) => self::getUrl('view', ['record' => $r]))
            ->recordActions([ViewAction::make()->label('Fișă'), EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('list')->label('Adaugă într-o listă')->icon('heroicon-o-queue-list')
                        ->schema([
                            Select::make('list_id')->label('Listă existentă')->options(fn () => ProspectList::orderBy('name')->pluck('name', 'id'))->native(false),
                            TextInput::make('new_list')->label('sau listă nouă')->maxLength(120)->requiredWithout('list_id'),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $list = filled($data['new_list'] ?? null) ? ProspectList::create(['name' => $data['new_list'], 'created_by' => auth()->id()]) : ProspectList::findOrFail($data['list_id']);
                            self::addToList($records, $list);
                            Notification::make()->title($records->count().' firme adăugate în „'.$list->name.'”')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('qualify')->label('Marchează potrivite')->icon('heroicon-o-hand-thumb-up')->color('success')
                        ->action(function (Collection $records) {
                            $records->where('status', 'new')->each(fn (Prospect $p) => self::setStatus($p, 'qualified'));
                            Notification::make()->title('Marcate ca potrivite')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('reject')->label('Respinge')->icon('heroicon-o-hand-thumb-down')->color('danger')
                        ->schema([TextInput::make('reason')->label('Motiv')->required()->maxLength(190)])
                        ->action(function (Collection $records, array $data) {
                            $records->whereIn('status', ['new', 'qualified'])->each(fn (Prospect $p) => self::setStatus($p, 'rejected', $data['reason']));
                            Notification::make()->title('Firme respinse')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('export')->label('Exportă selecția (Excel)')->icon('heroicon-o-arrow-down-tray')
                        ->action(fn (Collection $records) => ProspectExport::download(Prospect::whereKey($records->modelKeys()))),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('Nicio firmă potențială')
            ->emptyStateDescription('Caută firme cu Google Places (după ce e salvată cheia), adaugă-le manual sau importă un fișier dintr-un director comercial.');
    }

    public static function addToList(\Illuminate\Support\Collection $records, ProspectList $list): void
    {
        foreach ($records as $p) {
            if (! $list->prospects()->whereKey($p->id)->exists()) {
                $list->prospects()->attach($p->id, ['added_by' => auth()->id(), 'created_at' => now()]);
                $p->log('list', 'Adăugată în lista „'.$list->name.'”.');
            }
        }
    }

    public static function setStatus(Prospect $p, string $status, ?string $reason = null): void
    {
        $p->forceFill(['status' => $status, 'rejected_reason' => $status === 'rejected' ? $reason : null])->save();
        if ($status === 'rejected' && $p->source === 'google_places' && $p->source_ref) {
            ProspectExclusion::firstOrCreate(['place_id' => $p->source_ref], ['reason' => $reason, 'user_id' => auth()->id()]);
        }
        if ($status !== 'rejected' && $p->source_ref) {
            ProspectExclusion::where('place_id', $p->source_ref)->delete();
        }
        $p->log('status', 'Stare: '.Prospecting::STATUSES[$status].($reason ? ' — '.$reason : '').'.', $status === 'rejected' ? 'warning' : 'info');
    }

    public static function relevanceColor(?string $r): string
    {
        return match ($r) {
            'high' => 'success', 'medium' => 'warning', default => 'gray'
        };
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'new' => 'info', 'qualified' => 'success', 'imported' => 'primary', default => 'gray'
        };
    }

    public static function getRelations(): array
    {
        return [ChecksRelationManager::class, ProposalsRelationManager::class, TasksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProspects::route('/'),
            'view' => ViewProspect::route('/{record}'),
        ];
    }
}
