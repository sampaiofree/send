<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

trait EmbedsProposalForm
{
    private const CONTACT_FIELDS = ['customer_contact_id', 'customer_location_id', 'default_mode'];

    #[Locked]
    public ?int $proposalCaseId = null;

    #[Locked]
    public ?int $linkedCaseId = null;

    #[Locked]
    public bool $caseContactOnly = false;

    #[Locked]
    public bool $contactDrawer = false;

    #[Locked]
    public bool $returnToProposal = false;

    #[Locked]
    public array $proposalBaseline = [];

    protected string $afterProposalSave = 'informacoes';

    protected function caseFields(array $data): ?array
    {
        if (! ServiceCase::navigation() || ! ($case = $this->editingCase())) {
            abort_if($this->proposalCaseId || $this->contactDrawer, 403);

            return null;
        }

        abort_if($this->proposalCaseId && ($this->proposalCaseId !== $case->id || $this->caseItemsOnly), 403);
        abort_if($this->contactDrawer && ($this->caseItemsOnly || $this->proposalCaseId), 403);
        Gate::authorize('view', $case);
        $this->linkedCaseId = $case->id;
        if (! $this->proposalCaseId && ! $this->caseItemsOnly) {
            $this->caseContactOnly = $this->contactDrawer || request()->query('aba') === 'atendimento';
            if (! $this->caseContactOnly && request()->query('aba') !== 'itens') {
                $this->redirect(ServiceCaseResource::proposalUrl($case, 'informacoes'));
            }
        }
        $this->returnToProposal = ($this->caseContactOnly || $this->caseItemsOnly)
            && ($this->returnToProposal || request()->query('retorno') === 'proposta');
        $this->proposalBaseline = $data;

        return $this->caseItemsOnly ? null : Arr::only($data, $this->editableProposalFields());
    }

    private function editableProposalFields(): array
    {
        return $this->caseContactOnly ? self::CONTACT_FIELDS : array_diff(ProposalRevision::FIELDS, ['model_type'], self::CONTACT_FIELDS);
    }

    protected function proposalInput(array $data): array
    {
        if (! $this->linkedCaseId) {
            return ProposalResource::normalize($data);
        }

        $base = $this->proposalBaseline;
        if (! $this->caseItemsOnly) {
            return Arr::only($data, $this->editableProposalFields()) + $base;
        }

        // A row editor validates one line only. Rebuild the others from the locked
        // document, including incomplete imports and their original price sources.
        $keys = array_keys($this->itemBaseline['items']);
        $lines = array_combine($keys, $base['items']);
        $key = $this->savingItemKey;
        if ($this->deletingItem) {
            unset($lines[$key]);
        } else {
            $lines[$key] = array_values(ProposalResource::normalize($data)['items'])[0];
        }
        $base['items'] = array_values($lines);

        return $base;
    }

    protected function getFormActions(): array
    {
        if (! $this->proposalCaseId && ! $this->contactDrawer) {
            return parent::getFormActions();
        }

        return [$this->getSaveFormAction()];
    }

    #[Exposed]
    public function saveAndPreview(): void
    {
        abort_unless($this->proposalCaseId, 403);
        $this->afterProposalSave = 'visualizar';
        $this->save();
    }

    #[Exposed]
    public function saveAndContinue(string $destination): void
    {
        abort_unless($this->proposalCaseId && in_array($destination, ['itens', 'atendimento'], true), 403);
        $this->afterProposalSave = $destination;
        $this->save();
    }

    public function proposalTabUrl(string $destination = 'informacoes'): string
    {
        return ServiceCaseResource::getUrl('view', ['record' => $this->linkedCaseId] + (
            in_array($destination, ['itens', 'atendimento'], true)
                ? ['aba' => $destination, 'retorno' => 'proposta']
                : ['aba' => 'proposta', 'subaba' => $destination]
        ));
    }
}
