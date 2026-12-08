<?php

namespace App\Filament\Resources\TranslationTerms;

use App\Filament\Pages\Translations;
use App\Filament\Resources\TranslationTerms\Pages\ManageTranslationTerms;
use App\Models\TranslationTerm;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Technical dictionary (brief §16: „Nu traduce mecanic terminologia tehnică”). The term used by the joinery trade in
 * each country; brands and system names are marked „nu se traduce”. Shown in the page editor next to each translation;
 * approved terms are checked in the Translation Manager.
 */
class TranslationTermResource extends Resource
{
    protected static ?string $model = TranslationTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'termen';

    protected static ?string $pluralModelLabel = 'Dicționar tehnic';

    protected static ?string $slug = 'traduceri/dictionar';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('translations.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $langs = Translations::targets();

        return $schema->columns(2)->components([
            TextInput::make('term')->label('Termen în română')->required()->maxLength(160)->unique(ignoreRecord: true)
                ->helperText('Forma folosită pe site, ex. „uși culisante”.'),
            Select::make('status')->label('Stare')->options(TranslationTerm::STATUSES)->default('proposed')->required()->native(false)
                ->helperText('Doar termenii aprobați se verifică automat în traduceri.'),
            Toggle::make('do_not_translate')->label('Nu se traduce (marcă, denumire de sistem)')->live()->columnSpanFull(),
            Grid::make(3)->columnSpanFull()->hidden(fn (Get $get) => $get('do_not_translate'))->schema(
                $langs->map(fn ($l) => TextInput::make('translations.'.$l->code)->label($l->native_name)->maxLength(160))->all()
            ),
            Textarea::make('notes')->label('Observații pentru traducători')->rows(2)->columnSpanFull()
                ->helperText('Variante acceptate se scriu în câmpul limbii separate prin „|”, ex. „sliding door|sliding doors”.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $langs = Translations::targets()->where('is_active', true);
        $cols = [
            TextColumn::make('term')->label('Română')->searchable()->sortable()->weight('medium')
                ->description(fn (TranslationTerm $record) => $record->do_not_translate ? 'nu se traduce' : null),
        ];
        foreach ($langs as $l) {
            $cols[] = TextColumn::make('translations.'.$l->code)->label(strtoupper($l->code))->placeholder('—')
                ->state(fn (TranslationTerm $record) => $record->do_not_translate ? '=' : ($record->translations[$l->code] ?? null))->wrap();
        }
        $cols[] = TextColumn::make('status')->label('Stare')->badge()
            ->formatStateUsing(fn ($state) => TranslationTerm::STATUSES[$state] ?? $state)
            ->color(fn ($state) => $state === 'approved' ? 'success' : 'warning');

        return $table->defaultSort('term')->columns($cols)
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(TranslationTerm::STATUSES),
                TernaryFilter::make('do_not_translate')->label('Nu se traduce'),
            ])
            ->recordActions([EditAction::make()->label('Editează'), DeleteAction::make()->label('Șterge')])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('approve')->label('Aprobă')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->action(fn (Collection $records) => $records->each->update(['status' => 'approved']))->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTranslationTerms::route('/')];
    }
}
