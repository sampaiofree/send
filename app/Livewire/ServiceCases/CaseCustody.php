<?php

namespace App\Livewire\ServiceCases;

use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

final class CaseCustody extends CaseTable
{
    public function table(Table $table): Table
    {
        [$request, , $order] = $this->records();
        $source = $order ?? $request;
        abort_unless($source, 403);
        Gate::authorize($order ? 'view' : 'recordCustody', $source);

        return AssetCustodyEventResource::custodyTable($table, inCase: true)
            ->heading('Recebimentos e devoluções')
            ->query($source->custodyEvents()->getQuery())
            ->headerActions([ReceiveEquipment::make($source)]);
    }
}
