<?php

namespace App\Filament\Resources\AiKnowledge\Pages;

use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAiKnowledge extends ManageRecords
{
    protected static string $resource = AiKnowledgeResource::class;

    public function getSubheading(): ?string
    {
        return 'Întrebări frecvente, fișe tehnice, texte din cataloage și condiții comerciale verificate. Asistentul le folosește doar după aprobare. Editarea unui text aprobat îl trimite din nou la aprobare.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Adaugă text')];
    }
}
