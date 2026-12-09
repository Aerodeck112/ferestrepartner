<?php

namespace App\Filament\Resources\GeoPages\Pages;

use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Filament\Resources\GeoPages\GeoPageResource;
use App\Models\Language;
use App\Services\Ai\ContentWriter;
use App\Services\GeoPageSaver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditGeoPage extends EditRecord
{
    protected static string $resource = GeoPageResource::class;

    public function getTitle(): string
    {
        return $this->record->translation(Locales::default())?->title ?? 'Pagină locală';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(GeoPageSaver::class)->fill($this->record->load('translations'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(GeoPageSaver::class)->save($record, $data);
    }

    protected function afterSave(): void
    {
        $this->record->load('translations');
        $this->fillForm(); // refresh the quality panel
    }

    protected function queueAi(string $kind, string $locale): void
    {
        $s = ContentWriter::queue($kind, $this->record, $locale);
        Notification::make()->title('Cererea a fost trimisă asistentului AI')->body('Textul apare în „Sugestii AI” în cel mult câteva minute. Salvează întâi modificările din pagină, dacă ai.')
            ->actions([Action::make('open')->label('Deschide sugestia')->url(AiSuggestionResource::getUrl('view', ['record' => $s]))])
            ->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $locales = fn () => Language::whereIn('code', $this->record->translations->pluck('locale'))->orderByDesc('is_default')->orderBy('sort')->pluck('native_name', 'code')->all();

        return [
            ActionGroup::make([
                Action::make('ai_draft')->label('Ciornă cu AI')->icon('heroicon-o-document-text')
                    ->modalDescription('Asistentul scrie o ciornă din datele reale ale zonei (distanță, lucrări din portofoliu, informațiile firmei). Ciorna apare în „Sugestii AI”: o citești, o corectezi și alegi ce intră în pagină. Particularitățile locale și detaliile de deplasare le completează echipa.')
                    ->schema([Select::make('locale')->label('Limba')->required()->native(false)->default(Locales::default())->options($locales)])
                    ->action(fn (array $data) => $this->queueAi('geo_draft', $data['locale'])),
                Action::make('ai_meta')->label('Propune descrierea Google')->icon('heroicon-o-magnifying-glass')
                    ->schema([Select::make('locale')->label('Limba')->required()->native(false)->default(Locales::default())->options($locales)])
                    ->action(fn (array $data) => $this->queueAi('meta', $data['locale'])),
            ])->label('Asistent AI')->icon('heroicon-o-sparkles')->button()->color('gray')->visible(fn () => ContentWriter::available()),
            Action::make('view')->label('Vezi pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => $this->record->url(Locales::default()), shouldOpenInNewTab: true),
            DeleteAction::make()->label('Șterge'),
        ];
    }
}
