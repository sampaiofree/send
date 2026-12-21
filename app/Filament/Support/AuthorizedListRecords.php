<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

abstract class AuthorizedListRecords extends ListRecords
{
    use RendersPermissionSnapshot;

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
