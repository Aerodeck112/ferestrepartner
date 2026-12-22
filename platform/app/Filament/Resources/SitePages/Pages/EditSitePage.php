<?php

namespace App\Filament\Resources\SitePages\Pages;

use App\Console\Commands\LegacyLayoutCommand;
use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Filament\Resources\SitePages\PageResource;
use App\Models\AiSuggestion;
use App\Models\Language;
use App\Services\Ai\ContentWriter;
use App\Services\PageSaver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;

class EditSitePage extends EditRecord
{
    protected static string $resource = PageResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(PageSaver::class)->fill($this->record);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(PageSaver::class)->save($record, $data);
    }

    protected function afterSave(): void
    {
        $this->record->load('translations');
        $this->fillForm(); // show the final slugs/paths (deduplicated) right away
    }

    protected function queueAi(string $kind, string $locale): void
    {
        $s = ContentWriter::queue($kind, $this->record, $locale);
        Notification::make()->title('Cererea a fost trimisă asistentului AI')->body('Textul apare în „Sugestii AI” în cel mult câteva minute.')
            ->actions([Action::make('open')->label('Deschide sugestia')->url(AiSuggestionResource::getUrl('view', ['record' => $s]))])
            ->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $ro = Locales::default();

        return [
            ActionGroup::make([
                Action::make('ai_translate')->label('Traduce cu AI')->icon('heroicon-o-language')
                    ->visible(fn () => AiSuggestion::allowed(auth()->user(), 'translation'))
                    ->modalDescription('Se traduce textul românesc salvat (nu și modificările nesalvate), folosind dicționarul tehnic. Rezultatul apare în „Sugestii AI”, pentru verificare.')
                    ->schema([Select::make('locale')->label('Limba')->required()->native(false)
                        ->options(fn () => Language::where('code', '!=', $ro)->orderBy('sort')->pluck('native_name', 'code')->all())])
                    ->action(fn (array $data) => $this->queueAi('translation', $data['locale'])),
                Action::make('ai_meta')->label('Propune descrierea Google')->icon('heroicon-o-magnifying-glass')
                    ->visible(fn () => AiSuggestion::allowed(auth()->user(), 'meta'))
                    ->modalDescription('Se citește textul salvat al paginii în limba aleasă. Rezultatul apare în „Sugestii AI”, pentru verificare.')
                    ->schema([Select::make('locale')->label('Limba')->required()->native(false)->default($ro)
                        ->options(fn () => Language::whereIn('code', $this->record->translations->pluck('locale'))->orderBy('sort')->pluck('native_name', 'code')->all())])
                    ->action(fn (array $data) => $this->queueAi('meta', $data['locale'])),
            ])->label('Asistent AI')->icon('heroicon-o-sparkles')->button()->color('gray')
                ->visible(fn () => ContentWriter::available() && ! $this->record->trashed()),
            Action::make('legacy_layout')->label('Aranjarea de pe site-ul vechi')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->requiresConfirmation()->modalHeading('Refaci aranjarea de pe site-ul vechi?')
                ->modalDescription('Conținutul paginii, în toate limbile, se înlocuiește cu cel de pe site-ul vechi, aranjat ca acolo: coloane, poze la mărimea lor, text îngroșat, butoane. Modificările făcute de atunci în această pagină se pierd; conținutul de acum se păstrează într-o copie de siguranță pe server.')
                ->modalSubmitActionLabel('Da, refă aranjarea')
                ->visible(fn () => ! $this->record->trashed() && LegacyLayoutCommand::hasPage((string) $this->record->translation($ro)?->path))
                ->action(function () use ($ro) {
                    Artisan::call('fp:legacy-layout', ['--only' => (string) $this->record->translation($ro)?->path, '--force' => true]);
                    $this->record->load('translations');
                    $this->fillForm();
                    Notification::make()->title('Pagina are din nou aranjarea de pe site-ul vechi')->success()->send();
                }),
            Action::make('view')->label('Vezi pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => Locales::url($this->record->translation($ro)?->path ?? '', $ro), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->status === 'published' && ! $this->record->trashed()),
            Action::make('delete')->label('Șterge')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                ->modalDescription('Pagina se mută la „Șterse”. Adresele ei publice vor trimite (301) la pagina-părinte, iar subpaginile urcă un nivel.')
                ->visible(fn () => ! $this->record->trashed() && ! in_array($this->record->template, PageSaver::SYSTEM_TEMPLATES, true))
                ->action(function () {
                    app(PageSaver::class)->delete($this->record);
                    Notification::make()->title('Pagina a fost ștearsă')->success()->send();
                    $this->redirect($this->getResource()::getUrl('index'));
                }),
        ];
    }
}
