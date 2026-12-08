<?php

namespace App\Filament\Resources\MediaLibrary\Pages;

use App\Filament\Resources\MediaLibrary\MediaResource;
use App\Services\MediaService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Încarcă imagini')->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => auth()->user()->can('create', \App\Models\Media::class))
                ->schema([
                    FileUpload::make('files')->label('Imagini')->multiple()->maxFiles(40)->required()
                        ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/avif'])
                        ->disk('media')->directory('biblioteca/'.date('Y'))->visibility('public')->maxSize(20 * 1024)
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'imagine', 60, '')
                            .'-'.Str::lower(Str::random(6)).'.'.strtolower($file->getClientOriginalExtension()))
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
