<?php

namespace App\Filament\Resources\AiConversations\Pages;

use App\Filament\Resources\AiConversations\AiConversationResource;
use App\Support\AiSettings;
use Filament\Resources\Pages\ListRecords;

class ListAiConversations extends ListRecords
{
    protected static string $resource = AiConversationResource::class;

    public function getSubheading(): ?string
    {
        return 'Datele de contact scrise de vizitatori în conversație sunt mascate înainte de salvare. Conversațiile se șterg automat după '
            .(int) AiSettings::get('retention_days').' de zile; cele transformate în solicitări rămân în istoricul solicitării din CRM.';
    }
}
