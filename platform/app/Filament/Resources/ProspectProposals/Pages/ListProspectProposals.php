<?php

namespace App\Filament\Resources\ProspectProposals\Pages;

use App\Filament\Resources\ProspectProposals\ProspectProposalResource;
use Filament\Resources\Pages\ListRecords;

class ListProspectProposals extends ListRecords
{
    protected static string $resource = ProspectProposalResource::class;

    public function getSubheading(): ?string
    {
        return 'Nicio propunere nu pleacă automat. După aprobarea administratorului, o trimite un om din echipă, din propriul e-mail, și o marchează aici ca trimisă.';
    }
}
