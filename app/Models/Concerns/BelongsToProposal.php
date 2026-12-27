<?php

namespace App\Models\Concerns;

use App\Models\Builders\ProposalBuilder;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use Illuminate\Auth\Access\AuthorizationException;

trait BelongsToProposal
{
    use BelongsToTenant {
        setKeysForSaveQuery as private tenantKeys;
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ProposalBuilder
    {
        return new ProposalBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this instanceof Proposal || ($this instanceof ProposalRevision && $this->getRawOriginal('status') !== 'draft'), AuthorizationException::class);
        $revision = $this instanceof ProposalItem ? $this->getRawOriginal('proposal_revision_id') : $this->getRawOriginal('id');
        throw_unless(ProposalRevision::query()->whereKey($revision)->editableDraft()->exists(), AuthorizationException::class);

        return $this->tenantKeys($query);
    }
}
