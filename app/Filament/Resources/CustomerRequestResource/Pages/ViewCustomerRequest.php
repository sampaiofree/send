<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\CustomerRequestResource\HandlesRequestActions;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ViewCustomerRequest extends ViewRecord
{
    use HandlesRequestActions;

    protected static string $resource = CustomerRequestResource::class;

    protected string $view = 'filament.customer-requests.view';

    protected function fillForm(): void
    {
        $this->requestVersion = $this->record->version;
    }

    public function getTitle(): string
    {
        return 'Solicitação #'.$this->record->id;
    }

    protected function getViewData(): array
    {
        $request = $this->record->load(['customer', 'attendant.user', 'contact', 'location', 'items.service', 'items.location', 'items.assetType', 'items.asset:id,internal_code,tag,name,serial_number', 'items.schemaVersion', 'files']);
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
        $actions = [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            $this->submitRequestAction(),
            Action::make('convert')->label('Gerar proposta')->icon('heroicon-o-document-plus')
                ->authorize(fn () => ! ServiceCase::navigation() && Gate::allows('convert', $this->record))
                ->url(fn () => ProposalResource::getUrl('create', ['source_request' => $this->record->id])),
            ...(ServiceCase::navigation() ? [] : [ReceiveEquipment::make($this->record)]),
            EditAction::make()->label($this->record->status === CustomerRequestStatus::AwaitingProposal ? 'Editar serviços e valores' : 'Editar rascunho')->color('gray'),
            $this->attachAction(),
            ActionGroup::make([$this->cancelRequestAction()]),
        ];
        if (Gate::allows('viewAny', Proposal::class) && ($id = $this->record->proposals()->value('proposals.id'))) {
            $actions[] = Action::make('openProposal')->label('Abrir proposta')->url(ProposalResource::getUrl('view', ['record' => $id]));
        }

        return $actions;
    }

    protected function requestForActions(): CustomerRequest
    {
        return $this->record;
    }

    protected function afterRequestAction(): void
    {
        $this->redirect(CustomerRequestResource::getUrl('view', ['record' => $this->record]));
    }
}
