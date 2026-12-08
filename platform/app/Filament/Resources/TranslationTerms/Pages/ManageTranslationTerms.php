<?php

namespace App\Filament\Resources\TranslationTerms\Pages;

use App\Filament\Pages\Translations;
use App\Filament\Resources\TranslationTerms\TranslationTermResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTranslationTerms extends ManageRecords
{
    protected static string $resource = TranslationTermResource::class;

    public function getBreadcrumbs(): array
    {
        return [Translations::getUrl() => 'Traduceri', 'Dicționar tehnic'];
    }

    public function getSubheading(): ?string
    {
        return 'Termenii folosiți de meseria de tâmplărie în fiecare țară. Apar în editorul paginii lângă fiecare traducere; termenii aprobați se verifică automat. Termenii „propuși” trebuie confirmați de un vorbitor nativ din domeniu.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Adaugă termen')];
    }
}
