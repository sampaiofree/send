<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\Proposals\SaveProposalDraft;
use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\FormErrors;
use App\Filament\Support\StartServiceCase;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Services\Company\CompanyReadiness;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class CreateProposal extends CreateRecord
{
    use EditsItemDetails;

    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Nova proposta';

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $openedAssetLocation = '';

    #[Locked]
    public ?int $sourceRequestId = null;

    #[Locked]
    public int $sourceVersion;

    #[Locked]
    public string $directKey;

    #[Locked]
    public array $sourceItems = [];

    public function mount(?int $proposalCaseId = null): void
    {
        abort_if($proposalCaseId, 403);
        parent::mount();
    }

    protected function fillForm(): void
    {
        $this->sourceRequestId = request()->integer('source_request');
        abort_if($this->sourceRequestId && ServiceCase::navigation(), 403);
        if (! $this->sourceRequestId && ServiceCase::navigation()) {
            if (! app(CompanyReadiness::class)->canStart()) {
                StartServiceCase::notify();
                $this->redirect(Overview::getUrl());

                return;
            }
            $this->directKey = (string) Str::uuid();
            parent::fillForm();
            $this->form->fill(TenantSetting::proposalDefaults() + $this->data);
            $this->rememberData();

            return;
        }
        abort_unless($this->sourceRequestId > 0, 403);
        parent::fillForm();
        $source = app(ConvertCustomerRequest::class)->prepare(Filament::auth()->user(), $this->sourceRequestId);
        $this->sourceVersion = $source['source_version'];
        unset($source['source_version']);
        $this->form->fill($source + $this->data);
        foreach ($this->data['items'] as $key => $line) {
            $this->sourceItems[$key] = $line['source_request_item_id'];
        }
        $this->rememberData();
    }

    public function getSubheading(): ?string
    {
        if (! $this->sourceRequestId) {
            return 'Novo atendimento · Proposta direta';
        }

        return 'Solicitação #'.$this->sourceRequestId.' · Complete os itens e confira os valores. A conversão ocorre ao salvar o rascunho.';
    }

    protected function getHeaderActions(): array
    {
        if (! $this->sourceRequestId || ! CustomerRequestResource::canViewAny()) {
            return [];
        }

        return [
            Action::make('sourceRequest')->label('Consultar solicitação e anexos')->color('gray')
                ->icon('heroicon-o-arrow-top-right-on-square')->openUrlInNewTab()
                ->url(CustomerRequestResource::getUrl('view', ['record' => $this->sourceRequestId])),
        ];
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar rascunho');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Proposta salva';
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            abort_if($this->sourceRequestId && ServiceCase::navigation(), 403);
            if (! $this->sourceRequestId && ServiceCase::navigation()) {
                return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), ['registration_key' => $this->directKey] + ProposalResource::normalize($data));
            }
            foreach (array_keys($this->data['items'] ?? []) as $index => $key) {
                if ((int) ($data['items'][$index]['source_request_item_id'] ?? 0) !== (int) ($this->sourceItems[$key] ?? 0)) {
                    throw ValidationException::withMessages(["items.$index.service_id" => 'O vínculo com a solicitação mudou. Reabra a proposta.']);
                }
            }

            return app(ConvertCustomerRequest::class)->execute(Filament::auth()->user(), $this->sourceRequestId, ['source_version' => $this->sourceVersion] + ProposalResource::normalize($data));
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['setup'])) {
                StartServiceCase::notify(preserveForm: true);
                $this->halt();
            }
            if (isset($failure->errors()['source'])) {
                Notification::make()->danger()->persistent()->title('Conversão indisponível')->body($failure->errors()['source'][0])->send();
                $this->halt();
            }
            throw FormErrors::forSchema($failure, $this->form);
        } catch (Throwable $failure) {
            if ($failure instanceof AuthorizationException) {
                throw $failure;
            }
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível converter')->body('Consulte a solicitação antes de tentar novamente.')->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($url = ServiceCaseResource::forSource($this->record)) {
            return $url;
        }

        return ProposalResource::getUrl('view', ['record' => $this->record]);
    }
}
