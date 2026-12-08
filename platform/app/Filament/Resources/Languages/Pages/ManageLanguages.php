<?php

namespace App\Filament\Resources\Languages\Pages;

use App\Filament\Resources\Languages\LanguageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLanguages extends ManageRecords
{
    protected static string $resource = LanguageResource::class;

    public function getSubheading(): ?string
    {
        return 'O limbă nouă se creează inactivă. Traduci prima pagină și paginile importante (Conținut › Traduceri), textele interfeței, apoi o activezi.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Adaugă limbă')
                ->mutateDataUsing(fn (array $data) => $data + ['is_active' => false, 'is_default' => false, 'url_prefix' => $data['url_prefix'] ?? $data['code']]),
        ];
    }
}
