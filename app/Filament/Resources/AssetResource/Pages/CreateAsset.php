<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\FormErrors;
use App\Models\Customer;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

class CreateAsset extends CreateRecord
{
    protected static string $resource = AssetResource::class;

    protected static bool $canCreateAnother = false;

    #[Url(as: 'customer')]
    public ?int $customerId = null;

    protected function fillForm(): void
    {
        parent::fillForm();

        if ($this->customerId !== null) {
            $customer = Customer::query()->where('active', true)->findOrFail($this->customerId);
            $this->data['customer_id'] = $customer->id;
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveAsset::class)->execute(Filament::auth()->user(), null, $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
    }
}
