<?php

namespace App\Filament\Support;

use App\Actions\Proposals\IssueProposalRevision;
use App\Filament\Resources\ProposalResource;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class IssueProposalAction
{
    public const REQUIRED_FIELDS = [
        'issue_date' => 'Data da proposta',
        'delivery_terms' => 'Prazo de entrega',
        'payment_terms' => 'Condições de pagamento',
        'valid_until' => 'Válida até',
    ] + ProposalCondition::LABELS;

    public static function pendingFields(ProposalRevision $revision): array
    {
        $data = $revision->only(array_keys(self::REQUIRED_FIELDS));
        $data['issue_date'] = $revision->issue_date?->toDateString();
        $data['valid_until'] = $revision->valid_until?->toDateString();

        return array_intersect_key(self::REQUIRED_FIELDS, IssueProposalRevision::termsValidator($data)->errors()->toArray());
    }

    public static function requiredFieldsWarning(ProposalRevision $revision, bool $inCase): ?string
    {
        if ($revision->status !== 'draft') {
            return null;
        }
        $missing = array_map(fn ($label) => '“'.$label.'”', self::pendingFields($revision));
        if (! $missing) {
            return null;
        }
        $fields = collect($missing)->join(', ', ' e ');
        $verb = (isset($missing['issue_date']) && $revision->issue_date) || (isset($missing['valid_until']) && $revision->valid_until)
            ? 'confira' : 'preencha';

        return $inCase
            ? "Para gerar a proposta, {$verb} {$fields} em Proposta → Informações e salve o rascunho."
            : "Clique em Editar rascunho e {$verb} {$fields} antes de emitir a proposta.";
    }

    public static function make(Proposal $proposal, ProposalRevision $selected, string $fingerprint, ?string $returnUrl = null): Action
    {
        $warning = self::requiredFieldsWarning($selected, inCase: $returnUrl !== null);

        return Action::make('issue')->label('Emitir proposta')->icon('heroicon-o-check-circle')
            ->visible(fn () => $selected->status === 'draft' && ! $selected->reviewWarning() && Gate::allows('issue', $proposal))
            ->authorize(fn () => Gate::allows('issue', $proposal))
            ->disabled(filled($warning))->tooltip($warning)
            ->requiresConfirmation()->modalHeading('Emitir esta revisão da proposta?')
            ->modalDescription('O PDF será gerado com os dados conferidos e a proposta ficará aguardando aprovação. Alterações futuras exigirão uma nova revisão.')
            ->modalSubmitActionLabel('Emitir proposta')
            ->action(function (Action $action) use ($proposal, $selected, $fingerprint, $returnUrl) {
                try {
                    $revision = app(IssueProposalRevision::class)->execute(Filament::auth()->user(), $proposal, $selected->id, $fingerprint);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível emitir a proposta')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                    $action->halt();
                } catch (AuthorizationException|ModelNotFoundException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Falha na geração do PDF')->body('Confira a proposta e tente novamente. A revisão permanece disponível para nova tentativa.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Proposta emitida')->send();
                $action->getLivewire()->redirect($returnUrl ?? ProposalResource::getUrl('view', ['record' => $revision->proposal_id, 'revision' => $revision->id]));
            });
    }
}
