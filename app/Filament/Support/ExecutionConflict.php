<?php

namespace App\Filament\Support;

use App\Actions\Executions\ManageExecutionItem;
use App\Models\Asset;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrder;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;

final class ExecutionConflict
{
    public static function field(WorkOrder $order, ?int $except = null): Select
    {
        $conflict = function (Get $get) use ($order, $except) {
            $asset = $get->integer('asset_id');
            if (! $asset || ! Asset::where('customer_id', $order->customer_id)->whereKey($asset)->exists()) {
                return null;
            }

            return app(ManageExecutionItem::class)->conflicts($asset, $except);
        };

        return Select::make('confirmed_conflicts')->label('Há outro serviço em andamento neste equipamento')->placeholder('Confira os trabalhos antes de prosseguir')
            ->visible(fn (Get $get) => filled($conflict($get)))->required()
            ->helperText(function (Get $get) use ($order, $except) {
                $asset = $get->integer('asset_id');
                if (! $asset || ! Asset::where('customer_id', $order->customer_id)->whereKey($asset)->exists()) {
                    return null;
                }

                return ServiceExecutionItem::where('asset_id', $asset)->where('status', 'in_progress')
                    ->when($except, fn ($query) => $query->whereKeyNot($except))
                    ->with(['execution.workOrder', 'responsible.user'])->get()
                    ->map(fn ($item) => auth()->user()->can('view', $item)
                        ? ($item->queued ? 'Na fila' : $item->responsible->user->name).' · '.$item->service_snapshot['name']
                        : 'Outro trabalho em andamento')
                    ->implode(' / ');
            })
            ->options(fn (Get $get) => [$conflict($get) => 'Confirmo o trabalho simultâneo']);
    }
}
