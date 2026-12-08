<?php

namespace App\Filament\Resources\ProspectProposals;

use App\Filament\Crm\Crm;
use App\Filament\Resources\ProspectProposals\Pages\ListProspectProposals;
use App\Filament\Resources\ProspectProposals\Pages\ViewProspectProposal;
use App\Filament\Resources\Prospects\ProspectResource;
use App\Models\ProspectProposal;
use App\Services\Prospecting\ProposalWriter;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Collaboration proposals: drafted by the team (optionally with AI), approved by an administrator, sent by hand. */
class ProspectProposalResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = ProspectProposal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'propunere';

    protected static ?string $pluralModelLabel = 'Propuneri de colaborare';

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'prospectare/propuneri';

    public static function getNavigationBadge(): ?string
    {
        return auth()->user()?->can('prospecting.approve') ? ((string) (ProspectProposal::where('status', 'pending')->count() ?: '') ?: null) : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Așteaptă aprobarea ta';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('subject')->label('Subiect')->required()->maxLength(190),
            Textarea::make('body')->label('Text')->required()->rows(16)->maxLength(6000)
                ->helperText('Orice modificare a unei propuneri trimise la aprobare o readuce la stadiul de ciornă.'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Text')->columnSpan(2)->schema([
                TextEntry::make('flags')->hiddenLabel()->color('warning')->visible(fn (ProspectProposal $r) => (bool) $r->flags)
                    ->state(fn (ProspectProposal $r) => new HtmlString('<strong>De verificat înainte de aprobare:</strong><ul class="fp-reasons">'
                        .collect($r->flags)->map(fn ($f) => '<li>'.e($f).'</li>')->implode('').'</ul>')),
                TextEntry::make('subject')->label('Subiect')->weight('medium'),
                TextEntry::make('body')->label('Text')->state(fn (ProspectProposal $r) => new HtmlString('<div class="fp-proposal">'.nl2br(e($r->body)).'</div>')),
            ]),
            Section::make('Aprobare')->columnSpan(1)->schema([
                TextEntry::make('prospect.name')->label('Pentru')->url(fn (ProspectProposal $r) => ProspectResource::getUrl('view', ['record' => $r->prospect]))
                    ->helperText(fn (ProspectProposal $r) => $r->prospect->email ? 'E-mail firmă: '.$r->prospect->email : 'Firma nu are e-mail general trecut.'),
                TextEntry::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => ProspectProposal::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state)),
                TextEntry::make('locale')->label('Limba')->formatStateUsing(fn ($state) => ProposalWriter::LOCALES[$state] ?? $state),
                TextEntry::make('ai_assisted')->label('Ciornă')->formatStateUsing(fn ($state) => $state ? 'Scrisă cu asistentul AI, apoi revizuită' : 'Scrisă de echipă'),
                TextEntry::make('author.name')->label('Autor')->placeholder('—')
                    ->helperText(fn (ProspectProposal $r) => $r->created_at->timezone(Crm::TZ)->format('d.m.Y H:i')),
                TextEntry::make('approver.name')->label('Aprobată de')->placeholder('—')->visible(fn (ProspectProposal $r) => in_array($r->status, ['approved', 'sent'], true))
                    ->helperText(fn (ProspectProposal $r) => $r->approved_at?->timezone(Crm::TZ)->format('d.m.Y H:i')),
                TextEntry::make('review_note')->label('Nota aprobatorului')->placeholder('—'),
                TextEntry::make('sender.name')->label('Trimisă de')->visible(fn (ProspectProposal $r) => $r->status === 'sent')
                    ->helperText(fn (ProspectProposal $r) => $r->sent_at?->timezone(Crm::TZ)->format('d.m.Y H:i')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['prospect', 'author']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('prospect.name')->label('Pentru')->searchable()->weight('medium')->wrap(),
                TextColumn::make('subject')->label('Subiect')->searchable()->wrap()->limit(80),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => ProspectProposal::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state)),
                TextColumn::make('flags')->label('De verificat')->state(fn (ProspectProposal $r) => count((array) $r->flags) ?: null)->placeholder('—')->color('warning')->alignCenter(),
                IconColumn::make('ai_assisted')->label('AI')->boolean()->alignCenter(),
                TextColumn::make('author.name')->label('Autor')->placeholder('—'),
                TextColumn::make('updated_at')->label('Modificată')->dateTime('d.m.Y H:i', Crm::TZ)->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(ProspectProposal::STATUSES)->multiple()])
            ->recordUrl(fn (ProspectProposal $r) => self::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nicio propunere')
            ->emptyStateDescription('Propunerile se pregătesc din fișa unei firme potențiale (butonul „Propunere”).');
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'pending' => 'warning', 'approved' => 'success', 'sent' => 'primary', 'rejected' => 'danger', default => 'gray'
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProspectProposals::route('/'),
            'view' => ViewProspectProposal::route('/{record}'),
        ];
    }
}
