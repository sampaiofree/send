<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Portal\SendPortalAccess;
use App\Enums\IntegrationChannel;
use App\Filament\Resources\CustomerResource;
use App\Filament\Support\FormErrors;
use App\Models\CustomerContact;
use App\Models\CustomerPortalInvite;
use App\Models\CustomerPortalUser;
use App\Services\Customers\PhoneNumbers;
use App\Services\Proposals\ProposalChannels;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Contatos';

    #[Locked]
    public array $portalConfirmation = [];

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return ! Gate::allows('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        $canManagePortal = $this->canManagePortal();

        return $table
            ->heading('Contatos adicionais')
            ->modifyQueryUsing(function (Builder $query) use ($canManagePortal): Builder {
                Gate::authorize('view', $this->getOwnerRecord());

                if (! $canManagePortal) {
                    return $query;
                }
                $pending = CustomerPortalInvite::query()->whereColumn('customer_contact_id', 'customer_contacts.id')->whereNull('claimed_at')->whereNull('revoked_at')->latest('id')->limit(1);
                $link = CustomerPortalUser::query()->whereColumn('customer_contact_id', 'customer_contacts.id')->where('status', 'active')->limit(1);

                return $query->addSelect([
                    'pending_id' => (clone $pending)->select('id'),
                    'expires' => (clone $pending)->select('expires_at'),
                    'link_id' => $link->select('id'),
                ]);
            })
            ->columns([
                TextColumn::make('name')->label('Contato')->searchable()->wrap()->sortable()
                    ->description(fn (CustomerContact $record) => view('filament.customers.contact-description', [
                        'record' => $record,
                        'portalStatus' => $canManagePortal ? self::portalStatus($record) : null,
                        'portalScope' => $canManagePortal ? self::portalScope($record) : null,
                    ])),
                TextColumn::make('portal')->label('Portal')->visible($canManagePortal)->visibleFrom('md')->wrap()
                    ->state(fn (CustomerContact $record) => self::portalStatus($record))
                    ->description(fn (CustomerContact $record) => self::portalScope($record)),
                TextColumn::make('email')->label('E-mail')->placeholder('—')->visibleFrom('md')->searchable(),
                TextColumn::make('phones')->label('Telefones')->state(fn (CustomerContact $record) => PhoneNumbers::display($record->phones, $record->phone))->listWithLineBreaks()->placeholder('—')->searchable(query: fn (Builder $query, string $search) => PhoneNumbers::search($query, $search))->visibleFrom('lg'),
                TextColumn::make('active')->badge()->label('Situação')->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo')->color(fn ($state) => $state ? 'success' : 'gray'),
            ])->defaultSort('name')->paginated([10, 25, 50])->defaultPaginationPageOption(10)->loadingSkeleton()
            ->emptyStateHeading('Nenhum contato adicional')
            ->headerActions([
                $this->formAction('addContact')->label('Adicionar contato')->icon('heroicon-m-plus')
                    ->action(fn (array $data, ManageCustomers $manage) => $this->saveContact($manage, null, $data)),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->formAction('editContact')->label(fn (CustomerContact $record) => $record->email ? 'Editar' : 'Completar e-mail')->icon('heroicon-o-pencil-square')
                        ->modalDescription(fn (CustomerContact $record) => $canManagePortal && $record->active && $record->email
                            ? ($record->portal_revoked_at
                                ? 'Alterar o e-mail mantém o bloqueio do portal.'
                                : 'A troca de e-mail mantém as autorizações e invalida o acesso e os convites anteriores. Envie um novo convite para confirmar o novo endereço.')
                            : null)
                        ->fillForm(fn (CustomerContact $record) => $record->only(['name', 'position', 'email', 'notes']) + ['phones' => PhoneNumbers::formValues($record->phones, $record->phone)])
                        ->action(fn (CustomerContact $record, array $data, ManageCustomers $manage) => $this->saveContact($manage, $record, $data)),
                    $this->portalAction('invite', 'Enviar acesso ao portal')
                        ->icon('heroicon-o-paper-airplane')->modalIcon('heroicon-o-paper-airplane')->modalIconColor('primary')
                        ->modalHeading('Enviar acesso ao portal')->modalSubmitActionLabel('Enviar')->modalWidth(Width::Medium)
                        ->modalDescription(fn (CustomerContact $record) => $record->name.' · '.$record->email.'. '.($record->portal_full_access
                            ? 'O acesso inclui todos os certificados disponíveis, anteriores e futuros.'
                            : 'Acesso apenas aos certificados autorizados.').($record->link_id ? ' Envia o link de entrada no portal.' : ''))
                        ->schema(fn (CustomerContact $record) => $this->accessFields($record))
                        ->visible(fn (CustomerContact $record) => $this->getOwnerRecord()->active && $record->active
                            && ! $record->portal_revoked_at && filter_var($record->email, FILTER_VALIDATE_EMAIL)),
                    $this->portalAction('revoke', 'Revogar convite', 'Este link ficará inválido. As permissões preparadas serão mantidas.')->color('danger')->visible(fn (CustomerContact $record) => (bool) $record->pending_id),
                    $this->portalAction('disable', 'Bloquear acesso', 'O contato continuará ativo no cadastro. O bloqueio encerra as sessões neste cliente, cancela convites, impede avisos de certificados e remove todas as autorizações, inclusive o acesso total.')
                        ->modalHeading(fn (CustomerContact $record) => "Bloquear acesso de {$record->name} ao portal?")
                        ->modalSubmitActionLabel('Bloquear acesso')->color('danger')
                        ->visible(fn (CustomerContact $record) => $record->active && ! $record->portal_revoked_at),
                    $this->portalAction('full', 'Conceder acesso total', 'Inclui todos os certificados disponíveis desta empresa, anteriores e futuros.')->visible(fn (CustomerContact $record) => $record->active && ! $record->portal_full_access && ! $record->portal_revoked_at && $record->email),
                    $this->portalAction('restrict', 'Restringir acesso', 'Somente as autorizações individuais já registradas permanecerão válidas.')->visible(fn (CustomerContact $record) => (bool) $record->portal_full_access),
                    $this->portalAction('restore', 'Reativar como restrito', 'Revise as autorizações individuais e envie um novo convite. Nenhum acesso anterior será restaurado.')->visible(fn (CustomerContact $record) => $record->active && $record->portal_revoked_at),
                    Action::make('changeStatus')->authorize(fn () => ! $this->isReadOnly())
                        ->label(fn (CustomerContact $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->color(fn (CustomerContact $record) => $record->active ? 'danger' : 'primary')->requiresConfirmation()
                        ->modalHeading(fn (CustomerContact $record) => $record->active ? 'Desativar contato' : 'Ativar contato')
                        ->modalDescription(fn (CustomerContact $record) => $record->active
                            ? 'O contato ficará inativo e perderá o acesso ao portal, os convites e as autorizações. O histórico será preservado.'
                            : 'O contato voltará ao cadastro ativo. As permissões anteriores do portal não serão restauradas.')
                        ->modalSubmitActionLabel(fn (CustomerContact $record) => $record->active ? 'Desativar' : 'Ativar')
                        ->action(function (CustomerContact $record, ManageCustomers $manage): void {
                            $manage->changeStatus(Filament::auth()->user(), $this->getOwnerRecord(), ! $record->active, $record);
                            Notification::make()->success()->title('Situação atualizada')->send();
                        }),
                ]),
            ]);
    }

    private static function portalStatus(CustomerContact $record): string
    {
        return match (true) {
            (bool) $record->portal_revoked_at => 'Bloqueado',
            (bool) $record->link_id => 'Ativo',
            (bool) $record->pending_id => now()->gte($record->expires) ? 'Convite expirado' : 'Convite pendente',
            default => 'Sem acesso',
        };
    }

    private static function portalScope(CustomerContact $record): ?string
    {
        if ($record->portal_revoked_at) {
            return null;
        }

        return $record->portal_full_access ? 'Todos os certificados da empresa' : 'Somente certificados autorizados';
    }

    private ?bool $portalAuthorized = null;

    private function canManagePortal(): bool
    {
        return $this->portalAuthorized ??= Gate::allows('managePortal', $this->getOwnerRecord());
    }

    private function portalAction(string $name, string $label, ?string $description = null): Action
    {
        return Action::make('portal'.ucfirst($name))->authorize(fn () => $this->canManagePortal())
            ->label($label)->requiresConfirmation()->modalDescription($description)
            ->mountUsing(function (CustomerContact $record, ?Schema $schema) use ($name): void {
                $this->portalConfirmation = self::confirmation($record, $name);
                $schema?->fill();
            })
            ->action(function (CustomerContact $record, ManageCustomerPortal $manage, Action $action, array $data) use ($name) {
                $actor = Filament::auth()->user();
                $customer = $this->getOwnerRecord();
                if ($this->portalConfirmation !== self::confirmation($record, $name)) {
                    Notification::make()->warning()->persistent()->title('O acesso mudou')->body('Confira os dados do contato e reabra a ação.')->send();
                    $action->cancel();
                }
                try {
                    if ($name === 'invite') {
                        $this->sendAccess($record, $data);

                        return;
                    }
                    match ($name) {
                        'revoke' => $manage->revokeInvite($actor, $customer, $record->pending_id),
                        'disable' => $manage->blockContact($actor, $customer, $record, $record->portal_version),
                        default => $manage->scope($actor, $customer, $record, $name === 'full', $record->portal_version),
                    };
                } catch (ValidationException $error) {
                    if ($name === 'invite' && array_intersect(array_keys($error->errors()), ['email', 'whatsapp', 'phone_key', 'chait_confirm'])) {
                        throw FormErrors::forSchema($error, $this->getMountedActionSchema());
                    }
                    Notification::make()->danger()->persistent()->title('Confira o acesso')->body(collect($error->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title($name === 'disable' ? 'Acesso bloqueado' : 'Acesso atualizado')->send();
            });
    }

    private function accessFields(CustomerContact $record): array
    {
        $phones = app(SendPortalAccess::class)->phoneOptions(Filament::auth()->user(), $this->getOwnerRecord(), $record);
        $unavailable = null;
        if (! $phones) {
            $unavailable = filled($record->phones) || filled($record->phone)
                ? 'Confira se o e-mail é individual e a conta está disponível.'
                : 'Cadastre um telefone válido com DDI neste contato.';
        } else {
            try {
                ProposalChannels::verified(IntegrationChannel::Chait);
            } catch (ValidationException $error) {
                $unavailable = $error->getMessage();
            }
        }
        $whatsApp = fn (Get $get) => ! $unavailable && $get('whatsapp');

        return [
            Checkbox::make('email')->label('E-mail')->default(true)->live()
                ->accepted(fn (Get $get) => $unavailable || ! $get('whatsapp'))
                ->validationMessages(['accepted' => 'Selecione pelo menos um canal de envio.'])
                ->helperText($record->link_id ? null : 'Somente o e-mail envia o convite de ativação. Ele vale por 30 minutos e substitui o anterior.'),
            Checkbox::make('whatsapp')->label('WhatsApp · Chait')->default(false)->live()->disabled((bool) $unavailable)
                ->helperText($unavailable ?? ($record->link_id ? null : 'Envia o link de entrada. A pessoa precisa ativar o acesso antes pelo convite recebido por e-mail.'))
                ->afterStateUpdated(fn (Set $set) => $set('chait_confirm', false)),
            Select::make('phone_key')->label('Telefone com DDI')->options($phones)->visible($whatsApp)
                ->default(count($phones) === 1 ? array_key_first($phones) : null)->required()->live()
                ->afterStateUpdated(fn (Set $set) => $set('chait_confirm', false)),
            Checkbox::make('chait_confirm')->visible($whatsApp)->accepted()
                ->label('Confirmo que a pessoa autorizou o envio para este número e que o Chait está no modo Ativo.'),
        ];
    }

    private function sendAccess(CustomerContact $record, array $data): void
    {
        $state = $this->getMountedActionSchema()->getRawState();
        if (($state['whatsapp'] ?? false) && empty($data['phone_key'])) {
            throw ValidationException::withMessages(['whatsapp' => 'Confira o telefone e a integração antes de enviar pelo WhatsApp.']);
        }
        $results = collect(app(SendPortalAccess::class)->execute(
            Filament::auth()->user(), $this->getOwnerRecord(), $record, $record->portal_version,
            (bool) ($data['email'] ?? false), ($data['whatsapp'] ?? false) ? $data['phone_key'] : null, (bool) ($data['chait_confirm'] ?? false),
        ));
        $notification = Notification::make()->body($results->pluck('message')->implode(' '));
        $failed = $results->where('success', false)->count();
        if (! $failed) {
            $notification->success()->title('Envio concluído');
        } elseif ($failed < $results->count()) {
            $notification->warning()->persistent()->title('Envio parcial');
        } else {
            $notification->danger()->persistent()->title('Confira o envio');
        }
        $notification->send();
    }

    private static function confirmation(CustomerContact $record, string $name): array
    {
        return [$name, $record->id, $record->portal_version, $record->pending_id, $record->link_id];
    }

    private function formAction(string $name): Action
    {
        return Action::make($name)->authorize(fn () => ! $this->isReadOnly())
            ->slideOver()->modalWidth(Width::ExtraLarge)->closeModalByClickingAway(false)->unsavedChangesAlert()
            ->schema(CustomerResource::contactFields())->modalSubmitActionLabel('Salvar contato');
    }

    private function saveContact(ManageCustomers $manage, ?CustomerContact $contact, array $data): void
    {
        try {
            $manage->saveContact(Filament::auth()->user(), $this->getOwnerRecord(), $contact, $data);
        } catch (ValidationException $failure) {
            throw CustomerResource::formErrors($failure, (array) $this->getMountedActionSchema()->getRawState(), $this->getMountedActionSchema()->getStatePath());
        }
        Notification::make()->success()->title('Contato salvo')->send();
    }
}
