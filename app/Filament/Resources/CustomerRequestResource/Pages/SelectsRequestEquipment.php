<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Enums\AssetStatus;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\CaseItemFields;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\ServiceCase;
use App\Services\CustomerRequests\RequestEquipment;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Locked;

trait SelectsRequestEquipment
{
    #[Locked]
    public array $equipmentVersions = [];

    #[Locked]
    public array $legacyRanges = [];

    #[Locked]
    public array $suggestedItems = [];

    #[Locked]
    public ?array $pendingSelection = null;

    #[Unexposed]
    public function selectEquipment(Field $component, mixed $old, mixed $state): void
    {
        if ((string) $old === (string) $state) {
            return;
        }
        $field = $component->getName();
        $key = $field === 'customer_id' ? null : str($component->getStatePath())->after('data.items.')->before('.')->toString();
        $change = [$key, $field, $state];
        $rows = $this->data['items'] ?? [];
        $affected = $key === null ? $rows : [$rows[$key]];
        $discard = $key === null && $old && ($this->data['customer_contact_id'] || $this->data['customer_location_id']);
        foreach ($affected as $row) {
            $discard = $discard || collect($row['equipment_data'] ?? [])->contains(fn ($value) => filled($value))
                || filled($row['tag'] ?? null) || ($key === null && (filled($row['asset_id'] ?? null) || filled($row['customer_location_id'] ?? null)))
                || ($field === 'asset_id' && $state && (float) str_replace(',', '.', (string) ($row['quantity'] ?? 1)) !== 1.0);
        }
        if ($discard && ($key !== null || $old)) {
            $component->state($old);
            $this->pendingSelection = $change;
            if ($this->getMountedAction()) {
                // Finish a quick registration drawer before opening the confirmation.
                $this->js("\$wire.mountAction('replaceEquipment')");
            } else {
                $this->mountAction('replaceEquipment');
            }

            return;
        }
        if ($field !== 'customer_id' || $old || ServiceCase::navigation()) {
            $this->applySelection(...$change);
        }
    }

    public function replaceEquipmentAction(): Action
    {
        $customer = fn () => ($this->pendingSelection[1] ?? null) === 'customer_id';

        return Action::make('replaceEquipment')->requiresConfirmation()->color('danger')
            ->modalHeading(fn () => $customer() ? 'Trocar o cliente?' : 'Substituir os dados do equipamento?')
            ->modalDescription(fn () => match (true) {
                ! $customer() => 'A TAG e os dados do equipamento deste item serão substituídos. Um equipamento identificado usa quantidade 1. As instruções serão mantidas.',
                ServiceCase::navigation() => 'O solicitante e a unidade do cliente atual serão removidos. As informações do atendimento serão mantidas.',
                default => 'O contato, a unidade, os equipamentos, as TAGs e os dados coletados serão limpos. As descrições e instruções serão mantidas.',
            })
            ->modalSubmitActionLabel('Confirmar troca')->modalCancelActionLabel('Cancelar')
            ->action(function () {
                if ($this->pendingSelection) {
                    $this->applySelection(...$this->pendingSelection);
                    $this->pendingSelection = null;
                }
            });
    }

    private function applySelection(?string $key, string $field, mixed $state): void
    {
        $this->authorizeAccess();
        $this->applyEquipment($key, $field, $state);
        if ($key !== null && ! empty($this->caseItemsOnly) && isset($this->data['items'][$key])) {
            CaseItemFields::syncService($this->form->getComponentByStatePath("items.$key.$field", withHidden: true));
        }
    }

    private function applyEquipment(?string $key, string $field, mixed $state): void
    {
        if ($field === 'customer_id') {
            if ($this->getRecord()) {
                return;
            }
            $this->data['customer_id'] = $state;
            $this->data['customer_contact_id'] = $this->data['customer_location_id'] = null;
            if (ServiceCase::navigation()) {
                $contacts = filled($state) ? $this->form->getComponentByStatePath('customer_contact_id')->getOptions() : [];
                $this->data['customer_contact_id'] = count($contacts) === 1 ? array_key_first($contacts) : null;

                return;
            }
            foreach (array_keys($this->data['items'] ?? []) as $index) {
                $row = &$this->data['items'][$index];
                if (! empty($row['asset_id'])) {
                    $row['asset_type_version_id'] = null;
                }
                $row['customer_location_id'] = $row['asset_id'] = $row['tag'] = null;
                $row['equipment_data'] = [];
            }
            $this->suggestedItems = [];

            return;
        }
        if (! isset($this->data['items'][$key])) {
            return;
        }
        $row = &$this->data['items'][$key];
        if ($field === 'kind') {
            $row['kind'] = $state;
            $state = null;
        }
        $saved = isset($row['id']) ? $this->getRecord()?->items->find($row['id']) : null;
        if ($saved && $state && (int) $state === $saved->$field) {
            // Returning to the original selection restores its historical version, even for legacy items.
            $row = array_replace($row, $saved->only('asset_id', 'asset_type_id', 'asset_type_version_id', 'tag'));
            $row['equipment_data'] = AssetResource::formSpecifications($saved->equipment_data ?? []);
            if ($saved->asset_id) {
                $row['quantity'] = '1';
            }
            unset($this->suggestedItems[$key]);

            return;
        }
        $asset = $type = null;
        if ($state && $field === 'asset_id') {
            $asset = Asset::query()->where('customer_id', $this->getRecord()?->customer_id ?? $this->data['customer_id'])->where('status', AssetStatus::Active)
                ->with(['schemaVersion', 'assetType.currentVersion'])
                ->find((int) $state, ['id', 'asset_type_id', 'asset_type_version_id', 'manufacturer', 'model', 'specifications']);
            $type = $asset?->assetType;
        } elseif ($state) {
            $type = AssetType::query()->with('currentVersion')->find((int) $state);
        }
        $version = $type?->active ? $type->currentVersion : null;
        if ($version) {
            $this->equipmentVersions[$version->id] = $type->id;
        }
        $row['asset_id'] = $field === 'asset_id' ? $state : null;
        $row['asset_type_id'] = $field === 'asset_type_id' ? $state : null;
        $row['asset_type_version_id'] = $version?->id;
        $row['equipment_data'] = [];
        $row['tag'] = null;
        unset($this->suggestedItems[$key]);
        if ($asset && $version) {
            $row['quantity'] = '1';
            [$values, $confirm] = app(RequestEquipment::class)->suggestions($version, $asset);
            $row['equipment_data'] = AssetResource::formSpecifications($values);
            $this->suggestedItems[$key] = array_keys($values);
            if ($confirm) {
                Notification::make()->warning()->persistent()->title('Confirme os dados com o cliente')
                    ->body('A versão atual não permite copiar '.implode(', ', $confirm).'.')->send();
            }
        }
    }
}
