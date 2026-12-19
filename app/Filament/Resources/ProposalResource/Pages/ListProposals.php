<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Filament\Resources\ProposalResource;
use App\Filament\Support\AuthorizedListRecords;
use Filament\Actions\CreateAction;

class ListProposals extends AuthorizedListRecords
{
    protected static string $resource = ProposalResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova proposta')->icon('heroicon-m-plus')];
    }
}
