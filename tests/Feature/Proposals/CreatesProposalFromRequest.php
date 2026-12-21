<?php

namespace Tests\Feature\Proposals;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Models\CustomerRequest;
use App\Models\Proposal;

trait CreatesProposalFromRequest
{
    private function submittedRequest(?int $customerId = null): CustomerRequest
    {
        $actor = $this->member->user;
        $requests = app(ManageCustomerRequests::class);
        $draft = $requests->save($actor, [
            'customer_id' => $customerId ?? $this->data['customer_id'],
            'items' => [['description' => 'Solicitação de teste', 'quantity' => 1]],
        ]);

        return $requests->submit($actor, $draft, $draft->version);
    }

    private function proposalFromRequest(?array $data = null): Proposal
    {
        return app(ConvertCustomerRequest::class)->execute($this->member->user, $this->submittedRequest($data['customer_id'] ?? null)->id, $data ?? $this->data);
    }
}
