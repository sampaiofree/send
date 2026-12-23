<?php

namespace App\Filament\Resources\CustomerRequestResource;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Models\CustomerRequest;
use App\Services\Files\PrivateFiles;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

trait HandlesRequestActions
{
    #[Locked]
    public ?int $requestVersion = null;

    abstract protected function requestForActions(): ?CustomerRequest;

    abstract protected function afterRequestAction(): void;

    public function submitRequestAction(): Action
    {
        return Action::make('submitRequest')->label('Encaminhar ao comercial')->icon('heroicon-o-paper-airplane')
            ->authorize(fn () => ($request = $this->requestForActions()) && Gate::allows('update', $request))->requiresConfirmation()
            ->modalHeading('Encaminhar ao comercial?')->modalDescription('A solicitação entrará na fila de propostas. Confira os itens e anexos antes de encerrar a edição.')
            ->modalSubmitActionLabel('Encaminhar')
            ->action(fn (Action $action) => $this->performRequestAction($action, fn () => app(ManageCustomerRequests::class)->submit(auth()->user(), $this->requestForActions(), $this->requestVersion), 'Solicitação encaminhada'));
    }

    public function attachAction(): Action
    {
        $request = $this->requestForActions();

        return DrawerDiscard::protect(Action::make('attach')->label('Anexar arquivo')->icon('heroicon-o-paper-clip')->color('gray')->slideOver()
            ->authorize(fn () => $request && Gate::allows('update', $request))->modalSubmitActionLabel('Anexar')
            ->schema([FileUpload::make('evidence')->label('Foto ou documento')->helperText('JPEG, PNG ou PDF de até 10 MB.')->required()->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240)])
            ->action(fn (Action $action, array $data) => $this->performRequestAction($action, fn () => app(PrivateFiles::class)->attachRequestFile(auth()->user(), $request, $data['evidence']), 'Arquivo anexado')),
            'Descartar anexo?', 'O arquivo selecionado não será anexado.', 'Descartar anexo');
    }

    public function cancelRequestAction(): Action
    {
        $request = $this->requestForActions();

        return Action::make('cancelRequest')->label('Cancelar solicitação')->color('danger')->icon('heroicon-o-x-circle')
            ->authorize(fn () => ($current = $this->requestForActions()) && Gate::allows('cancel', $current))->requiresConfirmation()
            ->modalHeading('Cancelar solicitação?')->modalDescription('A solicitação permanecerá no histórico e não poderá ser editada ou convertida.')
            ->schema([Textarea::make('reason')->label('Justificativa')->required()->maxLength(2000)])
            ->modalSubmitActionLabel('Cancelar solicitação')->modalCancelActionLabel('Voltar')
            ->action(fn (Action $action, array $data) => $this->performRequestAction($action, fn () => app(ManageCustomerRequests::class)->cancel(auth()->user(), $request, $this->requestVersion, $data['reason']), 'Solicitação cancelada'));
    }

    private function performRequestAction(Action $action, Closure $operation, string $title): void
    {
        try {
            $operation();
        } catch (ValidationException $failure) {
            if (array_intersect(['evidence', 'reason'], array_keys($failure->errors()))) {
                throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
            }
            Notification::make()->danger()->persistent()->title('Confira a solicitação')->body(collect($failure->errors())->flatten()->first())->send();
            $action->halt();
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível concluir')->body('Confira a solicitação e tente novamente.')->send();
            $action->halt();
        }
        Notification::make()->success()->title($title)->send();
        $this->afterRequestAction();
    }
}
