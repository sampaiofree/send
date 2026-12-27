<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Support\StartServiceCase;
use App\Models\ServiceCase;
use App\Services\Company\CompanyReadiness;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateCustomerRequest extends CreateRecord
{
    use SavesRequestDraft;

    protected static string $resource = CustomerRequestResource::class;

    protected static ?string $title = 'Nova solicitação';

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $registrationKey;

    public function getTitle(): string
    {
        return ServiceCase::navigation() ? 'Novo atendimento' : 'Nova solicitação';
    }

    protected function fillForm(): void
    {
        if (! app(CompanyReadiness::class)->canStart()) {
            StartServiceCase::notify();
            $this->redirect(Overview::getUrl());

            return;
        }

        parent::fillForm();
    }

    protected function beforeFill(): void
    {
        $this->registrationKey = (string) Str::uuid();
    }

    protected function getCreatedNotificationTitle(): string
    {
        return ServiceCase::navigation() ? 'Atendimento criado' : $this->successTitle('Solicitação registrada');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveDraft($data);
    }
}
