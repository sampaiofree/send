<?php

namespace App\Filament\Resources\ProposalResource;

use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Models\Proposal;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Throwable;

final class DraftEditor
{
    public static function url(Proposal $record): string
    {
        return ServiceCaseResource::forSource($record, 'proposta') ?? ProposalResource::getUrl('edit', ['record' => $record]);
    }

    public static function action(): Action
    {
        return Action::make('edit')->label('Editar rascunho')->icon('heroicon-o-pencil-square')
            ->authorize('update')
            ->action(function (Action $action, Proposal $record) {
                if (self::prepare($record) !== null) {
                    $action->redirect(self::url($record));
                }
            });
    }

    /**
     * Check on click, then read again on the edit request so the form never trusts a previous snapshot.
     *
     * @return array{data: array, fingerprint: string, originRequestId: ?int}|null
     */
    public static function prepare(Proposal $record, bool $revisionCreated = false): ?array
    {
        try {
            return [
                'data' => $record->draftData(),
                'fingerprint' => $record->fingerprint(),
                'originRequestId' => CustomerRequestResource::canViewAny()
                    ? $record->customerRequests()->value('customer_requests.id')
                    : null,
            ];
        } catch (AuthorizationException|ModelNotFoundException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()
                ->title('Não foi possível abrir o rascunho')
                ->body($revisionCreated
                    ? 'A revisão foi criada. Tente abri-la novamente em Editar rascunho.'
                    : 'Tente novamente em instantes. Se o problema continuar, contate o suporte.')
                ->send();

            return null;
        }
    }
}
