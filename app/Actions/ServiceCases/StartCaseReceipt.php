<?php

namespace App\Actions\ServiceCases;

use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final readonly class StartCaseReceipt
{
    public function execute(User $actor, int $id): void
    {
        app(AuthorizationTransaction::class)->run(function () use ($actor, $id) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($id);
            $gate = Gate::forUser($actor);
            $gate->authorize('view', $case);
            abort_unless($case->allowsChanges(), 403);
            $gate->authorize('create', CustomerRequest::class);
            $proposal = Proposal::query()->pendingFirstAcceptance()->lockForUpdate()->findOrFail($case->proposal_id);
            $gate->authorize('view', $proposal);
            if ($case->customer_request_id) {
                return;
            }
            $request = new CustomerRequest(['customer_id' => $case->customer_id]);
            $request->created_by_membership_id = app(TenantContext::class)->membership()->id;
            $request->save();
            $gate->authorize('recordCustody', $request);
            $request->proposals()->attach($proposal->id, $request->only('tenant_id', 'customer_id') + ['link_type' => 'receipt']);
            CustomerRequest::query()->linkReceipt($request, $proposal);
            $request->refresh();
            app(ActivityRecorder::class)->current($actor, 'customer_request.linked', 'customer_request', $request->id, after: ['proposal_id' => $proposal->id], customerId: $case->customer_id);
            app(CaseRegistry::class)->register($request, $proposal);
        });
    }
}
