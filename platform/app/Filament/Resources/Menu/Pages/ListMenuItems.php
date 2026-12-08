<?php

namespace App\Filament\Resources\Menu\Pages;

use App\Filament\Resources\Menu\MenuResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMenuItems extends ListRecords
{
    protected static string $resource = MenuResource::class;

    public function getSubheading(): ?string
    {
        return 'Ordinea de aici este ordinea din meniul site-ului. Folosește săgețile pentru a muta un element între frații lui.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Element nou')];
    }
}
