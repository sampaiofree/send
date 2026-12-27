<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\CaseAdvance;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\IssueProposalAction;
use App\Models\Proposal;
use App\Models\WorkOrder;
use App\Services\WorkOrders\CommercialReleaseGuard;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ShowsCaseAdvance
{
    public function submitRequestAction(): Action
    {
        $request = $this->requestForActions();
        $blockers = $request ? ManageCustomerRequests::submissionBlockers($request) : [];

        return $this->originalSubmitRequest()
            ->modalDescription('A solicitação será concluída e ficará disponível apenas para consulta. Os próximos ajustes serão feitos na proposta.')
            ->disabled((bool) $blockers)
            ->tooltip($blockers ? implode(' ', $blockers) : null);
    }

    public function startProposalAction(): Action
    {
        return Action::make('startProposal')->label('Iniciar proposta')
            ->authorize(fn () => $this->record->allowsChanges() && ! $this->record->proposal_id && ! $this->record->work_order_id
                && ($request = $this->requestForActions()) && Gate::allows('convert', $request))
            ->action(function () {
                try {
                    app(ConvertCustomerRequest::class)->start(auth()->user(), $this->record);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível iniciar a proposta')
                        ->body($failure->getMessage())->send();

                    return;
                } catch (AuthorizationException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Não foi possível iniciar a proposta')
                        ->body('Atualize a ficha e tente novamente.')->send();

                    return;
                }

                Notification::make()->success()->title('Proposta criada em rascunho')->send();
                $this->redirect(ServiceCaseResource::getUrl('view', [
                    'record' => $this->record, 'aba' => 'proposta', 'subaba' => 'informacoes',
                ]));
            });
    }

    private function releaseBlocker(WorkOrder $order): ?string
    {
        if ($order->source_proposal_id && blank($order->initialRevision->scope)) {
            return 'Confira as condições técnicas da proposta e aplique o aceite ao planejamento da OS.';
        }
        $missing = array_keys(array_filter([
            'o coordenador' => ! $order->coordinator_membership_id,
            'o escopo' => blank($order->initialRevision->scope),
        ]));
        if ($missing) {
            return 'Informe '.implode(' e ', $missing).' em Ordem de serviço → Informações.';
        }
        if ($order->initialRevision->items->isEmpty()) {
            return 'Inclua ao menos um item em Equipamentos e serviços.';
        }

        return once(fn () => app(CommercialReleaseGuard::class)->initialBlocker($order));
    }

    /** Resolve the visible task against the current profile and the document being reviewed. */
    private function caseAdvance(array $flow, string $active, bool $showProposalForm, bool $onOrderSheet): ?Action
    {
        $next = $flow['current']['advance'];
        [$request, $proposal, $order] = $this->records();
        $area = fn (string $tab, array $params = []) => ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => $tab] + $params);
        $link = fn (string $label, string $url) => Action::make('advance')->label($label)->url($url);

        $button = match ($next) {
            CaseAdvance::SubmitRequest => $this->submitRequestAction,
            CaseAdvance::StartProposal => $this->startProposalAction,
            CaseAdvance::IssueProposal => $this->proposalAdvance($proposal, $active === 'proposta' && ! $showProposalForm),
            CaseAdvance::SendProposal => Gate::allows('share', $proposal)
                ? $link('Enviar ao cliente', $area('proposta', ['subaba' => 'enviar'])) : null,
            CaseAdvance::RecordDecision => Gate::allows('recordDecision', $proposal)
                ? $link('Registrar resposta', $area('proposta', ['subaba' => 'resposta'])) : null,
            CaseAdvance::ReviseProposal => Gate::allows('revise', $proposal)
                ? ($this->record->commercial_changes ? $this->prepareProposalAction : $this->newRevisionAction) : null,
            CaseAdvance::OpenOrder => $this->startPlanningAction,
            CaseAdvance::ReleaseOrder => $this->orderAdvance($order, $onOrderSheet),
            CaseAdvance::StartExecution => Gate::allows('recordExecution', $order)
                ? $link('Iniciar execução', $area('execucao')) : null,
            CaseAdvance::ContinueExecution => Gate::allows('recordExecution', $order)
                ? $link('Continuar execução', $active === 'execucao' ? '#execution-board' : $area('execucao')) : null,
            CaseAdvance::Certificates => $link('Regularizar documentação', $active === 'certificados' ? '#case-certificates' : $area('certificados')),
            CaseAdvance::Returns => ($order || $request) && Gate::allows('recordCustody', $order ?? $request)
                ? $link('Registrar devolução', $active === 'recebimento' ? '#case-custody' : ServiceCaseResource::itemsUrl($this->record, 'recebimento')) : null,
            CaseAdvance::CheckClosure, CaseAdvance::CloseOrder => Gate::allows('close', $order)
                ? $link($next === CaseAdvance::CloseOrder ? 'Concluir OS' : 'Conferir pendências da OS',
                    WorkOrderResource::getUrl('view', ['record' => $order, 'tab' => 'closure'])) : null,
            null => null,
        };

        return $button?->isVisible() ? $button->icon('heroicon-m-arrow-right')->iconPosition('after') : null;
    }

    private function advanceDescription(CaseAdvance $next, Action $button): string
    {
        if ($button->getName() === 'prepareProposal') {
            return 'Há alterações comerciais pendentes. Informe a justificativa para preparar a revisão da proposta.';
        }

        return match ($next) {
            CaseAdvance::SubmitRequest => 'Confira os dados e os itens. Ao confirmar o encaminhamento, a solicitação será concluída e ficará disponível apenas para consulta.',
            CaseAdvance::StartProposal => 'A solicitação foi concluída. Ao iniciar a proposta, você cria um rascunho com os dados da solicitação e já pode editá-lo.',
            CaseAdvance::IssueProposal => $button->getName() === 'issue'
                ? 'Confira os dados abaixo. Ao confirmar, você emite esta versão da proposta.'
                : 'A proposta está em rascunho. Abra a prévia para conferir os dados antes de confirmar a emissão.',
            CaseAdvance::SendProposal => 'A proposta foi emitida. Confira os destinatários e a mensagem antes de confirmar o envio.',
            CaseAdvance::RecordDecision => 'A proposta foi emitida. Quando o cliente responder, registre o aceite ou a recusa desta versão.',
            CaseAdvance::ReviseProposal => 'A proposta foi recusada ou venceu. Justifique a revisão para preparar uma nova versão.',
            CaseAdvance::OpenOrder => 'O cliente aprovou a proposta. Abra a OS para assumir a coordenação e iniciar o planejamento.',
            CaseAdvance::ReleaseOrder => $button->getName() === 'release'
                ? 'Confira o plano abaixo e confirme a liberação da OS para execução.'
                : 'A OS está em planejamento. Abra o plano para conferir os serviços e confirmar a liberação.',
            CaseAdvance::StartExecution => 'A OS está liberada. Abra o formulário para registrar o primeiro serviço.',
            CaseAdvance::ContinueExecution => 'A execução está em andamento. Abra os registros da OS para continuar os serviços.',
            CaseAdvance::Certificates => 'Há serviços sem documento publicado. Consulte os certificados e laudos pendentes.',
            CaseAdvance::Returns => $this->records()[1]?->isCancelled()
                ? 'A proposta foi cancelada. Registre a devolução dos equipamentos que ainda estão sob custódia.'
                : 'Há equipamentos com devolução pendente. Abra a lista para registrar a saída de cada equipamento.',
            CaseAdvance::CheckClosure => 'Abra a conferência da OS para identificar o que impede a conclusão.',
            CaseAdvance::CloseOrder => 'A OS está pronta para conclusão. Abra a conferência final para confirmar o encerramento.',
        };
    }

    private function proposalAdvance(Proposal $proposal, bool $onSheet): ?Action
    {
        if (! Gate::allows('issue', $proposal)) {
            return null;
        }
        if ($this->record->commercial_changes) {
            return Gate::allows('revise', $proposal) ? $this->prepareProposalAction : null;
        }
        $warning = $proposal->draftRevision->reviewWarning();
        if (! $onSheet) {
            $warning ??= IssueProposalAction::requiredFieldsWarning($proposal->draftRevision, inCase: true);
        }
        if ($warning) {
            return Action::make('advance')->label('Gerar proposta')->disabled()->tooltip($warning);
        }

        return $onSheet ? $this->issueAction : Action::make('advance')->label('Gerar proposta')
            ->url(ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'proposta', 'subaba' => 'visualizar']))
            ->extraAttributes(['data-proposal-preview' => true]);
    }

    private function orderAdvance(WorkOrder $order, bool $onSheet): ?Action
    {
        if (! Gate::allows('release', $order)) {
            return null;
        }
        if ($onSheet) {
            return $this->releaseAction;
        }
        $blocker = $this->releaseBlocker($order);

        return Action::make('advance')->label('Liberar OS')->disabled(filled($blocker))->tooltip($blocker)
            ->url($blocker ? null : ServiceCaseResource::orderUrl($this->record, 'visualizar'));
    }
}
