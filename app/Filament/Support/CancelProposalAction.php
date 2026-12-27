<?php

namespace App\Filament\Support;

use App\Actions\Proposals\CancelProposal;
use App\Models\Proposal;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CancelProposalAction
{
    public static function make(?Proposal $proposal, string $returnUrl): Action
    {
        return Action::make('cancelProposal')->label('Cancelar proposta')
            ->icon('heroicon-o-x-circle')->color('danger')->extraAttributes(['data-cancel-proposal' => true])
            ->authorize(fn () => $proposal && Gate::allows('cancel', $proposal))
            ->requiresConfirmation()->modalHeading('Cancelar a proposta e encerrar a negociação?')
            ->modalDescription('O cancelamento é definitivo para todas as revisões. Os links públicos serão revogados e os envios pendentes serão cancelados. O histórico e as devoluções permanecerão disponíveis.')
            ->schema([
                Textarea::make('reason')->label('Justificativa')->required()->maxLength(2000)->rows(3)
                    ->placeholder('Informe por que a negociação foi encerrada.'),
            ])
            ->modalSubmitActionLabel('Cancelar proposta')->modalCancelActionLabel('Voltar')
            ->action(function (Action $action, array $data, Schema $schema) use ($proposal, $returnUrl) {
                try {
                    app(CancelProposal::class)->execute(auth()->user(), $proposal, $data['reason']);
                } catch (ValidationException $failure) {
                    if (isset($failure->errors()['reason'])) {
                        throw FormErrors::forSchema($failure, $schema);
                    }
                    Notification::make()->danger()->persistent()->title('Confira a proposta')->body($failure->getMessage())->send();
                    $action->halt();
                } catch (AuthorizationException|ModelNotFoundException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Não foi possível cancelar a proposta')
                        ->body('Atualize a página e tente novamente.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Proposta cancelada')->send();
                $action->redirect($returnUrl);
            });
    }
}
