<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\Proposals\SaveProposalDraft;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Support\FormErrors;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class CreateProposal extends CreateRecord
{
    protected static string $resource = ProposalResource::class;

    protected static ?string $title = 'Nova proposta';

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $openedAssetLocation = '';

    #[Locked]
    public ?int $sourceRequestId = null;

    #[Locked]
    public array $sourceItems = [];

    protected function fillForm(): void
    {
        $this->sourceRequestId = request()->integer('source_request') ?: null;
        parent::fillForm();
        if ($this->sourceRequestId) {
            $source = app(ConvertCustomerRequest::class)->prepare(Filament::auth()->user(), $this->sourceRequestId);
            $this->form->fill($source + $this->data);
            foreach ($this->data['items'] as $key => $line) {
                $this->sourceItems[$key] = $line['source_request_item_id'];
            }
            $this->rememberData();
        }
    }

    public function getSubheading(): ?string
    {
        return $this->sourceRequestId ? 'Solicitação #'.$this->sourceRequestId.' · Complete os itens e confira os valores. A conversão ocorre ao salvar o rascunho.' : null;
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
            if ($this->sourceRequestId) {
                foreach (array_keys($this->data['items'] ?? []) as $index => $key) {
                    if ((int) ($data['items'][$index]['source_request_item_id'] ?? 0) !== (int) ($this->sourceItems[$key] ?? 0)) {
                        throw ValidationException::withMessages(["items.$index.service_id" => 'O vínculo com a solicitação mudou. Reabra a proposta.']);
                    }
                }

                return app(ConvertCustomerRequest::class)->execute(Filament::auth()->user(), $this->sourceRequestId, ProposalResource::normalize($data));
            }

            return app(SaveProposalDraft::class)->execute(Filament::auth()->user(), ProposalResource::normalize($data));
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['source'])) {
                Notification::make()->danger()->persistent()->title('Conversão indisponível')->body($failure->errors()['source'][0])->send();
                $this->halt();
            }
            if (isset($failure->errors()['registration_key'])) {
                Notification::make()->danger()->persistent()->title('Não foi possível salvar')->body($failure->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($failure, $this->form);
        } catch (Throwable $failure) {
            if (! $this->sourceRequestId || $failure instanceof AuthorizationException) {
                throw $failure;
            }
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível converter')->body('Consulte a solicitação antes de tentar novamente.')->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return ProposalResource::getUrl('view', ['record' => $this->record]);
    }
}
