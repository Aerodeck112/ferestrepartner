<?php

namespace App\Filament\Resources\MediaLibrary\Pages;

use App\Filament\Resources\MediaLibrary\MediaResource;
use App\Models\Media;
use App\Services\MediaService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Încarcă imagini')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => auth()->user()->can('create', Media::class))
                ->schema([
                    FileUpload::make('files')->label('Imagini')->multiple()->maxFiles(40)->required()
                        ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/avif'])
                        ->disk('media')->directory('biblioteca/'.date('Y'))->visibility('public')->maxSize(20 * 1024)
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => MediaService::storedName($file, 60))
                        ->helperText('JPG, PNG, WebP sau AVIF, maximum 20 MB. Variantele optimizate se generează automat; o imagine deja existentă nu se dublează.'),
                ])
                ->action(function (array $data) {
                    $svc = app(MediaService::class);
                    foreach ($data['files'] ?? [] as $path) {
                        $svc->fromDiskPath($path);
                    }
                    Notification::make()->title(count($data['files'] ?? []).' imagine(i) încărcate')->body('Completează textul alternativ pentru fiecare.')->success()->send();
                }),
        ];
    }
}
