<?php

namespace App\Filament\Resources\CustomerRequestResource\Pages;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\FormErrors;
use App\Filament\Support\StartServiceCase;
use App\Models\CustomerRequest;
use App\Models\ServiceCase;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

trait SavesRequestDraft
{
    use EditsItemDetails;
    use SelectsRequestEquipment;

    #[Locked]
    public array $savedItemIds = [];

    private ?string $nextStep = null;

    private ?int $generatedProposalId = null;

    public function getFormActionsContentComponent(): Component
    {
        return parent::getFormActionsContentComponent()->extraAttributes([
            'wire:loading.attr' => 'inert',
            'wire:target' => 'create,save,saveAndGenerate,saveAndSubmit',
        ]);
    }

    private function editsCaseDetails(): bool
    {
        return $this instanceof EditCustomerRequest && $this->caseDetailsOnly;
    }

    protected function getFormActions(): array
    {
        if ($this instanceof CreateCustomerRequest && ServiceCase::navigation()) {
            return [
                $this->getSubmitFormAction()->label('Salvar e ir para Equipamentos e serviços'),
                $this->getCancelFormAction(),
            ];
        }

        if ($this->editsCaseDetails()) {
            return [$this->getSubmitFormAction()->label('Salvar')];
        }

        $pricing = $this->getRecord()?->status === CustomerRequestStatus::AwaitingProposal;
        $generate = ! ServiceCase::navigation() && Gate::allows('generateProposal', CustomerRequest::class);
        $actions = [];
        if ($generate) {
            $actions[] = Action::make('saveAndGenerate')->label('Salvar e gerar proposta')
                ->icon('heroicon-o-document-plus')->action('saveAndGenerate');
        }
        if (! $pricing) {
            $actions[] = Action::make('saveAndSubmit')->label('Encaminhar ao comercial')
                ->outlined()->action('saveAndSubmit');
        }
        $actions[] = $this->getSubmitFormAction()->label($pricing ? 'Salvar alterações' : 'Salvar rascunho')
            ->color($generate ? 'gray' : 'primary');
        $actions[] = $this->getCancelFormAction();

        return $actions;
    }

    #[Exposed]
    public function saveAndGenerate(): void
    {
        abort_if(ServiceCase::navigation(), 403);
        Gate::authorize('generateProposal', CustomerRequest::class);
        $this->saveWithStep('generate');
    }

    #[Exposed]
    public function saveAndSubmit(): void
    {
        if ($request = $this->getRecord()) {
            Gate::authorize('update', $request);
        }
        $this->saveWithStep('submit');
    }

    // Keep Filament's form validation, saving events, unsaved changes guard and redirect lifecycle.
    private function saveWithStep(string $step): void
    {
        abort_if($this instanceof CreateCustomerRequest && ServiceCase::navigation(), 403);
        abort_if($this->editsCaseDetails(), 403);
        $this->nextStep = $step;
        try {
            $this instanceof CreateCustomerRequest ? $this->create() : $this->save();
        } finally {
            $this->nextStep = null;
        }
    }

    private function successTitle(string $default): string
    {
        return match ($this->nextStep) {
            'generate' => 'Proposta criada em rascunho',
            'submit' => 'Solicitação encaminhada',
            default => $default,
        };
    }

    private function saveDraft(array $data, ?CustomerRequest $request = null, ?int $version = null): CustomerRequest
    {
        try {
            if ($this instanceof CreateCustomerRequest && ServiceCase::navigation()) {
                return app(ManageCustomerRequests::class)->startCase(Filament::auth()->user(), $data, $this->registrationKey);
            }

            if ($this->editsCaseDetails()) {
                return app(ManageCustomerRequests::class)->saveCaseDetails(Filament::auth()->user(), $request, $version, $data);
            }

            if ($request && ServiceCase::navigation()) {
                $data['desired_date'] = $request->desired_date?->toDateString();
            }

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
                unset($row['kind']);
                if ($this->nextStep !== 'generate') {
                    unset($row['proposal_asset_type_id']);
                }
                if (filled($row['measurement_range'] ?? null) && ! in_array((int) ($row['id'] ?? 0), $this->legacyRanges, true)) {
                    throw ValidationException::withMessages(["items.$index.description" => 'Use as instruções para registrar a faixa solicitada.']);
                }
            }
            unset($row);

            $actor = Filament::auth()->user();
            $key = $this->registrationKey ?? null;
            if ($this->nextStep === 'generate') {
                $converted = app(ConvertCustomerRequest::class)->saveAndGenerate($actor, $data, $request, $version, $key);
                $this->generatedProposalId = $converted->proposals->sole()->id;

                return $converted;
            }

            $manage = app(ManageCustomerRequests::class);
            if ($this->nextStep === 'submit') {
                return $manage->saveAndSubmit($actor, $data, $request, $version, $key);
            }
            if ($request?->status === CustomerRequestStatus::AwaitingProposal) {
                $items = array_map(fn ($row) => Arr::only($row, ['id', 'service_id', 'negotiated_price', 'planned_mode']), $data['items']);

                return $manage->price($actor, $request, $version, $items);
            }

            return $manage->save($actor, $data, $request, $version, $key);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['setup'])) {
                StartServiceCase::notify(preserveForm: true);
                $this->halt();
            }
            if ($this->editsCaseDetails() && $failure->validator->errors()->hasAny(['items', 'items.*'])) {
                Notification::make()->danger()->persistent()->title('Confira a aba Equipamentos e serviços')->body($failure->getMessage())->send();
                $this->halt();
            }
            if ($general = Arr::only($failure->errors(), ['registration_key', 'source'])) {
                Notification::make()->danger()->persistent()->title('Confira a solicitação')->body(Arr::first($general)[0])->send();
                $this->halt();
            }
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
        $tab = $this instanceof CreateCustomerRequest ? 'itens' : $this->caseTab;
        if ($url = ServiceCaseResource::forSource($this->record, $tab)) {
            return $url;
        }
        if ($this->generatedProposalId) {
            return ProposalResource::getUrl('edit', ['record' => $this->generatedProposalId]);
        }

        return CustomerRequestResource::getUrl('view', ['record' => $this->record]);
    }
}
