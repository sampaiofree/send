<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Filament\Resources\ServiceCaseResource;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;

trait EmbedsProposalForm
{
    #[Locked]
    public ?int $proposalCaseId = null;

    protected bool $previewAfterSave = false;

    protected function getFormActions(): array
    {
        if (! $this->proposalCaseId) {
            return parent::getFormActions();
        }

        return [$this instanceof CreateProposal ? $this->getCreateFormAction() : $this->getSaveFormAction()];
    }

    #[Exposed]
    public function saveAndPreview(): void
    {
        abort_unless($this->proposalCaseId, 403);
        $this->previewAfterSave = true;
        if ($this instanceof CreateProposal) {
            $this->create();
        } else {
            $this->save();
        }
    }

    protected function proposalTabUrl(): string
    {
        return ServiceCaseResource::getUrl('view', [
            'record' => $this->proposalCaseId,
            'aba' => 'proposta',
            'subaba' => $this->previewAfterSave ? 'visualizar' : 'informacoes',
        ]);
    }
}
