<?php

namespace App\Filament\Support;

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\StartWorkOrderPlanning;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Models\WorkOrder;
use App\Services\WorkOrders\CommercialReleaseGuard;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait ReleasesWorkOrder
{
    protected function openingAction(WorkOrder $order, ?string $returnUrl = null): Action
    {
        return Action::make('startPlanning')->label('Abrir OS')->icon('heroicon-m-clipboard-document-list')
            ->authorize(fn () => Gate::allows('startPlanning', $order))
            ->requiresConfirmation()->modalHeading('Abrir a OS para planejamento?')
            ->modalDescription('Você assumirá a coordenação da OS. A execução só poderá começar após a liberação.')
            ->modalSubmitActionLabel('Abrir OS')
            ->action(function (Action $action) use ($order, $returnUrl) {
                try {
                    app(StartWorkOrderPlanning::class)->execute(Filament::auth()->user(), $order);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível abrir a OS')->body($failure->getMessage())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('OS aberta para planejamento')->send();
                $this->redirect($returnUrl ?? WorkOrderResource::getUrl('view', ['record' => $order]));
            });
    }

    protected function initialReleaseAction(WorkOrder $order, string $fingerprint, ?string $returnUrl = null): Action
    {
        return Action::make('release')->label('Liberar OS')->icon('heroicon-m-check-circle')
            ->visible(fn () => $order->operational_status === WorkOrderStatus::Planning)
            ->authorize(fn () => Gate::allows('release', $order))->disabled(fn () => app(CommercialReleaseGuard::class)->initialBlocker($order) !== null)->tooltip(fn () => app(CommercialReleaseGuard::class)->initialBlocker($order))->requiresConfirmation()->modalHeading('Liberar a revisão 00?')
            ->modalDescription('Confirme o planejamento e o aceite comercial registrado. A OS receberá seu número definitivo e ficará liberada para execução.')
            ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->action(function (Action $action) use ($order, $fingerprint, $returnUrl) {
                try {
                    $opened = app(ReleaseWorkOrder::class)->execute(Filament::auth()->user(), $order, $fingerprint);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível liberar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                    $action->halt();
                }
                Notification::make()->success()->title('OS liberada')->body($opened->number->display_number.' · Revisão 00')->send();
                $this->redirect($returnUrl ?? WorkOrderResource::getUrl('view', ['record' => $opened]));
            });
    }
}
