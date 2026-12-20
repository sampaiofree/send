<?php

namespace App\Actions\Proposals;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\CustomerRequestStatus;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class StartReceiptRequest
{
    public function __construct(private AuthorizationTransaction $transaction, private ManageCustomerRequests $requests, private ActivityRecorder $audit) {}

    public function execute(User $actor, Proposal $record): CustomerRequest
    {
        return $this->transaction->run(function () use ($actor, $record) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('startReceipt', $proposal);
            if ($request = $proposal->requestLinks()->first()) {
                Gate::forUser($actor)->authorize('view', $request);

                return $request;
            }
            if (! Proposal::query()->whereKey($proposal->id)->pendingFirstAcceptance()->exists()) {
                throw ValidationException::withMessages(['proposal' => 'Confira a situação da proposta antes de iniciar o recebimento.']);
            }

            $request = $this->requests->save($actor, ['customer_id' => $proposal->customer_id, 'items' => []]);
            $request->proposals()->attach($proposal->id, $request->only('tenant_id', 'customer_id') + ['link_type' => 'receipt']);
            $request->status = CustomerRequestStatus::Linked;
            $request->version++;
            $request->save();
            $this->audit->current($actor, 'customer_request.linked', 'customer_request', $request->id,
                after: ['proposal_id' => $proposal->id], customerId: $request->customer_id);

            return $request;
        });
    }
}
