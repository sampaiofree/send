<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

final class DrawerDiscard
{
    public static function protect(Action $action, string $heading, string $description, string $submitLabel, string $discardName = 'discardRegistration', bool $localCredential = false): Action
    {
        return $action->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->modalCancelAction(fn (Action $action) => $action->alpineClickHandler("\$dispatch('close-modal')"))
            ->extraModalWindowAttributes(fn (Action $parent) => [
                'x-data' => '{ registrationIndex: '.(int) $parent->getNestingIndex().', initialRegistration: null, credentialChanged: false, submitting: false }',
                'x-init' => 'initialRegistration = JSON.stringify($wire.mountedActions[registrationIndex]?.data)',
                'x-on:close-modal.stop' => "!credentialChanged && initialRegistration === JSON.stringify(\$wire.mountedActions[registrationIndex]?.data) ? close() : \$wire.mountAction('".$discardName."')",
                ...($localCredential ? [
                    'data-local-credential' => true,
                    'x-bind:data-pending' => "credentialChanged || initialRegistration !== JSON.stringify(\$wire.mountedActions[registrationIndex]?.data) ? 'yes' : 'no'",
                ] : []),
            ], merge: true)
            ->registerModalActions([
                Action::make($discardName)->requiresConfirmation()->color('danger')
                    ->modalHeading($heading)->modalDescription($description)
                    ->modalSubmitActionLabel($submitLabel)->modalCancelActionLabel('Continuar editando')
                    ->cancelParentActions($action->getName())->action(fn () => null),
            ]);
    }
}
