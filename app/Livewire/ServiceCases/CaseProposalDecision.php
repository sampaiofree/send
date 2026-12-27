<?php

namespace App\Livewire\ServiceCases;

use App\Actions\Proposals\RecordProposalDecision;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\FormErrors;
use App\Filament\Support\ProposalDecisionFields;
use App\Models\Proposal;
use App\Models\ServiceCase;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class CaseProposalDecision extends Component implements HasActions, HasSchemas
{
    use HasUnsavedDataChangesAlert;
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public int $caseId;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public string $contentHash;

    #[Locked]
    public bool $refusalOnly;

    #[Locked]
    public bool $firstApproval;

    public array $data = [];

    public function mount(int $caseId, int $revisionId): void
    {
        $this->caseId = $caseId;
        $this->revisionId = $revisionId;
        $proposal = $this->proposal();
        $revision = $proposal->currentRevision;
        abort_unless($revision && $revision->id === $revisionId && $revision->status === 'awaiting_approval', 404);
        $this->contentHash = $revision->content_hash;
        $this->refusalOnly = $revision->displayStatus() === 'expired' || $proposal->draftBlocksApproval();
        $this->firstApproval = ! $this->refusalOnly && $proposal->workOrder()->doesntExist();
        $this->form->fill();
        $this->rememberData();
    }

    private function proposal(): Proposal
    {
        return once(function () {
            abort_unless(ServiceCase::navigation(), 403);
            $case = ServiceCaseResource::getEloquentQuery()->findOrFail($this->caseId);
            Gate::authorize('view', $case);
            abort_unless($case->allowsChanges() && $case->proposal_id, 403);
            Gate::authorize('recordDecision', $case->proposal);

            return $case->proposal;
        });
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2)->components(ProposalDecisionFields::make(
            $this->refusalOnly, inCase: true, firstApproval: $this->firstApproval,
        ));
    }

    public function save(RecordProposalDecision $record): void
    {
        $proposal = $this->proposal();
        $data = $this->form->getState();
        try {
            $decision = $record->execute(auth()->user(), $proposal, $this->revisionId, $this->contentHash,
                Arr::except($data, ['evidence']), $data['evidence'] ?? null);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        } catch (AuthorizationException|ModelNotFoundException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível registrar a resposta')
                ->body('Confira o comprovante e tente novamente.')->send();

            return;
        }

        $this->rememberData();
        Notification::make()->success()->title($decision->decision === 'approved' ? 'Aceite registrado' : 'Recusa registrada')->send();
        $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->caseId, 'aba' => 'proposta', 'subaba' => 'resposta']));
    }

    public function render(): View
    {
        $this->proposal();

        return view('filament.service-cases.decision-form');
    }
}
