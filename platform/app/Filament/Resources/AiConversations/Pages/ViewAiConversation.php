<?php

namespace App\Filament\Resources\AiConversations\Pages;

use App\Filament\Resources\AiConversations\AiConversationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ViewAiConversation extends ViewRecord
{
    protected static string $resource = AiConversationResource::class;

    public function getTitle(): string
    {
        return 'Conversație din '.$this->record->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i');
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.ai-conversation')->viewData(['c' => $this->record->load('items', 'lead')]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Șterge conversația')];
    }
}
