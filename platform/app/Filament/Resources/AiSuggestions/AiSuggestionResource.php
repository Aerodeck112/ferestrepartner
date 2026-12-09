<?php

namespace App\Filament\Resources\AiSuggestions;

use App\Filament\Resources\AiSuggestions\Pages\ListAiSuggestions;
use App\Filament\Resources\AiSuggestions\Pages\ViewAiSuggestion;
use App\Models\AiSuggestion;
use App\Models\Page;
use App\Support\Locales;
use App\Support\Translations;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * „Sugestii AI”: translations, local page drafts and descriptions for Google written with the AI provider. Nothing
 * here is on the site; a person reads each suggestion, corrects it in the review form and applies it, or rejects it.
 */
class AiSuggestionResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = AiSuggestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $modelLabel = 'sugestie AI';

    protected static ?string $pluralModelLabel = 'Sugestii AI';

    protected static string|\UnitEnum|null $navigationGroup = 'Conținut';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'sugestii-ai';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('kind', AiSuggestion::kindsFor(auth()->user()) ?: ['-'])->with(['subject.translations', 'author']);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = AiSuggestion::where('status', 'pending')->whereIn('kind', AiSuggestion::kindsFor(auth()->user()) ?: ['-'])->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'De verificat';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Propunere')->columnSpan(2)->schema([
                TextEntry::make('queued')->hiddenLabel()->visible(fn (AiSuggestion $r) => $r->status === 'queued')
                    ->state(new HtmlString('<div wire:poll.4s="refreshSuggestion">Textul se generează. Pagina se actualizează singură; poate dura un minut.</div>')),
                TextEntry::make('error')->hiddenLabel()->color('danger')->visible(fn (AiSuggestion $r) => $r->status === 'failed'),
                TextEntry::make('flags')->hiddenLabel()->color('warning')->visible(fn (AiSuggestion $r) => (bool) $r->flags && $r->status === 'pending')
                    ->state(fn (AiSuggestion $r) => new HtmlString('<strong>De verificat înainte de aplicare:</strong><ul class="fp-reasons">'
                        .collect($r->flags)->map(fn ($f) => '<li>'.e($f).'</li>')->implode('').'</ul>')),
                TextEntry::make('proposal')->hiddenLabel()->visible(fn (AiSuggestion $r) => filled($r->proposed))
                    ->state(fn (AiSuggestion $r) => self::comparison($r)),
            ]),
            Section::make('Detalii')->columnSpan(1)->schema([
                TextEntry::make('kind')->label('Tip')->formatStateUsing(fn ($state) => AiSuggestion::KINDS[$state] ?? $state),
                TextEntry::make('page')->label('Pagina')->state(fn (AiSuggestion $r) => $r->subjectTitle())->url(fn (AiSuggestion $r) => $r->subjectUrl()),
                TextEntry::make('locale')->label('Limba')->state(fn (AiSuggestion $r) => $r->languageName()),
                TextEntry::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => AiSuggestion::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => AiSuggestion::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('author.name')->label('Cerută de')->placeholder('—'),
                TextEntry::make('created_at')->label('Generată')->since()->dateTimeTooltip('d.m.Y H:i'),
                TextEntry::make('reviewer.name')->label('Verificată de')->visible(fn (AiSuggestion $r) => (bool) $r->reviewed_by)
                    ->helperText(fn (AiSuggestion $r) => $r->reviewed_at?->format('d.m.Y H:i')),
                TextEntry::make('rules')->hiddenLabel()->color('gray')
                    ->state('Textul a fost scris de un model AI din conținutul aprobat al site-ului. Nu apare pe site până nu îl aplici; după aplicare îl poți corecta în pagină, ca pe orice text.'),
            ]),
        ]);
    }

    /** Side-by-side view of what is on the page now and what the AI proposes. */
    public static function comparison(AiSuggestion $r): HtmlString
    {
        $p = (array) $r->proposed;
        $cur = (array) $r->current;
        $cell = fn ($v) => '<td>'.(filled($v) ? nl2br(e(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v)) : '<span class="fp-muted">—</span>').'</td>';

        if ($r->kind === 'translation') {
            $ro = $r->subject instanceof Page ? Translations::texts($r->subject->translation(Locales::default())) : [];
            $withCurrent = array_filter($cur) !== []; // no column of dashes for a page that is not translated yet
            $rows = collect($p)->map(fn ($v, $k) => '<tr><th>'.e(self::fieldLabel($k)).'</th>'.$cell($ro[$k] ?? '').($withCurrent ? $cell($cur[$k] ?? '') : '').$cell($v).'</tr>')->implode('');

            return new HtmlString('<div class="fp-compare-wrap"><table class="fp-compare"><thead><tr><th>Text</th><th>Română</th>'
                .($withCurrent ? '<th>Traducerea actuală</th>' : '').'<th>Propunere AI</th></tr></thead><tbody>'.$rows.'</tbody></table></div>');
        }
        if ($r->kind === 'meta') {
            return new HtmlString('<table class="fp-compare"><thead><tr><th></th><th>Acum</th><th>Propunere AI</th></tr></thead><tbody><tr><th>Descriere Google</th>'
                .$cell($cur['meta_description'] ?? '').$cell($p['meta_description'] ?? '').'</tr></tbody></table>'
                .'<p class="fp-muted">'.mb_strlen((string) ($p['meta_description'] ?? '')).' caractere</p>');
        }

        $html = '';
        $html .= '<h4>Introducere</h4><p>'.nl2br(e($p['intro'] ?? '')).'</p>';
        foreach ((array) ($p['sections'] ?? []) as $s) {
            $html .= '<h4>'.e($s['heading'] ?? '').'</h4><p>'.nl2br(e($s['text'] ?? '')).'</p>';
        }
        $html .= '<h4>Deplasare și montaj</h4><p>'.(filled($p['travel_info'] ?? null) ? nl2br(e($p['travel_info'])) : '<span class="fp-muted">— de scris de echipă —</span>').'</p>';
        if ($p['faq'] ?? []) {
            $html .= '<h4>Întrebări frecvente</h4><dl>'.collect($p['faq'])->map(fn ($f) => '<dt>'.e($f['q']).'</dt><dd>'.nl2br(e($f['a'])).'</dd>')->implode('').'</dl>';
        }
        $html .= '<h4>Google</h4><p><strong>'.e($p['meta_title'] ?? '').'</strong><br>'.e($p['meta_description'] ?? '').'</p>';
        if ($p['editor_notes'] ?? []) {
            $html .= '<h4>Ce trebuie să completeze editorul</h4><ul class="fp-reasons">'.collect($p['editor_notes'])->map(fn ($n) => '<li>'.e($n).'</li>')->implode('').'</ul>';
        }
        if ($cur) {
            $html .= '<p class="fp-muted">Pagina are acum '.($cur['words'] ?? 0).' cuvinte proprii.</p>';
        }

        return new HtmlString('<div class="fp-draft">'.$html.'</div>');
    }

    public static function fieldLabel(string $key): string
    {
        $base = ['title' => 'Titlu', 'meta_title' => 'Titlu Google', 'meta_description' => 'Descriere Google', 'excerpt' => 'Rezumat'];
        if (isset($base[$key])) {
            return $base[$key];
        }
        $p = explode('.', $key); // blocks.3.text, blocks.5.items.2(.q)

        return 'Bloc '.((int) ($p[1] ?? 0) + 1).match (true) {
            ($p[2] ?? '') === 'items' => ' · '.((int) ($p[3] ?? 0) + 1).(isset($p[4]) ? ($p[4] === 'q' ? ' întrebare' : ' răspuns') : ''),
            ($p[2] ?? '') === 'alt' => ' · imagine',
            default => '',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('page')->label('Pagina')->wrap()->state(fn (AiSuggestion $r) => $r->subjectTitle())
                    ->description(fn (AiSuggestion $r) => AiSuggestion::KINDS[$r->kind] ?? $r->kind),
                TextColumn::make('locale')->label('Limba')->formatStateUsing(fn ($state) => strtoupper($state)),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => AiSuggestion::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => AiSuggestion::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('flags')->label('De verificat')->alignCenter()
                    ->state(fn (AiSuggestion $r) => $r->status === 'pending' ? count((array) $r->flags) : null)->placeholder('—')
                    ->badge()->color(fn ($state) => $state ? 'warning' : 'success'),
                TextColumn::make('author.name')->label('Cerută de')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('Generată')->since()->dateTimeTooltip('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll(fn () => AiSuggestion::where('status', 'queued')->exists() ? '5s' : null)
            ->filters([
                SelectFilter::make('status')->label('Stare')->multiple()->options(AiSuggestion::STATUSES)->default(['queued', 'pending', 'failed']),
                SelectFilter::make('kind')->label('Tip')->options(fn () => array_intersect_key(AiSuggestion::KINDS, array_flip(AiSuggestion::kindsFor(auth()->user())))),
                SelectFilter::make('locale')->label('Limba')->options(fn () => Locales::all()->pluck('native_name', 'code')->all()),
            ])
            ->toolbarActions([DeleteBulkAction::make()->label('Șterge')])
            ->emptyStateHeading('Nicio sugestie de verificat')
            ->emptyStateDescription('Cere o traducere din „Traduceri”, o ciornă din „Pagini locale” sau o descriere Google din editorul paginii. Rezultatul apare aici, pentru verificare.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiSuggestions::route('/'),
            'view' => ViewAiSuggestion::route('/{record}'),
        ];
    }
}
