<?php

namespace App\Filament\Admin\Resources\TenantResource\Pages;

use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Platform\IssueAdministratorInvite;
use App\Actions\Platform\OwnerFirstAccess;
use App\Actions\Platform\RevokeAdministratorInvites;
use App\Actions\Platform\SaveTenant;
use App\Enums\AdministratorInvitePurpose;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\TenantResource;
use App\Filament\Support\FormErrors;
use App\Models\Tenant;
use App\Services\Files\PrivateStorage;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

class ListTenants extends ListRecords
{
    protected static string $resource = TenantResource::class;

    protected static ?string $title = 'Empresas';

    public function getSubheading(): ?string
    {
        return 'Gerencie as empresas e seus acessos administrativos ao SEND.';
    }

    public function getFooter(): ?View
    {
        return view('filament.admin.owner-credentials');
    }

    private function showCredentials(#[\SensitiveParameter] array $access): void
    {
        $this->dispatch('owner-credentials', email: $access['email'], password: $access['password']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createTenant')
                ->label('Nova empresa')->icon('heroicon-m-plus')
                ->authorize('create', Tenant::class)
                ->slideOver()->modalWidth(Width::TwoExtraLarge)->unsavedChangesAlert()
                ->modalHeading('Nova empresa')
                ->modalSubmitActionLabel('Cadastrar empresa')
                ->schema([
                    Section::make('Empresa')->compact()->columns(2)->schema(TenantResource::profileFields(true)),
                    Section::make('Proprietário')->compact()
                        ->description('Terá acesso total à empresa. Entregue a senha temporária exibida após o cadastro. Nenhum e-mail será enviado.')
                        ->schema([
                            TextInput::make('owner_name')->label('Nome do proprietário')->required()->maxLength(255),
                            TextInput::make('owner_email')->label('E-mail de acesso')->email()->required()->maxLength(255),
                        ]),
                ])
                ->action(function (array $data, SaveTenant $save): void {
                    try {
                        $this->showCredentials($save->create(Filament::auth()->user(), $data));
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    Notification::make()->success()->title('Empresa cadastrada')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withExists([
                'memberships',
                'memberships as awaiting_first_access' => fn ($q) => $q->whereColumn('tenant_user.id', 'tenants.owner_membership_id')
                    ->eligibleOwner()->whereHas('user', fn ($user) => $user->whereNotNull('initial_password_hash')),
                'memberships as has_candidate' => fn ($q) => $q->ownerCandidate(),
                'administratorInvites as has_pending_invite' => fn ($invites) => $invites
                    ->whereNull('claimed_at')->whereNull('revoked_at')->where('expires_at', '>', now()),
            ]))
            ->columns([
                TextColumn::make('legal_name')->label('Empresa')->description(fn (Tenant $record) => config('filesystems.private_disk') === 'r2'
                    ? $record->slug.' · Bucket R2 previsto — '.PrivateStorage::bucketName($record->id)
                    : $record->slug)->searchable(['legal_name', 'trade_name', 'slug'])->sortable()->wrap(),
                TextColumn::make('tax_id')->label('CNPJ')->placeholder('—')->visibleFrom('md')->searchable(),
                TextColumn::make('email')->label('Contato')->placeholder('—')->visibleFrom('lg')->searchable(),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (TenantStatus $state) => $state === TenantStatus::Active ? 'Ativa' : 'Inativa')
                    ->color(fn (TenantStatus $state) => $state === TenantStatus::Active ? 'success' : 'gray'),
                TextColumn::make('ownership')->label('Propriedade')->badge()
                    ->state(fn (Tenant $record) => match (true) {
                        $record->awaiting_first_access => 'Primeiro acesso pendente',
                        $record->owner_membership_id !== null => 'Proprietário definido',
                        $record->memberships_exists => 'Proprietário pendente',
                        $record->has_pending_invite => 'Aguardando aceite',
                        default => 'Sem convite',
                    })->color(fn (Tenant $record) => $record->owner_membership_id && ! $record->awaiting_first_access ? 'success' : 'warning')
                    ->description(fn (Tenant $record) => ! $record->owner_membership_id && $record->memberships_exists && ! $record->has_candidate
                        ? 'Nenhum funcionário elegível' : null),
                TextColumn::make('created_at')->label('Cadastro')->date('d/m/Y')->visibleFrom('lg')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('Situação')->options(['active' => 'Ativa', 'inactive' => 'Inativa'])])
            ->searchPlaceholder('Buscar empresa')
            ->searchDebounce('400ms')
            ->paginated([10, 25, 50])->defaultPaginationPageOption(25)->enforcePaginationPageOptions()
            ->loadingSkeleton()->deferLoading()
            ->emptyStateHeading('Nenhuma empresa encontrada')
            ->emptyStateDescription('Cadastre uma empresa ou altere a pesquisa e os filtros.')
            ->recordActions([
                ActionGroup::make([
                    Action::make('editTenant')->label('Editar cadastro')->icon('heroicon-o-pencil-square')->authorize('update')
                        ->slideOver()->modalWidth(Width::ExtraLarge)->unsavedChangesAlert()
                        ->schema(TenantResource::profileFields(false))
                        ->fillForm(fn (Tenant $record) => $record->only(['legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'website', 'timezone']))
                        ->action(function (Tenant $record, array $data, SaveTenant $save): void {
                            try {
                                $save->execute(Filament::auth()->user(), $record, $data);
                            } catch (ValidationException $failure) {
                                throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                            }
                            Notification::make()->success()->title('Empresa atualizada')->send();
                        }),
                    Action::make('reissuePassword')->label('Gerar nova senha temporária')->icon('heroicon-o-key')
                        ->authorize('inviteAdministrator')
                        ->visible(fn (Tenant $record) => $record->status === TenantStatus::Active && $record->awaiting_first_access)
                        ->requiresConfirmation()->modalHeading('Substituir a senha temporária?')
                        ->modalDescription('A senha anterior e o primeiro acesso em andamento serão invalidados. Entregue a nova senha ao proprietário.')
                        ->modalSubmitActionLabel('Gerar nova senha')
                        ->action(function (Tenant $record, OwnerFirstAccess $access): void {
                            $this->showCredentials($access->reissue(Filament::auth()->user(), $record));
                        }),
                    $this->inviteAction(AdministratorInvitePurpose::Provision),
                    $this->inviteAction(AdministratorInvitePurpose::Recovery),
                    $this->defineOwnerAction(),
                    Action::make('revokeInvites')->label('Cancelar convite pendente')->icon('heroicon-o-x-circle')->color('danger')
                        ->authorize('inviteAdministrator')->visible(fn (Tenant $record) => $record->has_pending_invite)
                        ->requiresConfirmation()->modalDescription('O convite deixará de permitir acesso à empresa.')
                        ->modalSubmitActionLabel('Cancelar convite')
                        ->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(500)->rows(2)])
                        ->action(function (Tenant $record, array $data, RevokeAdministratorInvites $revoke): void {
                            try {
                                $revoke->execute(Filament::auth()->user(), $record, $data['reason']);
                            } catch (ValidationException $failure) {
                                throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                            }
                            Notification::make()->success()->title('Convite cancelado')->send();
                        }),
                    Action::make('history')->label('Histórico administrativo')->icon('heroicon-o-clock')->authorize('view')
                        ->url(fn (Tenant $record) => TenantResource::getUrl('history', ['record' => $record])),
                    $this->statusAction(TenantStatus::Active),
                    $this->statusAction(TenantStatus::Inactive),
                ])->label('Ações')->icon('heroicon-m-ellipsis-vertical')->iconButton(),
            ]);
    }

    private function statusAction(TenantStatus $status): Action
    {
        $activate = $status === TenantStatus::Active;

        return Action::make($activate ? 'activate' : 'deactivate')
            ->label($activate ? 'Ativar empresa' : 'Desativar empresa')
            ->icon($activate ? 'heroicon-o-check-circle' : 'heroicon-o-no-symbol')
            ->color($activate ? 'primary' : 'danger')
            ->authorize('changeStatus')
            ->visible(fn (Tenant $record) => $record->status !== $status)
            ->requiresConfirmation()
            ->modalDescription($activate ? 'O acesso volta a depender dos vínculos ativos existentes. Se o primeiro acesso estiver pendente, gere uma nova senha temporária.' : 'Os acessos empresariais serão bloqueados e os convites e senhas temporárias pendentes serão invalidados. Os dados serão preservados.')
            ->modalSubmitActionLabel($activate ? 'Ativar empresa' : 'Desativar empresa')
            ->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(500)->rows(2)])
            ->action(function (Tenant $record, array $data, ChangeTenantStatus $change) use ($status): void {
                try {
                    $change->execute(Filament::auth()->user(), $record, $status, $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Situação atualizada')->send();
            });
    }

    private function defineOwnerAction(): Action
    {
        return Action::make('defineOwner')->label('Definir proprietário')->icon('heroicon-o-key')
            ->authorize('inviteAdministrator')
            ->visible(fn (Tenant $record) => ! $record->owner_membership_id && $record->has_candidate)
            ->requiresConfirmation()->modalHeading(fn (Tenant $record) => 'Definir proprietário de '.$record->getFilamentName().'?')
            ->modalDescription('A pessoa escolhida terá acesso total à empresa. Esta definição é permanente.')
            ->modalSubmitActionLabel('Definir proprietário')
            ->schema([
                Select::make('membership_id')->label('Funcionário')->required()->searchable()
                    ->options(fn (Tenant $record) => $record->memberships()->with('user')->ownerCandidate()
                        ->get()->mapWithKeys(fn ($m) => [$m->id => $m->user->name.' — '.$m->user->email])),
                Textarea::make('reason')->label('Justificativa')->required()->maxLength(500),
                TextInput::make('current_password')->label('Confirme sua senha administrativa')->password()->required()->maxLength(72)->autocomplete('current-password'),
            ])->action(function (Tenant $record, array $data, DefineTenantOwner $owners): void {
                try {
                    $owners->resolve(Filament::auth()->user(), $record, (int) $data['membership_id'], $data['reason'], $data['current_password']);
                } catch (ValidationException $failure) {
                    $this->mountedActions[0]['data']['current_password'] = null;
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Proprietário definido')->send();
            });
    }

    private function inviteAction(AdministratorInvitePurpose $purpose): Action
    {
        $provision = $purpose === AdministratorInvitePurpose::Provision;
        $label = $provision ? 'Convidar proprietário' : 'Recuperar administração';

        return Action::make($purpose->value.'Administrator')->label($label)->icon('heroicon-o-envelope')
            ->authorize('inviteAdministrator')
            ->visible(fn (Tenant $record) => $record->status === TenantStatus::Active && ($provision ? ! $record->memberships_exists : $record->memberships_exists && ! $record->awaiting_first_access))
            ->slideOver()->modalWidth(Width::ExtraLarge)->unsavedChangesAlert()
            ->modalHeading($label)
            ->modalDescription('O destinatário receberá um convite individual, de uso único, válido por 30 minutos. Contas existentes confirmam a senha atual.')
            ->modalSubmitActionLabel('Enviar convite')
            ->schema([
                TextInput::make('recipient_name')->label($provision ? 'Nome do proprietário' : 'Nome do administrador')->required()->maxLength(255),
                TextInput::make('recipient_email')->label($provision ? 'E-mail do proprietário' : 'E-mail do administrador')->email()->required()->maxLength(255),
                Textarea::make('reason')->label('Justificativa')->required()->maxLength(500)->rows(3)->helperText('Não inclua senhas, tokens ou outras credenciais.'),
                TextInput::make('current_password')->label('Confirme sua senha administrativa')->password()->required()->maxLength(72)->autocomplete('current-password'),
            ])
            ->action(function (Tenant $record, array $data, IssueAdministratorInvite $issue) use ($purpose): void {
                try {
                    $issue->execute(Filament::auth()->user(), $record, $purpose, $data['recipient_name'], $data['recipient_email'], $data['reason'], $data['current_password']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Convite enviado')->body('O destinatário deve aceitar o convite para receber acesso.')->send();
            });
    }
}
