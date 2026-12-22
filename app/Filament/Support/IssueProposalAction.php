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
    public static function make(Proposal $proposal, ProposalRevision $selected, string $fingerprint, ?string $returnUrl = null): Action
    {
        return Action::make('issue')->label('Emitir proposta')->icon('heroicon-o-check-circle')
            ->visible(fn () => $selected->status === 'draft' && ! $selected->reviewWarning() && Gate::allows('issue', $proposal))
            ->authorize(fn () => Gate::allows('issue', $proposal))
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
