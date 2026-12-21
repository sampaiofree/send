<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Models\Proposal;
use App\Services\Files\PrivateFiles;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class ViewCustomerRequest extends ViewRecord
{
    protected static string $resource = CustomerRequestResource::class;

    protected string $view = 'filament.customer-requests.view';

    #[Locked]
    public int $version;

    protected function fillForm(): void
    {
        $this->version = $this->record->version;
    }

    public function getTitle(): string
    {
        return 'Solicitação #'.$this->record->id;
    }

    protected function getViewData(): array
    {
        $request = $this->record->load(['customer', 'attendant.user', 'contact', 'location', 'items.service', 'items.assetType', 'items.asset:id,internal_code,tag,name,serial_number', 'items.schemaVersion', 'files']);
        $history = DB::table('activity_logs as log')->join('users', 'users.id', '=', 'log.actor_user_id')
            ->where('log.tenant_id', $request->tenant_id)->where('log.customer_id', $request->customer_id)
            ->where('log.subject_type', 'customer_request')->where('log.subject_id', $request->id)
            ->orderByDesc('log.id')->get(['log.action', 'log.occurred_at', 'users.name']);

        $custody = Gate::allows('recordCustody', $request)
            ? $request->custodyEvents()->with(['workOrder.number', 'recordedBy.user', 'evidence'])->latest('id')->get()->groupBy('asset_id') : null;

        return ['request' => $request, 'custody' => $custody, 'history' => $history, 'timezone' => Filament::getTenant()->timezone];
    }

    protected function getHeaderActions(): array
    {
        $back = ServiceCaseResource::forSource($this->record, 'atendimento');
        $actor = Filament::auth()->user();
        $manage = app(ManageCustomerRequests::class);
        $actions = [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            Action::make('submitRequest')->label('Encaminhar ao comercial')->icon('heroicon-o-paper-airplane')
                ->authorize(fn () => Gate::allows('update', $this->record))->requiresConfirmation()
                ->modalHeading('Encaminhar ao comercial?')->modalDescription('A solicitação entrará na fila de propostas. Confira os itens e anexos antes de encerrar a edição.')
                ->modalSubmitActionLabel('Encaminhar')
                ->action(fn (Action $action) => $this->perform($action, fn () => $manage->submit($actor, $this->record, $this->version), 'Solicitação encaminhada')),
            Action::make('convert')->label('Gerar proposta')->icon('heroicon-o-document-plus')
                ->authorize(fn () => Gate::allows('convert', $this->record))
                ->url(fn () => ProposalResource::getUrl('create', ['source_request' => $this->record->id])),
            ReceiveEquipment::make($this->record),
            EditAction::make()->label($this->record->status === CustomerRequestStatus::AwaitingProposal ? 'Editar serviços e valores' : 'Editar rascunho')->color('gray'),
            DrawerDiscard::protect(Action::make('attach')->label('Anexar arquivo')->icon('heroicon-o-paper-clip')->color('gray')->slideOver()
                ->authorize(fn () => Gate::allows('update', $this->record))->modalSubmitActionLabel('Anexar')
                ->schema([FileUpload::make('evidence')->label('Foto ou documento')->helperText('JPEG, PNG ou PDF de até 10 MB.')->required()->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240)])
                ->action(fn (Action $action, array $data) => $this->perform($action, fn () => app(PrivateFiles::class)->attachRequestFile($actor, $this->record, $data['evidence']), 'Arquivo anexado')),
                'Descartar anexo?', 'O arquivo selecionado não será anexado.', 'Descartar anexo'),
            ActionGroup::make([
                Action::make('cancelRequest')->label('Cancelar solicitação')->color('danger')->icon('heroicon-o-x-circle')
                    ->authorize(fn () => Gate::allows('cancel', $this->record))->requiresConfirmation()
                    ->modalHeading('Cancelar solicitação?')->modalDescription('A solicitação permanecerá no histórico e não poderá ser editada ou convertida.')
                    ->schema([Textarea::make('reason')->label('Justificativa')->required()->maxLength(2000)])
                    ->modalSubmitActionLabel('Cancelar solicitação')->modalCancelActionLabel('Voltar')
                    ->action(fn (Action $action, array $data) => $this->perform($action, fn () => $manage->cancel($actor, $this->record, $this->version, $data['reason']), 'Solicitação cancelada')),
            ]),
        ];
        if (Gate::allows('viewAny', Proposal::class) && ($id = $this->record->proposals()->value('proposals.id'))) {
            $actions[] = Action::make('openProposal')->label('Abrir proposta')->url(ProposalResource::getUrl('view', ['record' => $id]));
        }

        return $actions;
    }

    private function perform(Action $action, Closure $operation, string $title): void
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
        $this->redirect(CustomerRequestResource::getUrl('view', ['record' => $this->record]));
    }
}
