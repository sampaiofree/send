<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Filament\Resources\ProposalResource;
use App\Filament\Support\AuthorizedListRecords;

class ListProposals extends AuthorizedListRecords
{
    protected static string $resource = ProposalResource::class;
}
