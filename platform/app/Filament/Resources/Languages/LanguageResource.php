<?php

namespace App\Filament\Resources\Languages;

use App\Filament\Resources\Languages\Pages\ManageLanguages;
use App\Models\Language;
use App\Models\PageTranslation;
use App\Services\PageSaver;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

/**
 * Site languages (brief §16: any language can be added later). A language appears on the site, in the language
 * selector, hreflang and the sitemap only when active; it can be activated once its home page is translated.
 * The URL prefix of an existing language is fixed (changing it would move every indexed URL).
 */
class LanguageResource extends Resource
{
    protected static ?string $model = Language::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?string $navigationLabel = 'Limbi';

    protected static ?string $modelLabel = 'limbă';

    protected static ?string $pluralModelLabel = 'Limbi';

    protected static ?string $slug = 'limbi';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function canDelete($record): bool
    {
        return false; // translations stay stored; a language is deactivated instead
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label('Cod (ISO 639-1)')->required()->maxLength(8)
                ->rule('regex:/^[a-z]{2,3}$/')->validationMessages(['regex' => 'Două sau trei litere mici, ex. de, pl, sk.'])
                ->unique(ignoreRecord: true)->disabledOn('edit'),
            TextInput::make('native_name')->label('Nume în limba respectivă')->required()->maxLength(60)->placeholder('Deutsch'),
            TextInput::make('name')->label('Nume în engleză')->required()->maxLength(60)->placeholder('German'),
            TextInput::make('hreflang')->label('Cod hreflang')->required()->maxLength(16)
                ->rule('regex:/^[a-z]{2,3}(-[A-Z]{2})?$/')->validationMessages(['regex' => 'Ex. de sau de-DE.'])
                ->helperText('Limbă sau limbă-țară (ex. de-DE). Folosit în hreflang și în atributul lang.'),
            TextInput::make('url_prefix')->label('Director în adresă')->maxLength(16)->prefix(url('/').'/')
                ->rule('regex:/^[a-z]{2,3}(-[a-z]{2})?$/')
                ->rule(fn (?Language $record) => Rule::unique('languages', 'url_prefix')->ignore($record?->id))
                ->rule(fn () => function ($attr, $value, $fail) {
                    if ($value && PageTranslation::where('locale', Locales::default())->where(fn ($q) => $q->where('path', $value)->orWhere('path', 'like', $value.'/%'))->exists()) {
                        $fail('Există deja o pagină în română cu această adresă.');
                    }
                })
                ->helperText('Nu se mai poate schimba după creare, ca adresele indexate să rămână valabile.')
                ->required(fn (?Language $record) => ! $record?->is_default)
                ->disabledOn('edit'),
            TextInput::make('sort')->label('Ordine în selector')->numeric()->default(fn () => (Language::max('sort') ?? 0) + 1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('native_name')->label('Limba')->description(fn (Language $record) => $record->name),
                TextColumn::make('code')->label('Cod')->formatStateUsing(fn ($state) => strtoupper($state)),
                TextColumn::make('url_prefix')->label('Adresă')->formatStateUsing(fn ($state) => '/'.$state.'/')->placeholder('/ (implicită)'),
                TextColumn::make('hreflang')->label('hreflang'),
                TextColumn::make('pages')->label('Pagini publicabile')->state(fn (Language $record) => $record->publicPages()),
                IconColumn::make('is_active')->label('Pe site')->boolean(),
                TextColumn::make('default_badge')->label('')->badge()->color('primary')
                    ->state(fn (Language $record) => $record->is_default ? 'Limba principală' : null),
            ])
            ->recordActions([
                Action::make('activate')->label('Activează')->icon(Heroicon::OutlinedEye)->color('success')
                    ->visible(fn (Language $record) => ! $record->is_active)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Language $record) => 'Versiunea '.$record->native_name.' apare în selectorul de limbă, în hreflang și în sitemap, cu cele '.$record->publicPages().' pagini publicabile. Paginile fără traducere nu există în această limbă.')
                    ->action(function (Language $record, Action $action) {
                        if ($problems = $record->activationProblems()) {
                            Notification::make()->title('Limba nu poate fi activată încă')->body(ucfirst(implode('; ', $problems)).'. Vezi Conținut › Traduceri.')->danger()->send();
                            $action->halt();
                        }
                        $record->update(['is_active' => true]);
                        PageSaver::flushCaches();
                        Notification::make()->title($record->native_name.' este acum pe site')->success()->send();
                    }),
                Action::make('deactivate')->label('Dezactivează')->icon(Heroicon::OutlinedEyeSlash)->color('danger')
                    ->visible(fn (Language $record) => $record->is_active && ! $record->is_default)
                    ->requiresConfirmation()
                    ->modalDescription('Adresele în această limbă vor răspunde 404 și dispar din sitemap. Traducerile rămân salvate și pot fi republicate oricând. Dacă paginile sunt indexate în Google, preferă să le lași active.')
                    ->action(function (Language $record) {
                        $record->update(['is_active' => false]);
                        PageSaver::flushCaches();
                    }),
                EditAction::make()->label('Editează'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLanguages::route('/')];
    }
}
