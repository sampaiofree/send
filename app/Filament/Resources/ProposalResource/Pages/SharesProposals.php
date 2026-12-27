<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\SendProposal;
use App\Actions\Proposals\ShareProposal;
use App\Enums\IntegrationChannel as Channel;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationFields;
use App\Models\CommunicationDelivery;
use App\Models\ProposalShareLink;
use App\Models\TenantSetting;
use App\Services\Proposals\ProposalChannels;
use App\Services\Proposals\ProposalMessage;
use App\Services\Proposals\ProposalRecipients;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Throwable;

trait SharesProposals
{
    use HasUnsavedDataChangesAlert,WithPagination;

    #[Locked]
    public array $composition = [];

    #[Locked]
    public ?int $revoking = null;

    #[Locked]
    public ?string $reviewSignature = null;

    public array $historyFilters = ['revision' => '', 'channel' => '', 'status' => ''];

    private array $reviewRows = [];

    protected function inlineDelivery(): bool
    {
        return false;
    }

    public function updatingMountedActions(): void
    {
        if (($this->mountedActions[0]['name'] ?? null) === 'sendProposal') {
            Gate::authorize('share', $this->record);
            $this->reviewSignature = null;
        }
    }

    public function updatedHistoryFilters(): void
    {
        Gate::authorize('deliveryHistory', $this->record);
        $this->resetPage('deliveries');
    }

    protected function history()
    {
        Gate::authorize('deliveryHistory', $this->record);
        $filters = $this->historyFilters;

        return CommunicationDelivery::query()->whereHas('batch.document', fn ($q) => $q->where('proposal_id', $this->record->id)
            ->when($filters['revision'] ?? null, fn ($q, $id) => $q->where('revision_id', (int) $id)))
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('channel', (string) $channel))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', (string) $status))
            ->with(['batch.operator.user', 'batch.document.revision', 'batch.deliveries:id,batch_id,tenant_id,status'])
            ->latest('id')->paginate(10, pageName: 'deliveries');
    }

    public function deliveryDetailsAction(): Action
    {
        return Action::make('deliveryDetails')->label('Detalhes')->link()->slideOver()->modalHeading('Detalhes do envio')
            ->authorize(fn () => Gate::allows('deliveryHistory', $this->record))->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->unsavedChangesAlert(false)->modalContent(function (array $arguments) {
                Gate::authorize('deliveryHistory', $this->record);
                $delivery = CommunicationDelivery::query()->whereHas('batch.document', fn ($q) => $q->where('proposal_id', $this->record->id))
                    ->with(['batch.operator.user', 'batch.document.revision', 'attempts'])->findOrFail((int) $arguments['id']);

                return view('filament.proposals.delivery', compact('delivery'));
            });
    }

    protected function canSend(): bool
    {
        return Gate::allows('share', $this->record) && $this->record->current_revision_id === $this->viewRevisionId
            && $this->selectedRevision()->displayStatus() === 'awaiting_approval'
            && ! $this->record->draftBlocksApproval();
    }

    private function activeLink(): ?int
    {
        Gate::authorize('share', $this->record);

        return ProposalShareLink::query()->where('proposal_id', $this->record->id)->where('revision_id', $this->viewRevisionId)->whereNull('revoked_at')->value('id');
    }

    public function revokeLinkAction(): Action
    {
        return Action::make('revokeLink')->label('Revogar link')->color('danger')->icon('heroicon-o-link')
            ->authorize(fn () => Gate::allows('share', $this->record))->visible(fn () => Gate::allows('share', $this->record) && $this->activeLink())
            ->requiresConfirmation()->modalHeading('Revogar o link da proposta?')
            ->modalDescription('Todos os destinatários perderão o acesso por este link. Arquivos já baixados continuarão com quem os recebeu. Os envios pendentes serão cancelados.')
            ->fillForm(function () {
                $this->revoking = $this->activeLink();

                return [];
            })->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(500)])
            ->modalSubmitActionLabel('Revogar link')->action(function (array $data, Action $action) {
                try {
                    app(ShareProposal::class)->revoke(auth()->user(), $this->record->id, $this->viewRevisionId, $this->revoking, $data['reason']);
                    $this->reviewSignature = null;
                    Notification::make()->success()->title('Link revogado')->send();
                } catch (Throwable $error) {
                    $this->shareFailure($action, $error);
                }
            });
    }

    #[Exposed]
    public function copyProposalLink(): ?string
    {
        Gate::authorize('share', $this->record);
        abort_unless($this->composition && ($this->inlineDelivery() || ($this->mountedActions[0]['name'] ?? null) === 'sendProposal'), 403);
        try {
            $this->reviewSignature = null;

            return app(ShareProposal::class)->copy(auth()->user(), $this->record->id, $this->viewRevisionId);
        } catch (Throwable $error) {
            Log::warning('proposal.copy_unavailable', ['proposal_id' => $this->record->id, 'type' => $error::class]);
            Notification::make()->danger()->persistent()->title('Link indisponível')->body('Confira a validade e o PDF da revisão vigente.')->send();

            return null;
        }
    }

    public function sendProposalAction(): Action
    {
        $action = Action::make('sendProposal')->label('Enviar ao cliente')->icon('heroicon-o-paper-airplane')
            ->authorize(fn () => ! $this->inlineDelivery() && Gate::allows('share', $this->record))->visible(fn () => $this->canSend())
            ->slideOver()->modalWidth(Width::ThreeExtraLarge)->modalHeading('Enviar ao cliente')
            ->modalSubmitActionLabel(fn () => $this->reviewSignature ? 'Enviar ao cliente' : 'Conferir envio')
            ->fillForm(function (array $arguments, Action $action) {
                try {
                    return $this->startComposition(isset($arguments['previous']) ? (int) $arguments['previous'] : null);
                } catch (Throwable $error) {
                    $this->shareFailure($action, $error, true);
                }
            })
            ->schema(fn () => $this->deliveryFields())
            ->action(function (Action $action) {
                Gate::authorize('share', $this->record);
                abort_unless(($this->composition['member'] ?? null) === app(TenantContext::class)->membership()->id, 403);
                $data = $this->mountedActions[0]['data'];
                $send = app(SendProposal::class);
                $previous = $this->composition['previous'];
                try {
                    if (! $this->reviewSignature) {
                        $preview = $send->preview($this->record->id, $this->viewRevisionId, $data, $previous);
                        $this->reviewSignature = $preview['signature'];
                        $this->reviewRows = $preview['rows'];
                        $this->dispatch('proposal-reviewed');
                    } else {
                        $send->confirm($this->record->id, $this->viewRevisionId, $data, $this->composition['operation'], $this->reviewSignature, $previous);
                        $this->reviewSignature = null;
                        $this->composition = [];
                        $this->resetPage('deliveries');
                        $this->historyFilters = ['revision' => '', 'channel' => '', 'status' => ''];
                        Notification::make()->success()->title('Solicitação registrada. Acompanhe o resultado no histórico.')->send();

                        return;
                    }
                } catch (Throwable $error) {
                    $this->reviewSignature = null;
                    $this->shareFailure($action, $error);
                }
                $action->halt();
            });

        return DrawerDiscard::protect($action, 'Descartar alterações?', 'Os dados deste envio serão perdidos.', 'Descartar', localCredential: true)
            ->registerModalActions([$this->revokeLinkAction()]);
    }

    private function shareFailure(Action $action, Throwable $error, bool $opening = false): void
    {
        if ($error instanceof AuthorizationException || $error instanceof ModelNotFoundException) {
            throw $error;
        }
        if ($error instanceof ValidationException && ! $opening && ! array_intersect(array_keys($error->errors()), ['document', 'review'])) {
            throw FormErrors::forSchema($error, $this->getMountedActionSchema());
        }
        Log::warning('proposal.share_unavailable', ['proposal_id' => $this->record->id, 'type' => $error::class]);
        Notification::make()->danger()->persistent()->title('Confira o compartilhamento')
            ->body($error instanceof ValidationException ? $error->getMessage() : 'Confira o histórico e tente novamente.')->send();
        if ($opening) {
            $action->cancel();
        }
        $action->halt();
    }

    private function startComposition(?int $previous): array
    {
        $revision = app(ShareProposal::class)->eligible(auth()->user(), $this->record->id, $this->viewRevisionId);
        $prior = $previous ? app(SendProposal::class)->prior($this->record, $previous) : null;
        $this->composition = ['operation' => (string) Str::uuid(), 'previous' => $previous, 'member' => app(TenantContext::class)->membership()->id];
        $this->reviewSignature = null;
        $data = [];
        $editable = TenantSetting::query()->value('allow_message_customization');
        foreach (ProposalRecipients::options($revision) as $id => $options) {
            $channel = Channel::from($id);
            $data[$id] = $prior?->channel === $channel;
            $data[$id.'_to'] = $prior ? [] : array_keys(array_filter($options, fn ($o) => $o['suggested']));
            if ($editable) {
                foreach (ProposalMessage::current($channel)['text'] as $field => $value) {
                    if ($value !== null) {
                        $data[$id.'_'.$field] = $value;
                    }
                }
            }
            if (! $data[$id]) {
                continue;
            }
            $target = $prior->payload;
            if (! $target['key']) {
                $data[$id.'_manual'] = [['name' => $target['name'], 'address' => ($id === 'smtp' ? '' : '+').$target['address'], 'kind' => 'to', 'confirmed' => false]];
            } elseif (($options[$target['key']]['name'] ?? null) === $target['name']) {
                $data[$id.'_to'] = [$target['key']];
            } else {
                $this->composition['changed'] = true;
            }
        }

        return $data;
    }

    private function deliveryFields(): array
    {
        Gate::authorize('share', $this->record);
        $revision = $this->selectedRevision();
        $previous = $this->composition['previous'] ?? null;
        $prior = $previous ? app(SendProposal::class)->prior($this->record, $previous) : null;
        $options = ProposalRecipients::options($revision);
        $channels = [];
        $fields = [];
        $messages = [];
        $editable = TenantSetting::query()->value('allow_message_customization');
        foreach (Channel::cases() as $channel) {
            if ($prior && $prior->channel !== $channel) {
                continue;
            }
            $id = $channel->value;
            $smtp = $channel === Channel::Smtp;
            $error = null;
            try {
                ProposalChannels::verified($channel);
            } catch (ValidationException $e) {
                $error = $e->getMessage();
            }
            $choice = Checkbox::make($id)->label($channel->label())->live()->disabled(fn (Get $get) => $error && ! $get($id))->helperText($error);
            if ($this->inlineDelivery()) {
                $channels[] = $choice->validationAttribute($channel->label())
                    ->label(view('filament.service-cases.delivery-channel', ['channel' => $channel]))
                    ->extraFieldWrapperAttributes(['data-delivery-channel' => $id]);
            } else {
                $fields[] = $choice;
            }
            $visible = fn (Get $get) => ! $error && $get($id);
            $choices = array_column($options[$id], 'label', 'key');
            $select = fn ($kind, $label) => Select::make($id.'_'.$kind)->label($label)->multiple()->searchable()->options($choices)->visible($visible);
            $fields[] = $select('to', $smtp ? 'Para' : 'Telefones com DDI');
            if ($smtp && ! $prior) {
                $fields[] = $select('cc', 'Cópias visíveis (CC)')->helperText('Use com apenas um principal. Todos verão os endereços em cópia.');
            }
            $fields[] = Repeater::make($id.'_manual')->label('Informado manualmente')->defaultItems(0)->addActionLabel('Adicionar destino manual')
                ->reorderable(false)->visible($visible)->schema([
                    TextInput::make('name')->label('Nome (opcional)')->maxLength(255),
                    $smtp ? RegistrationFields::email('address')->required()->autocomplete('off')
                        : RegistrationFields::phone('address', whatsApp: true)->label('Telefone com + e DDI')->required()->autocomplete('off'),
                    $smtp && ! $prior
                        ? Select::make('kind')->label('Tipo')->options(['to' => 'Para', 'cc' => 'Cópia visível'])->default('to')->required()
                        : Hidden::make('kind')->default('to'),
                    Checkbox::make('confirmed')->label('Conferi este destino manual')->accepted(),
                ]);
            if (array_filter($options[$id], fn ($o) => $o['changed'])) {
                $fields[] = Checkbox::make($id.'_changed')->label('Conferi os dados alterados desde a emissão')->visible($visible);
            }
            if (! $smtp) {
                $fields[] = Checkbox::make('chait_confirm')->label('Confirmei que os números recebem WhatsApp e que o administrador ativou o webhook.')
                    ->helperText('O teste só confirma a captura. Confira o modo Ativo no Chait.')->visible($visible);
            }
            if ($editable) {
                if ($smtp) {
                    $messages[] = TextInput::make('smtp_subject')->label('Assunto')->visible($visible)->required();
                }
                $messages[] = Textarea::make($id.'_body')->label($channel->label())->rows(7)->required()->visible($visible)
                    ->hintAction(Action::make('restore'.$id)->label('Restaurar texto do modelo')->action(function () use ($id, $channel) {
                        Gate::authorize('share', $this->record);
                        abort_unless(TenantSetting::query()->value('allow_message_customization'), 403);
                        foreach (ProposalMessage::current($channel)['text'] as $field => $value) {
                            if ($value !== null) {
                                if ($this->inlineDelivery()) {
                                    $this->data[$id.'_'.$field] = $value;
                                } else {
                                    $this->mountedActions[0]['data'][$id.'_'.$field] = $value;
                                }
                            }
                        }
                        $this->reviewSignature = null;
                    }));
            }
        }

        if ($this->inlineDelivery()) {
            return [
                Grid::make(['default' => count($channels)])->extraAttributes(['class' => 'delivery-channels'])->schema($channels),
                ...$fields,
                ...$messages,
            ];
        }

        return [
            Section::make('Documento')->compact()->icon('heroicon-o-document-text')->schema([View::make('filament.proposals.share-document')->viewData(['revision' => $revision, 'prior' => $prior, 'active' => $this->activeLink()])]),
            Section::make('Canais e destinatários')->compact()->icon('heroicon-o-users')->schema($fields),
            Section::make('Mensagem')->compact()->icon('heroicon-o-chat-bubble-left-ellipsis')->description($editable ? 'Personalize somente este envio. Mantenha {link_proposta} no corpo.' : 'O texto segue o modelo da empresa. Selecione os destinos e clique em Conferir envio para ver as mensagens.')->schema($messages),
            Section::make('Conferência')->compact()->icon('heroicon-o-clipboard-document-check')->schema([View::make('filament.proposals.review')->viewData(fn () => ['rows' => $this->reviewRows])]),
        ];
    }
}
