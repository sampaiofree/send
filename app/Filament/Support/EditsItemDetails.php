<?php

namespace App\Filament\Support;

use App\Filament\Resources\ProposalResource;
use Filament\Actions\Action;
use Livewire\Attributes\Locked;

trait EditsItemDetails
{
    // Keep the original row, including its schema version, across reactive equipment changes.
    #[Locked]
    public ?array $originalItem = null;

    private function itemDrawerId(string $key): string
    {
        return ! empty($this->caseItemsOnly) ? 'case-item-drawer' : "details-$key";
    }

    private function itemValidationNotificationId(): string
    {
        return 'item-validation-'.$this->getId();
    }

    private function closeItemDrawer(string $key): void
    {
        if (! empty($this->caseItemsOnly)) {
            $this->dispatch('close-notification', id: $this->itemValidationNotificationId());
        }
        $this->dispatch('close-modal', id: $this->itemDrawerId($key));
    }

    public function openItemDetails(string $key): void
    {
        $this->authorizeAccess();
        if ($this->originalItem || ! isset($this->data['items'][$key])) {
            return;
        }

        $this->originalItem = ['key' => $key, 'row' => $this->data['items'][$key]];
        if (property_exists($this, 'suggestedItems')) {
            $this->originalItem['suggestions'] = $this->suggestedItems[$key] ?? null;
        }
        $this->dispatch('open-modal', id: $this->itemDrawerId($key));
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

        $this->restoreOriginalItem();
    }

    private function restoreOriginalItem(): void
    {
        $key = $this->originalItem['key'];
        if (array_key_exists('suggestions', $this->originalItem)) {
            if ($this->originalItem['suggestions'] === null) {
                unset($this->suggestedItems[$key]);
            } else {
                $this->suggestedItems[$key] = $this->originalItem['suggestions'];
            }
        }
        if ($this->originalItem['new'] ?? false) {
            unset($this->data['items'][$key]);
        } elseif (isset($this->data['items'][$key])) {
            $this->data['items'][$key] = $this->originalItem['row'];
        }
        $this->finishItemDetails($key);
    }

    public function applyItemDetails(): void
    {
        $this->authorizeAccess();
        if (! $this->originalItem) {
            return;
        }

        $key = $this->originalItem['key'];
        if (static::getResource() === ProposalResource::class) {
            $this->validateOnly("data.items.$key.classification_hint");
        }
        if (($this->data['items'][$key]['price_choice'] ?? null) === 'pending') {
            $this->addError("data.items.$key.unit_price", 'Confirme se deseja manter o valor negociado ou informe um novo preço.');

            return;
        }
        $this->finishItemDetails($key);
    }

    private function finishItemDetails(string $key): void
    {
        foreach (array_keys($this->getErrorBag()->get("data.items.$key.*")) as $path) {
            $field = str($path)->after("data.items.$key.")->toString();
            if (data_get($this->originalItem['row'], $field) !== data_get($this->data['items'][$key] ?? [], $field)) {
                $this->resetValidation($path);
            }
        }
        $this->originalItem = null;
        $this->closeItemDrawer($key);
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
                $this->authorizeAccess();
                $this->restoreOriginalItem();
            });
    }
}
