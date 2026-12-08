<?php

namespace App\Filament\Pages;

use App\Models\UiTranslation;
use App\Support\Locales;
use App\Support\UiStrings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Interface texts per language (menus, buttons, form labels and errors, e-mails, configurator). The Romanian text is
 * the source; a language without a value shows the Romanian text, so missing texts are listed first.
 */
class UiTexts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Texte interfață';

    protected static ?string $slug = 'traduceri/texte-interfata';

    protected string $view = 'filament.pages.ui-texts';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('translations.manage') ?? false;
    }

    public function getBreadcrumbs(): array
    {
        return [Translations::getUrl() => 'Traduceri', 'Texte interfață'];
    }

    protected static function locales(): array
    {
        return Translations::targets()->mapWithKeys(fn ($l) => [$l->code => $l->native_name.($l->is_active ? '' : ' (inactivă)')])->all();
    }

    /** Any text of the chosen language (an action can target a row of another page of results). */
    protected function resolveTableRecord(?string $key): \Illuminate\Database\Eloquent\Model|array|null
    {
        $locale = $this->currentLocale();
        $row = $key === null ? null : (UiStrings::rows($locale)[$key] ?? null);

        return $row ? $row + ['locale' => $locale, \Filament\Support\ArrayRecord::getKeyName() => $key] : null;
    }

    protected function currentLocale(): string
    {
        $l = $this->tableFilters['locale']['value'] ?? null;

        return $l && isset(self::locales()[$l]) ? $l : array_key_first(self::locales());
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, array $filters, int $page, int $recordsPerPage) {
                $locale = $this->currentLocale();
                $state = $filters['state']['value'] ?? null;
                $rows = collect(UiStrings::rows($locale))
                    ->when($state === 'missing', fn ($c) => $c->filter(fn ($r) => blank($r['value'])))
                    ->when($state === 'edited', fn ($c) => $c->filter(fn ($r) => $r['override'] !== null))
                    ->when($filters['group']['value'] ?? null, fn ($c, $g) => $c->where('group', $g))
                    ->when(filled($search), fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['key'].' '.$r['source'].' '.$r['value']), mb_strtolower($search))))
                    ->sortBy(fn ($r) => (filled($r['value']) ? '1' : '0').$r['group'].$r['key'])
                    ->map(fn ($r) => $r + ['locale' => $locale]);

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
            })
            ->columns([
                TextColumn::make('source')->label('Text în română')->wrap()
                    ->description(fn (array $record) => UiStrings::GROUPS[$record['group']].' · '.$record['key']),
                TextColumn::make('value')->label('Traducere')->wrap()->placeholder('Lipsă — se afișează textul în română')
                    ->description(fn (array $record) => $record['override'] !== null ? 'modificat în admin' : null),
            ])
            ->filters([
                SelectFilter::make('locale')->label('Limba')->options(self::locales())->default(array_key_first(self::locales()))->selectablePlaceholder(false),
                SelectFilter::make('state')->label('Situație')->options(['missing' => 'Lipsă', 'edited' => 'Modificate în admin']),
                SelectFilter::make('group')->label('Zona')->options(UiStrings::GROUPS),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                Action::make('edit')->label('Traduce')->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(fn (array $record) => 'Text interfață — '.strtoupper($record['locale']))
                    ->fillForm(fn (array $record) => ['value' => $record['value']])
                    ->schema(fn (array $record) => [
                        TextEntry::make('src')->label('Text în română')->state($record['source']),
                        Textarea::make('value')->label('Traducere')->required()->rows(3)->autosize()->maxLength(2000)
                            ->helperText(str_contains($record['source'], ':') ? 'Păstrează cuvintele care încep cu „:” (ex. :field) — se înlocuiesc automat.' : null),
                    ])
                    ->action(function (array $record, array $data, Action $action) {
                        $value = trim($data['value']);
                        if ($lost = UiStrings::missingPlaceholders($record['source'], $value)) {
                            Notification::make()->title('Lipsesc: :'.implode(', :', $lost))->body('Aceste părți se completează automat pe site și trebuie păstrate.')->danger()->send();
                            $action->halt();
                        }
                        UiTranslation::updateOrCreate(
                            ['locale' => $record['locale'], 'group' => $record['group'], 'key' => $record['key']],
                            ['value' => $value, 'updated_by' => auth()->id()],
                        );
                        Notification::make()->title('Text salvat')->success()->send();
                    }),
                Action::make('reset')->label('Revino la textul inițial')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->requiresConfirmation()->visible(fn (array $record) => $record['override'] !== null)
                    ->action(fn (array $record) => UiTranslation::where(['locale' => $record['locale'], 'group' => $record['group'], 'key' => $record['key']])->first()?->delete()),
            ])
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->searchable()
            ->emptyStateHeading('Niciun text în această situație');
    }
}
