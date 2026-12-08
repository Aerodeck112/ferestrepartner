<?php

namespace App\Filament\Pages;

use App\Filament\Resources\GeoPages\GeoPageResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\SitePages\PageResource;
use App\Jobs\RunSeoInspection;
use App\Models\SeoAudit;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * SEO Inspector (brief §18): the result of the nightly analysis of every public page, with what to fix and where.
 * The score is an internal checklist — not Lighthouse, not a position in Google.
 */
class SeoInspector extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'SEO';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'SEO Inspector';

    protected static ?string $title = 'SEO Inspector';

    protected static ?string $slug = 'seo-inspector';

    protected string $view = 'filament.pages.seo-inspector';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.manage') ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Fiecare pagină publică e citită ca de un motor de căutare, în fiecare noapte. Scorul e o listă internă de verificări (100 = nimic de corectat aici) — nu e scorul Lighthouse și nu spune nimic despre poziția în Google.';
    }

    public function getStats(): array
    {
        $a = SeoAudit::query();
        $issueCount = fn (string $code) => SeoAudit::where('issues', 'like', '%"code":"'.$code.'"%')->count();
        $imagesNoAlt = [];
        $broken = 0;
        foreach (SeoAudit::where('issues', 'like', '%"images_alt%')->orWhere('issues', 'like', '%"links_broken"%')->get(['issues']) as $row) {
            foreach ($row->issues as $i) {
                if (in_array($i['code'], ['images_alt', 'images_alt_filename'], true)) {
                    foreach ($i['detail'] as $d) {
                        $imagesNoAlt[preg_replace('/-\d+(\.\w+)$|(\.\w+)$/', '', explode(' — ', $d)[0])] = true; // one image, many sizes and pages
                    }
                }
                if ($i['code'] === 'links_broken' && $i['level'] === 'critical') {
                    $broken += count($i['detail']);
                }
            }
        }

        return [
            'pages' => (clone $a)->count(),
            'score' => (int) round((clone $a)->avg('score') ?? 0),
            'critical_pages' => (clone $a)->where('critical', '>', 0)->count(),
            'no_title' => $issueCount('title_missing'),
            'no_description' => $issueCount('description_missing'),
            'images' => count($imagesNoAlt),
            'broken' => $broken,
            'duplicates' => $issueCount('duplicate_content') + $issueCount('title_duplicate'),
            'checked_at' => (clone $a)->max('checked_at'),
            'running' => Cache::get('fp.seo.running'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('Analizează acum')->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()->modalHeading('Analizează tot site-ul')
                ->modalDescription('Analiza rulează în fundal (câteva minute; linkurile către alte site-uri se verifică o dată la 7 zile). Rezultatele apar aici când se termină.')
                ->action(function () {
                    RunSeoInspection::dispatch();
                    Notification::make()->success()->title('Analiza a pornit')->body('Reîncarcă pagina peste câteva minute.')->send();
                }),
        ];
    }

    public static function editUrl(SeoAudit $a): ?string
    {
        return match ($a->subject_type) {
            'page' => $a->subject_id ? PageResource::getUrl('edit', ['record' => $a->subject_id]) : null,
            'project' => $a->subject_id ? ProjectResource::getUrl('edit', ['record' => $a->subject_id]) : null,
            'geo_page' => $a->subject_id ? GeoPageResource::getUrl('edit', ['record' => $a->subject_id]) : null,
            default => null,
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SeoAudit::query())
            ->defaultSort('score')
            ->columns([
                TextColumn::make('label')->label('Pagina')->searchable(['label', 'url', 'title'])->wrap()->weight('medium')
                    ->description(fn (SeoAudit $r) => parse_url($r->url, PHP_URL_PATH)),
                TextColumn::make('locale')->label('Limba')->badge()->color('gray')->formatStateUsing(fn ($state) => strtoupper($state)),
                TextColumn::make('score')->label('Scor intern')->sortable()->badge()->alignCenter()
                    ->color(fn (int $state) => $state >= 90 ? 'success' : ($state >= 70 ? 'warning' : 'danger')),
                TextColumn::make('problems')->label('Probleme')
                    ->state(fn (SeoAudit $r) => collect(['critice' => $r->critical, 'importante' => $r->warnings, 'recomandări' => $r->notices,
                        'sugestii' => count($r->issuesOf('info'))])->filter()->map(fn ($n, $k) => "$n $k")->implode(' · ') ?: 'niciuna'),
                TextColumn::make('codes')->label('Ce e de făcut')->badge()->wrap()
                    ->state(fn (SeoAudit $r) => collect($r->issues)->sortBy(fn ($i) => array_search($i['level'], ['critical', 'warning', 'notice', 'info']))
                        ->map(fn ($i) => SeoAudit::CODES[$i['code']] ?? $i['code'])->unique()->take(4)->values()->all())
                    ->color(fn (string $state, SeoAudit $record) => match (collect($record->issues)->first(fn ($i) => (SeoAudit::CODES[$i['code']] ?? $i['code']) === $state)['level'] ?? null) {
                        'critical' => 'danger', 'warning' => 'warning', default => 'gray'
                    }),
                TextColumn::make('inbound')->label('Linkuri interne')->alignEnd()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('words')->label('Cuvinte')->alignEnd()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('locale')->label('Limba')->options(fn () => Locales::active()->mapWithKeys(fn ($l) => [$l->code => $l->native_name])->all()),
                SelectFilter::make('issue')->label('Problemă')->options(SeoAudit::CODES)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $code) => $q->where('issues', 'like', '%"code":"'.$code.'"%'))),
                SelectFilter::make('subject_type')->label('Tip')->options(['page' => 'Pagini', 'project' => 'Lucrări', 'geo_page' => 'Pagini locale', 'system' => 'Alte pagini']),
                Filter::make('critical')->label('Doar cu probleme critice')->query(fn (Builder $query) => $query->where('critical', '>', 0)),
            ])
            ->recordAction('details')
            ->recordActions([
                Action::make('details')->label('Detalii')->icon(Heroicon::OutlinedListBullet)
                    ->modalHeading(fn (SeoAudit $record) => $record->label)
                    ->modalDescription(fn (SeoAudit $record) => $record->url)
                    ->modalContent(fn (SeoAudit $record) => view('filament.pages.seo-inspector-detail', ['audit' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Închide')->modalWidth('3xl')
                    ->extraModalFooterActions(fn (SeoAudit $record) => array_filter([
                        ($u = self::editUrl($record)) ? Action::make('edit')->label('Corectează în editor')->url($u)->icon(Heroicon::OutlinedPencilSquare) : null,
                        Action::make('open')->label('Deschide pe site')->url($record->url, shouldOpenInNewTab: true)->color('gray')->icon(Heroicon::OutlinedArrowTopRightOnSquare),
                    ])),
                Action::make('edit')->label('Editează')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->url(fn (SeoAudit $record) => self::editUrl($record))->visible(fn (SeoAudit $record) => self::editUrl($record) !== null),
            ])
            ->emptyStateHeading('Încă nu există o analiză')
            ->emptyStateDescription('Apasă „Analizează acum” sau așteaptă analiza de noapte (04:40).');
    }
}
