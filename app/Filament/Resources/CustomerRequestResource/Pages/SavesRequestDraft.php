<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Support\FormErrors;
use App\Models\CustomerRequest;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Throwable;

trait SavesRequestDraft
{
    private function saveDraft(array $data, ?CustomerRequest $request = null, ?int $version = null): CustomerRequest
    {
        try {
            $data['items'] = array_values($data['items'] ?? []);

            return app(ManageCustomerRequests::class)->save(Filament::auth()->user(), $data, $request, $version);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['version'])) {
                Notification::make()->danger()->persistent()->title('Rascunho desatualizado')->body($failure->errors()['version'][0])->send();
                $this->halt();
            }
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
