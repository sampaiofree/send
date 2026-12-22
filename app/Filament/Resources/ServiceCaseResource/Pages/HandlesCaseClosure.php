<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\ServiceCases\CloseCase;
use App\Actions\WorkOrders\CancelWorkOrder;
use App\Enums\ServiceCaseStatus;
use App\Enums\WorkOrderStatus;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

trait HandlesCaseClosure
{
    private array $closureBlockers = [];

    protected function closureBlocker(ServiceCaseStatus $target): ?string
    {
        $key = $this->record->version.'.'.$target->value;
        if (! array_key_exists($key, $this->closureBlockers)) {
            $this->closureBlockers[$key] = CloseCase::blocker($this->record, $target);
        }

        return $this->closureBlockers[$key];
    }

    private function blocked(Action $action, ServiceCaseStatus $target): Action
    {
        $blocker = fn () => $this->closureBlocker($target);

        return $action->disabled(fn () => filled($blocker()))->tooltip($blocker);
    }

    public function cancelRequestAction(): Action
    {
        return $this->blocked($this->cancelOriginalRequest()
            ->label('Cancelar atendimento')->modalHeading('Cancelar atendimento?')
            ->modalDescription('O atendimento e a solicitação serão encerrados. O histórico e os anexos serão preservados.')
            ->modalSubmitActionLabel('Cancelar atendimento'), ServiceCaseStatus::Cancelled);
    }

    public function cancelCaseAction(): Action
    {
        return $this->blocked(Action::make('cancelCase')->label('Cancelar atendimento')->color('danger')->icon('heroicon-o-x-circle')
            ->authorize(fn () => ($this->record->proposal_id || $this->record->work_order_id) && Gate::allows('cancel', $this->record))
            ->requiresConfirmation()->modalHeading('Cancelar atendimento?')
            ->modalDescription('O atendimento ficará disponível para consulta. Os documentos emitidos e o histórico serão preservados.')
            ->schema([$this->cancellationReason()])->modalSubmitActionLabel('Cancelar atendimento')->modalCancelActionLabel('Voltar')
            ->action(fn (Action $action, array $data) => $this->finish($action, 'Atendimento cancelado',
                fn () => app(CloseCase::class)->execute(auth()->user(), $this->record->id, $this->version, ServiceCaseStatus::Cancelled, $data['reason']))),
            ServiceCaseStatus::Cancelled);
    }

    public function completeCaseAction(): Action
    {
        return $this->blocked(Action::make('completeCase')->label('Concluir atendimento')->icon('heroicon-o-check-circle')
            ->authorize(fn () => Gate::allows('complete', $this->record) && $this->records()[2]?->operational_status === WorkOrderStatus::Completed)
            ->requiresConfirmation()->modalHeading('Concluir atendimento?')
            ->modalDescription('O atendimento será encerrado e ficará disponível para consulta.')
            ->modalSubmitActionLabel('Concluir atendimento')->modalCancelActionLabel('Voltar')
            ->action(fn (Action $action) => $this->finish($action, 'Atendimento concluído',
                fn () => app(CloseCase::class)->execute(auth()->user(), $this->record->id, $this->version, ServiceCaseStatus::Completed))),
            ServiceCaseStatus::Completed);
    }

    public function cancelOrderAction(): Action
    {
        return Action::make('cancelOrder')->label('Cancelar OS')->icon('heroicon-o-x-circle')->color('danger')
            ->authorize(fn () => $this->record->isOpen() && ($order = $this->records()[2]) && Gate::allows('cancel', $order))
            ->requiresConfirmation()->modalHeading('Cancelar ordem de serviço?')
            ->modalDescription('A execução será interrompida. O atendimento continuará aberto e as devoluções permanecerão disponíveis. Os registros anteriores serão preservados.')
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
