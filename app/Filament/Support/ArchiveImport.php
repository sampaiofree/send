<?php

namespace App\Filament\Support;

use App\Actions\Certificates\ArchiveQr;
use App\Actions\Certificates\ArchiveRegistration;
use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Certificates\RegisterArchiveContact;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\CertificateAccess;
use App\Enums\IntegrationChannel;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\CustomerResource;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\Customer;
use App\Services\Customers\PhoneNumbers;
use App\Services\Numbering\ArchiveNumbers;
use App\Services\Numbering\NumberFormat;
use App\Services\Portal\PortalAccess;
use App\Services\Proposals\ProposalChannels;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ArchiveImport
{
    private array $contacts = [];

    private array $matches = [];

    private function contacts($id): array
    {
        if (! $id) {
            return [];
        }

        if (! isset($this->contacts[$id])) {
            if (! PortalAccess::available(filament()->getTenant())) {
                return $this->contacts[$id] = [];
            }
            $state = app(CertificateAccess::class)->archiveContacts(auth()->user(), (int) $id);
            $state['labels'] = CertificatePortal::labels($state);
            $customer = Customer::query()->findOrFail($id);
            $state['registration_customer'] = $customer->active && Gate::allows('update', $customer) ? $customer->legal_name : null;
            $pendingFull = $state['full']->except($state['active']->all());
            $state['restricted_invites'] = $pendingFull->isNotEmpty() && ! Gate::allows('managePortal', $customer)
                ? $pendingFull->keys()->all() : [];
            foreach ($state['full'] as $contact) {
                $state['labels'][$contact->id] .= ' · Acesso total';
            }
            try {
                ProposalChannels::verified(IntegrationChannel::Chait);
            } catch (ValidationException $failure) {
                $state['chait_error'] = $failure->getMessage();
            }
            $this->contacts[$id] = $state;
        }

        return $this->contacts[$id];
    }

    private function existing($id, $number): ?Certificate
    {
        if (! $id || blank($number)) {
            return null;
        }
        $normalized = NumberFormat::normalize($number);
        $key = $id.'|'.$normalized;
        if (! array_key_exists($key, $this->matches)) {
            $this->matches[$key] = Certificate::query()->where('origin', 'archive')->where('customer_id', $id)
                ->whereNotNull('current_published_revision_id')->with('publishedRevision')
                ->whereHas('number', fn ($q) => $q->where('normalized_number', $normalized)->where('document_type', 'certificate'))->first();
        }

        return $this->matches[$key];
    }

    private function current(Get $get): ?Certificate
    {
        return $this->existing($get('customer_id'), $get('number'));
    }

    private function series(Get $get): array
    {
        if (! $get('classification') || ! $get('number') || ! $get('issue_date') || $this->current($get)) {
            return [];
        }

        return app(ArchiveNumbers::class)->options($get('classification'), $get('number'), $get('issue_date'));
    }

    public function make(Action $action): Action
    {
        return $action->authorize(fn () => Gate::allows('importExisting', Certificate::class))
            ->afterFormFilled(function (Action $action, $livewire) {
                if ($action->getNestingIndex() !== 0 || $livewire->archiveQr !== null) {
                    $action->cancel();
                }

                try {
                    $reservation = app(ArchiveQr::class)->reserve(auth()->user());
                    $livewire->archiveQr = ['id' => $reservation->id, 'url' => $reservation->verification_url];
                } catch (AuthorizationException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->warning()->persistent()->title('QR Code indisponível')
                        ->body('Reabra o painel para tentar novamente ou importe o PDF sem QR Code.')->send();
                }
            })
            ->modalSubmitActionLabel(function ($livewire) {
                $data = $livewire->mountedActions[0]['data'] ?? [];
                $current = $this->existing($data['customer_id'] ?? null, $data['number'] ?? null)?->publishedRevision;
                $revision = $data['revision'] ?? '';
                if (! $current || ! ctype_digit((string) $revision) || (int) $revision === $current->revision_no) {
                    return 'Importar certificado';
                }

                return (int) $revision < $current->revision_no ? 'Adicionar ao histórico' : "Importar revisão {$revision} e substituir a {$current->original_revision}";
            })
            ->schema(fn () => $this->fields())
            ->action(fn (Action $action, array $data) => self::save($action, $data));
    }

    private function fields(): array
    {
        $customer = Select::make('customer_id')->label('Cliente')->required()->searchable()->live()
            ->getSearchResultsUsing(fn (string $search) => Customer::query()->where('active', true)->where('legal_name', 'like', '%'.$search.'%')->orderBy('legal_name')->limit(50)->pluck('legal_name', 'id'))
            ->getOptionLabelUsing(fn ($value) => Customer::query()->find($value)?->legal_name)
            ->afterStateUpdated(function (Get $get, Set $set) {
                $set('asset_id', null);
                $set('customer_location_id', null);
                $set('authorized', []);
                $set('notify', false);
                self::clearWhatsApp($set);
                $set('snapshot', $this->contacts($get('customer_id'))['snapshot'] ?? null);
                $set('expected_revision_id', $this->current($get)?->current_published_revision_id);
            });
        if (Gate::allows('create', Customer::class)) {
            $customer->createOptionForm(CustomerResource::quickRegistrationFields())
                ->createOptionAction(fn (Action $action) => $action->slideOver()->modalHeading('Cadastrar cliente'))
                ->createOptionUsing(fn (array $data) => app(ManageCustomers::class)->save(auth()->user(), null, $data)->id);
        }

        $registration = new RegistrationActions(new ArchiveRegistration);

        return [
            $customer,
            Select::make('customer_location_id')->label('Unidade ou instalação')->searchable()
                ->visible(fn (Get $get) => $get('customer_id') && ! $this->current($get))
                ->options(fn (Get $get) => $registration->locations($get('customer_id')))
                ->belowContent($registration->location()
                    ->afterFormFilled(function (Get $get, $livewire) {
                        $livewire->archiveLocationCustomerId = (int) $get('customer_id');
                    })
                    ->before(function (Get $get, $livewire, Action $action) {
                        if ($livewire->archiveLocationCustomerId !== (int) $get('customer_id')) {
                            Notification::make()->warning()->persistent()->title('O cliente mudou')
                                ->body('Confira o cliente e abra novamente o cadastro de unidade.')->send();
                            $action->halt();
                        }
                    })),
            View::make('filament.certificates.archive-qr'),
            Group::make([
                FileUpload::make('pdf')->label('PDF original')->storeFiles(false)->acceptedFileTypes(['application/pdf'])->maxSize(10240)->required()
                    ->helperText('Até 10 MB. O SEND guarda o PDF sem alterações.'),
                View::make('filament.certificates.archive-preview'),
            ])->extraAttributes(['x-data' => '{ pdfUrl: null, clearPdf() { if(this.pdfUrl) URL.revokeObjectURL(this.pdfUrl); this.pdfUrl = null }, destroy(){this.clearPdf()} }',
                'x-init' => '$el.addEventListener(`FilePond:addfile`, e => { clearPdf(); const file = e.detail.file?.file; if (file?.type === `application/pdf` && !e.detail.error) pdfUrl = URL.createObjectURL(file) }); $el.addEventListener(`FilePond:removefile`, () => clearPdf())']),
            Hidden::make('expected_revision_id'),
            Group::make([
                TextInput::make('number')->label('Número original')->required()->maxLength(160)->live(onBlur: true)->afterStateUpdated(function (Get $get, Set $set) {
                    $set('sequence_id', null);
                    $set('expected_revision_id', $this->current($get)?->current_published_revision_id);
                }),
                TextInput::make('revision')->label('Revisão original')->inputMode('numeric')->maxLength(32)->regex('/^[0-9]+$/')->required()->live(onBlur: true)->helperText('Importe primeiro a revisão vigente.'),
                DatePicker::make('issue_date')->label('Data de emissão')->required()->live()->afterStateUpdated(fn (Set $set) => $set('sequence_id', null)),
                DatePicker::make('next_due_date')->label('Próxima calibração')->helperText('Opcional. Informe a data indicada no certificado.'),
                Select::make('classification')->label('Classificação')->options(['accredited' => 'Acreditado', 'non_accredited' => 'Não acreditado'])->required()->live()->afterStateUpdated(fn (Set $set) => $set('sequence_id', null))->columnSpanFull(),
            ])->columns(2),
            Select::make('sequence_id')->label('Série')->options(fn (Get $get) => $this->series($get))->visible(fn (Get $get) => count($this->series($get)) > 1)->required(),
            self::equipment()->visible(fn (Get $get) => $get('customer_id') && ! $this->current($get)),
            Hidden::make('snapshot'),
            Group::make($this->portalFields())->visible(fn (Get $get) => $get('customer_id') && ! $this->current($get) && PortalAccess::available(filament()->getTenant())),
            View::make('filament.certificates.archive-link')
                ->visible(fn (Get $get) => $this->current($get) !== null)
                ->viewData(fn (Get $get) => ['url' => CertificateResource::getUrl('index', ['tableAction' => 'archiveDetail', 'tableActionRecord' => $this->current($get)?->id])]),
            Text::make(fn (Get $get) => $this->summary($get))->weight('semibold'),
        ];
    }

    private static function clearWhatsApp(Set $set): void
    {
        $set('notify_whatsapp', false);
        $set('chait_choices', []);
        $set('chait_confirm', false);
    }

    private function selection(Get $get): array
    {
        $state = $this->contacts($get('customer_id'));
        if (! $state) {
            return ['selected' => collect(), 'unavailable' => collect(), 'phones' => [], 'ambiguous' => []];
        }

        return CertificateAccess::archiveSelection($state, (array) $get('authorized'));
    }

    private function syncPhones(Get $get, Set $set): void
    {
        $selection = $this->selection($get);
        if (! $get('notify_whatsapp') || ! $selection['phones']) {
            self::clearWhatsApp($set);

            return;
        }
        $previous = $get('chait_choices') ?? [];
        $choices = [];
        foreach ($selection['ambiguous'] as $id => $options) {
            $choices[$id] = $previous[$id] ?? [array_key_first($options)];
        }
        $set('chait_choices', $choices);
        $set('chait_confirm', false);
    }

    private function requiresPortalManager(Get $get): bool
    {
        $restricted = $this->contacts($get('customer_id'))['restricted_invites'] ?? [];

        return (bool) array_intersect($restricted, (array) $get('authorized'));
    }

    private function emailHint(Get $get): ?string
    {
        if (! $get('available') || ! $get('authorized')) {
            return null;
        }
        if ($this->requiresPortalManager($get)) {
            return 'Para convidar quem tem acesso total, peça a quem gerencia o portal do cliente.';
        }

        return $get('notify') ? $this->selection($get)['selected']->pluck('email')->implode(', ') : null;
    }

    private function whatsAppHint(Get $get): ?string
    {
        if (! $get('available')) {
            return null;
        }
        $state = $this->contacts($get('customer_id'));
        if (! $state) {
            return null;
        }
        $selection = $this->selection($get);
        $messages = [$state['chait_error'] ?? null];
        if ($selection['selected']->isEmpty()) {
            $messages[] = 'Selecione os contatos para enviar avisos.';
        }
        foreach ($selection['unavailable'] as $contact) {
            $messages[] = $state['blocked']->contains($contact->id)
                ? "Confira a conta vinculada a {$contact->name}. O aviso por WhatsApp está indisponível para esse contato."
                : "{$contact->name} não tem telefone válido. Confira o cadastro do cliente.";
        }
        $pending = $selection['selected']->only(array_keys($selection['phones']))->except($state['active']->all());
        if ($pending->isNotEmpty()) {
            $messages[] = 'Primeiro acesso ao PDF por convite via e-mail — '.$pending->pluck('name')->implode(', ').'.';
        }
        if ($get('notify_whatsapp')) {
            $targets = [];
            foreach ($selection['phones'] as $options) {
                if (count($options) === 1) {
                    $targets[] = reset($options);
                }
            }
            if ($targets) {
                $messages[] = 'Aviso para '.implode(', ', $targets).'.';
            }
        }

        return implode(' ', array_filter($messages)) ?: null;
    }

    private function phoneFields(Get $get): array
    {
        $selection = $this->selection($get);
        $fields = [];
        foreach ($selection['ambiguous'] as $id => $options) {
            $fields[] = CheckboxList::make('chait_choices.'.$id)
                ->label('WhatsApp de '.$selection['selected']->get($id)->name)
                ->options(array_map(fn ($label) => str($label)->afterLast(' · ')->toString(), $options))->required()->live()
                ->helperText('Escolha um ou mais números.')
                ->afterStateUpdated(fn (Set $set) => $set('chait_confirm', false));
        }

        return $fields;
    }

    private function registerContact(): Action
    {
        $customer = fn (Get $get) => $this->contacts($get('customer_id'))['registration_customer'] ?? null;

        return DrawerDiscard::protect(
            Action::make('registerContact')->label('Cadastrar contato')->link()->icon('heroicon-m-plus')->slideOver()
                ->modalWidth(Width::ExtraLarge)->modalHeading('Cadastrar contato')->modalSubmitActionLabel('Salvar e selecionar'),
            'Descartar este cadastro?', 'A importação e os contatos já selecionados serão mantidos.', 'Descartar cadastro',
        )
            ->authorize(fn (Get $get) => $customer($get) && ! $this->current($get))
            ->modalDescription(fn (Get $get) => 'O contato ficará cadastrado em '.$customer($get).', mesmo se você descartar a importação. O acesso será restrito a este certificado.')
            ->schema([
                TextInput::make('name')->label('Nome')->required()->maxLength(255),
                RegistrationFields::email()->required(),
                Group::make([
                    Select::make('country')->label('País / DDI')->options(fn () => PhoneNumbers::countryOptions())->default('BR')->required()->searchable()->native(false),
                    RegistrationFields::nationalPhone()->label('WhatsApp (opcional)')->required(false),
                ])->statePath('phones.0')->columns(2),
            ])
            ->afterFormFilled(function (Get $get, $livewire) {
                $livewire->archiveContactSnapshot = $get('snapshot');
            })
            ->action(function (Action $action, Select $component, Schema $schema, Get $get, Set $set, $livewire, array $data) {
                $customerId = (int) $get('customer_id');
                if (blank($data['phones'][0]['number'] ?? null)) {
                    $data['phones'] = [];
                }
                try {
                    $result = app(RegisterArchiveContact::class)->execute(auth()->user(), $customerId, $livewire->archiveContactSnapshot ?? '', $data);
                } catch (ValidationException $error) {
                    if (isset($error->errors()['customer_id']) || isset($error->errors()['snapshot'])) {
                        Notification::make()->danger()->persistent()->title('Confira o cliente e os contatos')->body($error->getMessage())->send();
                        $action->halt();
                    }
                    throw FormErrors::forSchema($error, $schema);
                }
                unset($this->contacts[$customerId]);
                $set('snapshot', $result['snapshot']);
                $set('authorized', [...(array) $get('authorized'), $result['contact']->id], shouldCallUpdatedHooks: true);
                $component->refreshSelectedOptionLabel();
                Notification::make()->success()->title('Contato cadastrado e selecionado')->send();
            });
    }

    private function portalFields(): array
    {
        $whatsApp = fn (Get $get) => $get('available') && $get('notify_whatsapp');

        return [
            Toggle::make('available')->label('Disponibilizar no portal')->default(true)->live()->afterStateUpdated(function (Set $set, $state) {
                if (! $state) {
                    $set('notify', false);
                    self::clearWhatsApp($set);
                }
            }),
            Select::make('authorized')->multiple()->searchable()->label('Contatos autorizados')->live()
                ->options(fn (Get $get) => $this->contacts($get('customer_id'))['labels'] ?? [])
                ->hintAction($this->registerContact())
                ->helperText(function (Get $get) {
                    $state = $this->contacts($get('customer_id'));
                    if (empty($state['labels'])) {
                        return 'Cadastre um contato ativo com e-mail individual para enviar avisos.';
                    }
                    if ($state['full']->isNotEmpty()) {
                        return 'Acesso total pelo cadastro — '.$state['full']->pluck('name')->implode(', ').'. Essas pessoas mantêm o acesso mesmo sem seleção. Selecione para avisar.';
                    }

                    return 'Selecione quem terá acesso e receberá os avisos que você ativar.';
                })
                ->afterStateUpdated(function (Get $get, Set $set) {
                    if (! $get('authorized') || $this->requiresPortalManager($get)) {
                        $set('notify', false);
                    }
                    $this->syncPhones($get, $set);
                }),
            Toggle::make('notify')->label('Enviar notificação por e-mail')->default(false)->live()
                ->disabled(fn (Get $get) => ! $get('available') || ! $get('authorized') || $this->requiresPortalManager($get))
                ->helperText(fn (Get $get) => $this->emailHint($get)),
            Toggle::make('notify_whatsapp')->label('Enviar notificação por WhatsApp')->default(false)->live()
                ->disabled(fn (Get $get) => ! $get('available') || (! $get('notify_whatsapp') && (
                    ! $this->selection($get)['phones'] || isset($this->contacts($get('customer_id'))['chait_error'])
                )))
                ->helperText(fn (Get $get) => $this->whatsAppHint($get))
                ->afterStateUpdated(fn (Get $get, Set $set) => $this->syncPhones($get, $set)),
            Group::make(fn (Get $get) => $this->phoneFields($get))->visible($whatsApp),
            Checkbox::make('chait_confirm')->label('Os contatos autorizaram o envio por WhatsApp. Conferi os números e confirmei que o webhook está ativo no Chait.')->visible($whatsApp)->accepted(),
        ];
    }

    private function summary(Get $get): string
    {
        $customer = Customer::query()->find($get('customer_id'));
        if (! $customer) {
            return 'Selecione o cliente para conferir o destino.';
        }
        $summary = implode(' · ', array_filter([
            $customer->legal_name,
            filled($get('number')) ? 'Certificado '.$get('number') : null,
            filled($get('revision')) ? 'Revisão '.$get('revision') : null,
        ])).'. ';
        if ($current = $this->current($get)) {
            return $summary.'Vigente — '.$current->publishedRevision->original_revision.'. Disponibilidade e acessos preservados. Nenhum aviso será enviado.';
        }
        $contacts = $this->contacts($customer->id);
        if (! $contacts || ! $get('available')) {
            return $summary.'Retido no portal. Nenhum aviso será enviado.';
        }
        $ids = array_merge($contacts['full']->keys()->all(), $get('authorized') ?? []);
        $count = $contacts['active']->intersect($ids)->unique()->count();
        $pending = $contacts['eligible']->only($ids)->keys()->diff($contacts['active'])->diff($contacts['blocked'])->count();
        $audience = match ($count) {
            0 => $pending ? '' : 'Ninguém possui acesso no momento.',
            1 => 'Disponível para 1 usuário.',
            default => "Disponível para {$count} usuários.",
        };
        if ($pending) {
            $audience = trim($audience.' '.($pending === 1 ? '1 contato aguarda ativação.' : "{$pending} contatos aguardam ativação."));
        }

        $selection = $this->selection($get);
        $numbers = 0;
        foreach ($selection['phones'] as $id => $options) {
            $numbers += count($options) === 1 ? 1 : count((array) $get('chait_choices.'.$id));
        }
        $channels = array_filter([
            $get('notify') ? 'E-mail ('.$selection['selected']->count().')' : null,
            $get('notify_whatsapp') ? 'WhatsApp ('.$numbers.')' : null,
        ]);

        return $summary.$audience.' '.($channels ? 'Avisos — '.implode(' · ', $channels).'.' : 'Nenhum aviso será enviado.');
    }

    private static function equipment(?int $customerId = null): Select
    {
        $assets = fn (Get $get) => Asset::query()->where('customer_id', $customerId ?? $get('customer_id'));
        $label = fn (Asset $asset) => implode(' · ', array_filter([$asset->internal_code, $asset->name, $asset->tag, $asset->serial_number]));

        $registration = new RegistrationActions(new ArchiveRegistration($customerId));

        return Select::make('asset_id')->label('Equipamento')->searchable()
            ->belowContent($registration->asset($customerId === null ? 'customer_id' : fn () => $customerId))
            ->getSearchResultsUsing(fn (Get $get, string $search) => $assets($get)
                ->whereAny(['internal_code', 'name', 'tag', 'serial_number'], 'like', '%'.$search.'%')
                ->orderBy('internal_code')->limit(50)->get()->mapWithKeys(fn (Asset $asset) => [$asset->id => $label($asset)]))
            ->getOptionLabelUsing(fn (Get $get, $value) => ($asset = $assets($get)->find($value)) ? $label($asset) : null);
    }

    private static function save(Action $action, array $data, ?Certificate $record = null): void
    {
        try {
            $service = app(ImportExistingCertificate::class);
            if ($record) {
                $service->linkAsset(auth()->user(), $record, (int) $data['asset_id']);
            } else {
                if (! PortalAccess::available(filament()->getTenant())) {
                    $data['available'] = false;
                }
                $livewire = $action->getLivewire();
                unset($data['qr_reservation_id']);
                if ($livewire->archiveQr) {
                    $data['qr_reservation_id'] = $livewire->archiveQr['id'];
                }
                $service->execute(auth()->user(), $data);
                $livewire->archiveQr = null;
            }
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            throw FormErrors::map($e, $data, 'mountedActions.0.data');
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->persistent()->title('Não foi possível concluir')->body('Confira os dados e tente novamente.')->send();
            $action->halt();
        }
        Notification::make()->success()->title($record ? 'Equipamento vinculado' : 'Certificado importado')->send();
    }

    public static function detail(): Action
    {
        return Action::make('archiveDetail')->label('Ver acervo')->slideOver()->modalHeading(fn (Certificate $record) => 'Certificado '.$record->number->display_number)
            ->visible(fn (Certificate $record) => $record->origin === 'archive' && Gate::allows('view', $record))
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(function (Certificate $record) {
                $revisions = $record->revisions()->with(['finalPdf', 'creator.user', 'archiveQr'])->orderByDesc('revision_no')->get();

                return view('filament.certificates.archive-detail', compact('record', 'revisions'));
            });
    }

    public static function link(): Action
    {
        return DrawerDiscard::protect(Action::make('linkArchiveAsset')->label('Vincular equipamento')->slideOver()->modalSubmitActionLabel('Vincular equipamento')
            ->visible(fn (Certificate $record) => $record->origin === 'archive' && ! $record->asset_id && Gate::allows('importExisting', Certificate::class))
            ->schema(fn (Certificate $record) => [self::equipment($record->customer_id)->required()])
            ->action(fn (Action $action, Certificate $record, array $data) => self::save($action, $data, $record)), 'Descartar alterações?', 'O equipamento não será vinculado.', 'Descartar alterações');
    }
}
