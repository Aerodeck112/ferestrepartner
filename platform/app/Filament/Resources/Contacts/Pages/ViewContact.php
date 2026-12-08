<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;

class ViewContact extends ViewRecord
{
    protected static string $resource = ContactResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return collect([$this->record->company?->name, $this->record->position])->filter()->implode(' · ') ?: null;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...Crm::reachActions(),
            Crm::logAction(),
            Crm::taskAction(),
            EditAction::make()->label('Editează'),
            ActionGroup::make([
                DeleteAction::make()->label('Mută la coș'),
                RestoreAction::make(),
                ForceDeleteAction::make()->label('Șterge definitiv (GDPR)')
                    ->modalDescription(fn (Contact $record) => 'Se șterg definitiv persoana, toate solicitările ei ('.$record->leads()->withTrashed()->count()
                        .'), cu fișierele atașate, comunicările și sarcinile legate. Proiectele și oportunitățile rămân, fără persoana de contact. Acțiunea nu poate fi anulată.'),
            ]),
        ];
    }
}
