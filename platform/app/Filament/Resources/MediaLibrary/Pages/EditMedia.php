<?php

namespace App\Filament\Resources\MediaLibrary\Pages;

use App\Filament\Resources\MediaLibrary\MediaResource;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditMedia extends EditRecord
{
    protected static string $resource = MediaResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $clean = fn ($v) => array_filter(array_map(fn ($s) => is_string($s) ? trim($s) : $s, (array) $v), fn ($s) => filled($s));
        $record->update(['alt' => $clean($data['alt'] ?? []) ?: null, 'caption' => $clean($data['caption'] ?? []) ?: null, 'rights' => $data['rights']]);

        return $record;
    }

    protected function nextNeedingAlt(): ?int
    {
        $q = fn () => Media::where('mime', 'like', 'image/%')->needsAlt()->where('id', '!=', $this->record->id);

        return $q()->where('id', '<', $this->record->id)->orderByDesc('id')->value('id') ?? $q()->orderByDesc('id')->value('id');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveNext')->label('Salvează și treci la următoarea fără text')->icon('heroicon-o-forward')
                ->action(function () {
                    $this->save(shouldRedirect: false);
                    $next = $this->nextNeedingAlt();
                    $this->redirect($next ? MediaResource::getUrl('edit', ['record' => $next]) : MediaResource::getUrl('index'));
                }),
        ];
    }
}
