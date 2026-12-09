<?php

namespace App\Filament\Resources\AiSuggestions\Pages;

use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Services\Ai\ContentWriter;
use Filament\Resources\Pages\ListRecords;

class ListAiSuggestions extends ListRecords
{
    protected static string $resource = AiSuggestionResource::class;

    public function getSubheading(): ?string
    {
        return ContentWriter::available()
            ? 'Textele scrise cu AI nu apar pe site până nu le citește și le aplică cineva. Verifică mai ales valorile, termenii tehnici și tot ce e semnalat.'
            : 'Asistentul AI nu este configurat sau bugetul lunar a fost atins (Partner AI › Setări). Sugestiile existente pot fi verificate în continuare.';
    }
}
