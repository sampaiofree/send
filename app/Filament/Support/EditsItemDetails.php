<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Livewire\Attributes\Locked;

trait EditsItemDetails
{
    // Keep the original row, including its schema version, across reactive equipment changes.
    #[Locked]
    public ?array $originalItem = null;

    public function openItemDetails(string $key): void
    {
        $this->authorizeAccess();
        if ($this->originalItem || ! isset($this->data['items'][$key])) {
            return;
        }

        $this->originalItem = ['key' => $key, 'row' => $this->data['items'][$key]];
        $this->dispatch('open-modal', id: "details-$key");
    }

    public function cancelItemDetails(): void
    {
        $this->authorizeAccess();
        $key = $this->originalItem['key'] ?? null;
        if ($key === null) {
            return;
        }

        if (($this->data['items'][$key] ?? null) !== $this->originalItem['row']) {
            // Mounting a Filament confirmation resets all errors, including unrelated rows.
            $errors = $this->getErrorBag();
            $this->mountAction('discardItemDetails');
            $this->setErrorBag($errors);

            return;
        }

        $this->applyItemDetails();
    }

    public function applyItemDetails(): void
    {
        $this->authorizeAccess();
        if (! $this->originalItem) {
            return;
        }

        $key = $this->originalItem['key'];
        foreach (array_keys($this->getErrorBag()->get("data.items.$key.*")) as $path) {
            $field = str($path)->after("data.items.$key.")->toString();
            if (data_get($this->originalItem['row'], $field) !== data_get($this->data['items'][$key] ?? [], $field)) {
                $this->resetValidation($path);
            }
        }
        $this->originalItem = null;
        $this->dispatch('close-modal', id: "details-$key");
    }

    public function discardItemDetailsAction(): Action
    {
        return Action::make('discardItemDetails')->requiresConfirmation()->color('danger')
            ->modalHeading('Descartar alterações do item?')
            ->modalDescription('Os detalhes voltarão ao que estava preenchido ao abrir o painel. Os demais itens serão mantidos.')
            ->modalSubmitActionLabel('Descartar alterações')->modalCancelActionLabel('Continuar editando')
            ->action(function () {
                if (! $this->originalItem) {
                    return;
                }
                $key = $this->originalItem['key'];
                if (isset($this->data['items'][$key])) {
                    $this->data['items'][$key] = $this->originalItem['row'];
                }
                $this->applyItemDetails();
            });
    }
}
