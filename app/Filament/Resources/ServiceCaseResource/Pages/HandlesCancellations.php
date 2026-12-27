<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\WorkOrders\CancelWorkOrder;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\CancelProposalAction;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

trait HandlesCancellations
{
    public function cancelRequestAction(): Action
    {
        $request = $this->requestForActions();
        $blocker = $request && Gate::allows('cancel', $request) ? ManageCustomerRequests::cancellationBlocker($request) : null;

        return $this->cancelOriginalRequest()->disabled(filled($blocker))->tooltip($blocker);
    }

    public function cancelProposalAction(): Action
    {
        return CancelProposalAction::make($this->records()[1], ServiceCaseResource::proposalUrl($this->record, 'visualizar'));
    }

    public function cancelOrderAction(): Action
    {
        return Action::make('cancelOrder')->label('Cancelar OS')->icon('heroicon-o-x-circle')->color('danger')
            ->authorize(fn () => $this->record->allowsChanges() && ($order = $this->records()[2]) && Gate::allows('cancel', $order))
            ->requiresConfirmation()->modalHeading('Cancelar ordem de serviço?')
            ->modalDescription('A execução será interrompida. As devoluções permanecerão disponíveis. Os registros anteriores serão preservados.')
            ->schema([$this->cancellationReason()])->modalSubmitActionLabel('Cancelar OS')->modalCancelActionLabel('Voltar')
            ->action(fn (Action $action, array $data) => $this->finish($action, 'OS cancelada',
                fn () => app(CancelWorkOrder::class)->execute(auth()->user(), $this->record->id, $this->version, $this->planId, $data['reason'])));
    }

    private function cancellationReason(): Textarea
    {
        return Textarea::make('reason')->label('Justificativa')->required()->maxLength(2000);
    }

    private function finish(Action $action, string $title, callable $operation): void
    {
        try {
            $operation();
        } catch (ValidationException $e) {
            if (isset($e->errors()['reason'])) {
                throw FormErrors::forSchema($e, $this->getMountedActionSchema());
            }
            Notification::make()->danger()->persistent()->title('Confira o atendimento')->body($e->getMessage())->send();
            $action->halt();
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->persistent()->title('Não foi possível encerrar')->body('Atualize a ficha e tente novamente.')->send();
            $action->halt();
        }
        Notification::make()->success()->title($title)->send();
        $this->record->refresh();
        $this->fillForm();
    }
}
