<?php

namespace App\Filament\Resources\ProspectLists\Pages;

use App\Filament\Resources\ProspectLists\ProspectListResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProspectLists extends ManageRecords
{
    protected static string $resource = ProspectListResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Listă nouă')->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()])];
    }
}
