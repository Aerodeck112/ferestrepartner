<?php

namespace App\Filament\Resources\JobApplications\Pages;

use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Models\JobApplication;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewJobApplication extends ViewRecord
{
    protected static string $resource = JobApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Stare / notițe'),
            Action::make('cv')->label('Descarcă CV')->visible(fn (JobApplication $record) => (bool) $record->cv_path)
                ->url(fn (JobApplication $record) => route('career.cv', $record), shouldOpenInNewTab: true),
            DeleteAction::make(),
        ];
    }
}
