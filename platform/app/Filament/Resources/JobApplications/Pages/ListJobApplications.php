<?php

namespace App\Filament\Resources\JobApplications\Pages;

use App\Filament\Resources\JobApplications\JobApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListJobApplications extends ListRecords
{
    protected static string $resource = JobApplicationResource::class;

    public function getSubheading(): ?string
    {
        return 'Aplicările trimise din pagina „Carieră” a site-ului. Se șterg automat după 12 luni.';
    }
}
