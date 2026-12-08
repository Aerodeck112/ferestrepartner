<?php

namespace App\Filament\Resources\SitePages\Pages;

use App\Filament\Resources\SitePages\PageResource;
use App\Services\PageSaver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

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

    protected function getHeaderActions(): array
    {
        $ro = Locales::default();

        return [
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
