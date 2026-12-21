<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\FormErrors;
use App\Models\CustomerRequest;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

trait SavesRequestDraft
{
    use EditsItemDetails;
    use SelectsRequestEquipment;

    #[Locked]
    public array $savedItemIds = [];

    private function saveDraft(array $data, ?CustomerRequest $request = null, ?int $version = null): CustomerRequest
    {
        try {
            // Inspect raw keys too. Filament prunes unknown and hidden controls on dehydration.
            $rows = $this->data['items'] ?? [];
            $keys = array_keys($rows);
            $data['items'] = array_values($data['items'] ?? []);
            foreach ($data['items'] as $index => &$row) {
                $key = $keys[$index];
                $raw = $rows[$key];
                if ((int) ($raw['id'] ?? 0) !== (int) ($this->savedItemIds[$key] ?? 0)) {
                    throw ValidationException::withMessages(["items.$index.description" => 'O vínculo do item foi alterado. Reabra a solicitação.']);
                }
                $row['equipment_data'] = $raw['equipment_data'] ?? [];
                $row += $raw;
                if (filled($row['measurement_range'] ?? null) && ! in_array((int) ($row['id'] ?? 0), $this->legacyRanges, true)) {
                    throw ValidationException::withMessages(["items.$index.description" => 'Use as instruções para registrar a faixa solicitada.']);
                }
            }
            unset($row);

            return app(ManageCustomerRequests::class)->save(Filament::auth()->user(), $data, $request, $version);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['version'])) {
                Notification::make()->danger()->persistent()->title('Rascunho desatualizado')->body($failure->errors()['version'][0])->send();
                $this->halt();
            }
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw FormErrors::forSchema($failure, $this->form);
        } catch (AuthorizationException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível salvar')->body('Confira os dados da solicitação e tente novamente.')->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return CustomerRequestResource::getUrl('view', ['record' => $this->record]);
    }
}
