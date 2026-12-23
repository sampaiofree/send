<?php

namespace App\Filament\Support;

use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Models\ServiceCase;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

abstract class AuthorizedListRecords extends ListRecords
{
    use RendersPermissionSnapshot;

    public function mount(): void
    {
        parent::mount();
        $area = match (static::getResource()) {
            CustomerRequestResource::class => 'request',
            ProposalResource::class => 'commercial',
            WorkOrderResource::class => 'operation',
            default => null,
        };
        if (! $area || ! ServiceCase::navigation()) {
            return;
        }
        $args = request()->only(['search']);
        $filters = request()->query('filters', []);
        $value = match ($area) {
            'request' => request()->query('tab'),
            'commercial' => data_get($filters, 'status.value'),
            'operation' => data_get($filters, 'active_orders.isActive') ? 'active' : data_get($filters, 'operational_status.value'),
        };
        if ($area === 'request' && in_array($value, ['pending', 'awaiting_proposal'], true)) {
            if (ProposalResource::canViewAny()) {
                $area = 'queue';
            } else {
                $value = 'draft';
            }
        }
        if (is_string($value) && $value !== 'all') {
            $args['filters'][$area] = ['value' => $value];
        }
        if ($area === 'operation' && data_get($filters, 'pending_discrepancies.isActive')) {
            $args['filters']['pending_discrepancies'] = ['isActive' => true];
        }
        $this->redirect(ServiceCaseResource::getUrl('index', $args));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function registrationDrawer(string $name, string $heading, string $submit, string $icon): Action
    {
        return DrawerDiscard::protect(
            Action::make($name)->label($heading)->icon('heroicon-m-plus')
                ->slideOver()->modalWidth(Width::TwoExtraLarge)->modalIcon($icon)
                ->stickyModalHeader()->stickyModalFooter()->modalHeading($heading)
                ->modalSubmitActionLabel($submit)->extraModalWindowAttributes(['class' => 'send-registration', 'novalidate' => true]),
            'Descartar alterações?', 'Os dados não salvos deste painel serão perdidos.', 'Descartar alterações',
        )
            // Filament warns on every mounted action. Use the same snapshot as Cancel for these list drawers.
            ->unsavedChangesAlert(false)
            ->extraModalWindowAttributes([
                'x-on:beforeunload.window' => 'if ($wire.mountedActions[registrationIndex] && initialRegistration !== JSON.stringify($wire.mountedActions[registrationIndex].data)) { $event.preventDefault(); $event.returnValue = true }',
            ], merge: true);
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canViewAny(), 403);
    }
}
