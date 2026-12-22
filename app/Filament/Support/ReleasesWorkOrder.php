<?php

namespace App\Filament\Support;

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialReleaseGuard;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait ReleasesWorkOrder
{
    protected function initialReleaseAction(WorkOrder $order, string $fingerprint, ?string $returnUrl = null): Action
    {
        return Action::make('release')->label('Liberar OS')->icon('heroicon-m-check-circle')
            ->visible(fn () => $order->operational_status === WorkOrderStatus::Draft)
            ->authorize(fn () => Gate::allows('release', $order))->disabled(fn () => app(CommercialReleaseGuard::class)->initialBlocker($order) !== null)->tooltip(fn () => app(CommercialReleaseGuard::class)->initialBlocker($order))->requiresConfirmation()->modalHeading('Liberar a revisão 00?')
            ->modalDescription(fn () => $order->origin === 'proposal' ? 'Confirme o planejamento e o aceite comercial registrado. A OS receberá seu número definitivo e ficará liberada para execução.' : 'Confirme a autorização fictícia para todo o escopo conferido. A OS receberá o número definitivo e esta revisão ficará bloqueada para edição.')
            ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->schema(fn () => $order->origin === 'proposal' ? [] : [
                TextInput::make('authorized_by_name')->label('Quem autorizou')->maxLength(255)->required(),
                Select::make('method')->label('Meio da autorização')->options(ReleaseWorkOrder::METHODS)->required(),
                DateTimePicker::make('occurred_at')->label(fn () => 'Data e hora da autorização ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                TextInput::make('reference')->label('Referência da autorização')->placeholder('Ex. PED-DEMO-01')->maxLength(255)->required(),
            ])->action(function (Action $action, array $data) use ($order, $fingerprint, $returnUrl) {
                try {
                    $opened = app(ReleaseWorkOrder::class)->execute(Filament::auth()->user(), $order, $fingerprint, $data);
                } catch (ValidationException $failure) {
                    if (Arr::only($failure->errors(), ['authorized_by_name', 'occurred_at', 'method', 'reference'])) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    Notification::make()->danger()->persistent()->title('Não foi possível liberar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                    $action->halt();
                }
                Notification::make()->success()->title('OS liberada')->body($opened->number->display_number.' · Revisão 00')->send();
                $this->redirect($returnUrl ?? WorkOrderResource::getUrl('view', ['record' => $opened]));
            });
    }
}
