<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

final class DrawerDiscard
{
    public static function protect(Action $action, string $heading, string $description, string $submitLabel, string $discardName = 'discardRegistration'): Action
    {
        return $action->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->modalCancelAction(fn (Action $cancel) => $cancel->alpineClickHandler("\$dispatch('close-modal')"))
            ->extraModalWindowAttributes(fn (Action $parent) => [
                'x-data' => '{ registrationIndex: '.(int) $parent->getNestingIndex().', initialRegistration: null }',
                'x-init' => 'initialRegistration = JSON.stringify($wire.mountedActions[registrationIndex]?.data)',
                'x-on:close-modal.stop' => "initialRegistration === JSON.stringify(\$wire.mountedActions[registrationIndex]?.data) ? close() : \$wire.mountAction('".$discardName."')",
            ], merge: true)
            ->registerModalActions([
                Action::make($discardName)->requiresConfirmation()->color('danger')
                    ->modalHeading($heading)->modalDescription($description)
                    ->modalSubmitActionLabel($submitLabel)->modalCancelActionLabel('Continuar editando')
                    ->cancelParentActions($action->getName())->action(fn () => null),
            ]);
    }
}
