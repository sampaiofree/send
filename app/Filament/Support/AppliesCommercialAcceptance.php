<?php

namespace App\Filament\Support;

use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Models\WorkOrder;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait AppliesCommercialAcceptance
{
    protected function pendingAcceptance(WorkOrder $order): bool
    {
        if ($order->operational_status === WorkOrderStatus::Cancelled) {
            return false;
        }
        $acceptance = $order->latestCommercialAcceptance()->first();
        if (! $acceptance) {
            return false;
        }
        $application = $acceptance->latestApplication;

        return ! $application || $application->revision->status === 'abandoned'
            || ($application->revision->status === 'draft' && ! ProposalOperationalPlan::matches($application->revision, $acceptance->proposalRevision));
    }

    protected function commercialAction(WorkOrder $order): Action
    {
        return Action::make('applyCommercial')->label('Aplicar aceite comercial')->icon('heroicon-o-link')
            ->visible(fn () => $this->pendingAcceptance($order) && Gate::allows($order->operational_status === WorkOrderStatus::Planning ? 'update' : 'revise', $order))
            ->authorize(fn () => Gate::allows($order->operational_status === WorkOrderStatus::Planning ? 'update' : 'revise', $order))
            ->requiresConfirmation()->modalHeading('Aplicar o planejamento comercial aprovado?')
            ->modalDescription('O planejamento e as responsabilidades do rascunho serão ajustados à proposta aprovada. As execuções, os recebimentos e as revisões liberadas serão preservados.')
            ->modalSubmitActionLabel('Aplicar')
            ->schema([Hidden::make('acceptance_id')->default(fn () => $order->latestCommercialAcceptance()->value('id'))])
            ->action(function (Action $action, array $data) use ($order) {
                try {
                    $revision = app(ApplyCommercialAcceptance::class)->execute(Filament::auth()->user(), $order, (int) $data['acceptance_id']);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Planejamento comercial pendente')->body($failure->getMessage())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Planejamento comercial aplicado')->send();
                $this->redirect($revision->revision_no > 0
                    ? WorkOrderResource::getUrl('revision', ['record' => $order, 'revision' => $revision->id])
                    : (ServiceCaseResource::forSource($order, 'os') ?? WorkOrderResource::getUrl('view', ['record' => $order])));
            });
    }
}
