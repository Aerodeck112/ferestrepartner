<?php

namespace App\Filament\Resources\Communications\Pages;

use App\Filament\Resources\Communications\CommunicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCommunications extends ManageRecords
{
    protected static string $resource = CommunicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Înregistrează comunicare')
                ->fillForm(fn () => ['channel' => 'call', 'direction' => 'out', 'occurred_at' => now()])
                ->mutateDataUsing(fn (array $data) => $data + ['user_id' => auth()->id()]),
        ];
    }
}
