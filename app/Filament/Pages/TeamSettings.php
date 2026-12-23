<?php

namespace App\Filament\Pages;

use App\Actions\Authorization\DeleteRole;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Authorization\ManageRoleAssignment;
use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Actions\Authorization\SaveRole;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\EmployeeInvite;
use App\Models\Role;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Flex;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class TeamSettings extends Page implements HasTable
{
    use InteractsWithTable {
        getAllSelectableTableRecordKeys as private selectableKeys;
    }
    use RendersPermissionSnapshot;

    protected static ?string $title = 'Equipe e permissões';

    protected static ?string $slug = 'settings/users';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected string $view = 'filament.pages.team-settings';

    #[Locked]
    public array $deletionImpact = [];

    #[Locked]
    public string $tab = 'members';

    public static function tabs(): array
    {
        return array_filter([
            'members' => Gate::any([PermissionKey::UsersManage->value, PermissionKey::RolesAssign->value]) ? 'Usuários' : null,
            'roles' => Gate::allows('viewAny', Role::class) ? 'Perfis' : null,
            'technical' => Gate::allows('viewAny', TechnicalAuthorization::class) ? 'Autorizações técnicas' : null,
            'invites' => Gate::allows(PermissionKey::UsersManage->value) ? 'Convites' : null,
        ]);
    }

    public static function canAccess(): bool
    {
        return static::tabs() !== [];
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->tab = array_key_first(static::tabs());
    }

    public function selectTab(string $tab): void
    {
        abort_unless(array_key_exists($tab, static::tabs()), 403);
        $this->tab = $tab;
        $this->resetTable();
    }

    private function members()
    {
        return TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId());
    }

    public function table(Table $table): Table
    {
        abort_unless(array_key_exists($this->tab, static::tabs()), 403);
        $table->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton();

        return match ($this->tab) {
            'members' => $this->membersTable($table),
            'roles' => $this->rolesTable($table),
            'technical' => $this->technicalTable($table),
            'invites' => $this->invitesTable($table),
        };
    }

    private function membersTable(Table $table): Table
    {
        return $table->query($this->members()->with(['user', 'roleAssignments.role']))
            ->columns([
                TextColumn::make('user.name')->weight('semibold')->label('Nome')->searchable()->wrap(),
                TextColumn::make('user.email')->label('E-mail')->searchable()->wrap(),
                TextColumn::make('ownership')->label('Vínculo')->badge()
                    ->state(fn (TenantMembership $record) => $record->id === app(TenantContext::class)->tenant()->owner_membership_id ? 'Proprietário' : 'Funcionário')
                    ->color(fn (string $state) => $state === 'Proprietário' ? 'primary' : 'gray'),
                TextColumn::make('roles')->label('Perfis')->state(fn (TenantMembership $record) => $record->roleAssignments->pluck('role.name')->all())->listWithLineBreaks()->wrap(),
                TextColumn::make('status')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state->value === 'active' ? 'Ativo' : 'Inativo'),
            ])->headerActions([$this->inviteAction()])->recordActions([ActionGroup::make([
                Action::make('assignRole')->label('Atribuir perfil')->icon('heroicon-o-user-plus')->slideOver()->unsavedChangesAlert()
                    ->authorize(fn (TenantMembership $record) => Gate::allows('manageAssignments', [Role::class, $record]))
                    ->schema([Select::make('role_id')->label('Perfil')->required()->searchable()->options(fn (TenantMembership $record) => Role::where('active', true)->get()->filter(fn (Role $role) => Gate::allows('assign', [$role, $record]))->pluck('name', 'id'))])
                    ->action(function (TenantMembership $record, array $data) {
                        app(ManageRoleAssignment::class)->assign(Filament::auth()->user(), $record, Role::findOrFail($data['role_id']));
                        $this->success('Perfil atribuído');
                    }),
                Action::make('revokeRole')->label('Revogar perfil')->icon('heroicon-o-user-minus')->color('danger')->requiresConfirmation()
                    ->authorize(fn (TenantMembership $record) => Gate::allows('manageAssignments', [Role::class, $record]))
                    ->schema([Select::make('role_id')->label('Perfil')->required()->options(fn (TenantMembership $record) => $record->roleAssignments->pluck('role')->filter(fn (Role $role) => Gate::allows('revoke', [$role, $record]))->pluck('name', 'id'))])
                    ->action(function (TenantMembership $record, array $data) {
                        app(ManageRoleAssignment::class)->revoke(Filament::auth()->user(), $record, Role::findOrFail($data['role_id']));
                        $this->success('Perfil revogado');
                    }),
                Action::make('status')->label(fn (TenantMembership $record) => $record->status->value === 'active' ? 'Desativar acesso' : 'Reativar acesso')
                    ->color(fn (TenantMembership $record) => $record->status->value === 'active' ? 'danger' : 'primary')->requiresConfirmation()
                    ->modalDescription('A situação será alterada somente nesta empresa. O histórico e os vínculos anteriores serão preservados.')
                    ->authorize(fn (TenantMembership $record) => Gate::allows(PermissionKey::UsersManage->value) && $record->user_id !== Filament::auth()->id()
                        && ! $record->user->is_platform_admin && $record->id !== app(TenantContext::class)->tenant()->owner_membership_id)
                    ->action(function (TenantMembership $record) {
                        app(ManageEmployeeAccess::class)->changeStatus(Filament::auth()->user(), $record, $record->status->value !== 'active');
                        $this->success('Situação atualizada');
                    }),
            ])]);
    }

    public function inviteAction(): Action
    {
        return Action::make('invite')->label('Convidar usuário')->icon('heroicon-o-plus')->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
            ->authorize(fn () => Gate::allows(PermissionKey::UsersManage->value) && ManageEmployeeAccess::available(app(TenantContext::class)->tenant()))
            ->modalDescription('O convite individual é válido por 30 minutos. Após ativar a conta, atribua os perfis necessários ao usuário.')
            ->schema([TextInput::make('recipient_name')->label('Nome')->required()->maxLength(255), TextInput::make('recipient_email')->label('E-mail')->email()->required()->maxLength(255)])
            ->action(function (array $data) {
                try {
                    $url = app(ManageEmployeeAccess::class)->issue(Filament::auth()->user(), $data['recipient_name'], $data['recipient_email']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                if ($url === null) {
                    $this->success('Convite enviado por e-mail');

                    return;
                }
                $this->replaceMountedAction('inviteReady', ['url' => $url]);
            });
    }

    public function inviteReadyAction(): Action
    {
        return Action::make('inviteReady')->authorize(fn () => Gate::allows(PermissionKey::UsersManage->value)
            && ManageEmployeeAccess::demo(app(TenantContext::class)->tenant()))
            ->modalHeading('Convite gerado')->modalDescription('Compartilhe o link individual por um canal seguro.')
            ->fillForm(fn (array $arguments) => ['invitation' => $arguments['url'] ?? ''])
            ->schema([TextInput::make('invitation')->label('Link de ativação')->readOnly()->dehydrated(false)->copyable()])->modalSubmitAction(false)->modalCancelActionLabel('Fechar');
    }

    private function invitesTable(Table $table): Table
    {
        return $table->query(EmployeeInvite::query()->select('id', 'tenant_id', 'recipient_name', 'recipient_email', 'created_at', 'expires_at', 'claimed_at', 'revoked_at'))
            ->columns([TextColumn::make('recipient_name')->weight('semibold')->label('Nome')->searchable()->wrap(), TextColumn::make('recipient_email')->label('E-mail')->searchable()->wrap(), TextColumn::make('expires_at')->label('Expira em')->dateTime('d/m/Y H:i', app(TenantContext::class)->tenant()->timezone), TextColumn::make('status')->label('Situação')->state(fn (EmployeeInvite $record) => $record->statusLabel())->badge()])
            ->headerActions([$this->inviteAction()])->recordActions([Action::make('revokeInvite')->label('Revogar convite')->color('danger')->requiresConfirmation()->modalDescription('O link ficará indisponível para ativação.')
            ->authorize(fn () => Gate::allows(PermissionKey::UsersManage->value))->visible(fn (EmployeeInvite $record) => $record->statusLabel() === 'Pendente')
            ->action(function (EmployeeInvite $record) {
                app(ManageEmployeeAccess::class)->revoke(Filament::auth()->user(), $record->id);
                $this->success('Convite revogado');
            })]);
    }

    private function roleEditor(string $name): Action
    {
        return DrawerDiscard::protect(
            Action::make($name)->label($name === 'createRole' ? 'Novo perfil' : 'Editar perfil')
                ->slideOver()->modalWidth(Width::TwoExtraLarge)->modalSubmitActionLabel('Salvar perfil'),
            'Descartar alterações no perfil?', 'Você perderá as alterações que ainda não salvou neste perfil.', 'Descartar', 'discardRole',
        )
            ->authorize(fn (?Role $record) => $record ? Gate::allows('update', $record) : Gate::allows('create', Role::class))
            ->fillForm(fn (?Role $record) => $record ? $record->only('name', 'description', 'active') + ['permissions' => $record->permissionAssignments()->with('permission')->get()->pluck('permission.key')->diff(PermissionKey::RETIRED)->values()->all()] : ['active' => true])
            ->schema(fn () => [
                Flex::make([
                    TextInput::make('name')->label('Nome')->required()->maxLength(120),
                    Toggle::make('active')->label('Ativo')->grow(false)->extraFieldWrapperAttributes(['class' => 'pb-2']),
                ])->verticallyAlignEnd(),
                Textarea::make('description')->label('Descrição')->afterLabel('(opcional)')->rows(1)->autosize()->maxLength(10000),
                $this->permissionList(),
            ])
            ->action(function (?Role $record, array $data) {
                try {
                    app(SaveRole::class)->execute(Filament::auth()->user(), $record, $data['name'], $data['description'] ?? null, $data['active'], array_map(fn ($key) => PermissionKey::from($key), $data['permissions'] ?? []));
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                $this->dispatch('refresh-topbar');
                $this->success('Perfil salvo');
            });
    }

    private function permissionList(): CheckboxList
    {
        $permissions = collect(PermissionKey::cases())->keyBy('value')
            ->only(app(PermissionResolver::class)->effectiveKeys(Filament::auth()->user()));

        return CheckboxList::make('permissions')->label('Permissões')
            ->view('filament.components.role-permissions')->hiddenLabel()
            ->searchable()->searchPrompt('Buscar permissão ou categoria')
            ->noSearchResultsMessage('Nenhuma permissão encontrada. Tente outro termo.')
            ->options($permissions->map->label())
            ->descriptions($permissions->map->description());
    }

    private function rolesTable(Table $table): Table
    {
        return $table->query(Role::query()->with(['permissionAssignments.permission', 'membershipAssignments'])->withCount(['permissionAssignments', 'membershipAssignments']))
            ->columns([
                TextColumn::make('name')->weight('semibold')->label('Perfil')->searchable()->wrap()
                    ->extraCellAttributes(['class' => 'min-w-40']),
                TextColumn::make('permission_assignments_count')->label('Permissões'),
                TextColumn::make('membership_assignments_count')->label('Usuários'),
                TextColumn::make('active')->label('Situação')->badge()->formatStateUsing(fn ($state) => $state ? 'Ativo' : 'Inativo'),
            ])
            ->trackDeselectedRecords(false)
            ->checkIfRecordIsSelectableUsing(fn (Role $record) => Gate::allows('delete', $record))
            ->toolbarActions([$this->deleteRoleAction(bulk: true)])
            ->headerActions([$this->roleEditor('createRole')])->recordActions([
                ActionGroup::make([$this->roleEditor('editRole'), $this->deleteRoleAction()]),
            ]);
    }

    #[Exposed]
    public function getAllSelectableTableRecordKeys(): array
    {
        if ($this->tab !== 'roles' || ! Gate::allows(PermissionKey::RolesManage->value)) {
            return [];
        }

        // Filament resolves "select all" outside the table render. Reuse its read-only permission snapshot.
        $permissions = app(PermissionResolver::class);
        $permissions->beginListRender();
        try {
            return $this->selectableKeys();
        } finally {
            $permissions->endListRender();
        }
    }

    private function deleteRoleAction(bool $bulk = false): Action
    {
        $action = $bulk
            ? BulkAction::make('deleteRoles')->label('Excluir selecionados')->deselectRecordsAfterCompletion()
                ->authorize(fn () => Gate::allows(PermissionKey::RolesManage->value))
            : Action::make('deleteRole')->label('Excluir perfil')
                ->authorize(fn (Role $record) => Gate::allows('delete', $record));

        return $action->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
            ->mountUsing(function (Action $action, ?Role $record, DeleteRole $delete) use ($bulk): void {
                $this->deletionImpact = [];
                try {
                    $this->deletionImpact = $delete->impact(Filament::auth()->user(), $bulk ? $this->selectedTableRecords : $record);
                } catch (AuthorizationException) {
                    $this->unavailableRoles();
                    $action->cancel();
                }
            })
            ->modalHeading(function (): string {
                $names = $this->deletionImpact['names'] ?? [];

                return count($names) === 1 ? 'Excluir o perfil '.$names[0].'?' : 'Excluir '.count($names).' perfis?';
            })
            ->modalDescription(function (): string {
                $count = $this->deletionImpact['count'] ?? 0;
                $without = $this->deletionImpact['without'] ?? 0;
                $impact = match ($count) {
                    0 => 'Nenhum usuário será afetado.',
                    1 => '1 usuário será afetado.',
                    default => "{$count} usuários serão afetados.",
                };
                if ($without && $without === $count) {
                    $impact = $without === 1 ? '1 usuário ficará sem perfil ativo.' : "{$without} usuários ficarão sem perfil ativo.";
                } elseif ($without) {
                    $impact .= $without === 1 ? ' 1 ficará sem perfil ativo.' : " {$without} ficarão sem perfil ativo.";
                }

                return $impact.' As contas, os demais perfis e o histórico serão mantidos.';
            })
            ->modalContent(fn () => count($this->deletionImpact['names'] ?? []) > 1
                ? view('filament.components.roles-to-delete', ['names' => $this->deletionImpact['names']]) : null)
            ->modalSubmitActionLabel(fn () => count($this->deletionImpact['names'] ?? []) > 1 ? 'Excluir perfis' : 'Excluir perfil')
            ->action(function (?Role $record, DeleteRole $delete) use ($bulk): void {
                try {
                    $delete->execute(Filament::auth()->user(), $bulk ? $this->selectedTableRecords : $record, $this->deletionImpact['fingerprint'] ?? '');
                } catch (AuthorizationException) {
                    $this->unavailableRoles();

                    return;
                } catch (ValidationException $failure) {
                    Notification::make()->warning()->persistent()->title('Confirme o impacto atualizado')->body($failure->errors()['role'][0])->send();

                    return;
                }

                $count = count($this->deletionImpact['names']);
                $this->deletionImpact = [];
                $this->dispatch('refresh-topbar');
                $this->success($count === 1 ? 'Perfil excluído' : "{$count} perfis excluídos");
            });
    }

    private function unavailableRoles(): void
    {
        Notification::make()->warning()->persistent()->title('Seleção indisponível')
            ->body('Atualize a lista e selecione apenas os perfis que você pode excluir.')->send();
    }

    private function technicalTable(Table $table): Table
    {
        $classifications = ['accredited' => 'Acreditada', 'non_accredited' => 'Não acreditada'];

        return $table->query(TechnicalAuthorization::query()->with(['membership.user', 'service']))
            ->columns([TextColumn::make('membership.user.name')->weight('semibold')->label('Profissional')->searchable()->wrap(), TextColumn::make('service.name')->label('Serviço')->searchable()->wrap(), TextColumn::make('classification')->label('Classificação')->formatStateUsing(fn ($state) => $classifications[$state->value]), TextColumn::make('valid_from')->label('Início da autorização')->date('d/m/Y'), TextColumn::make('valid_until')->label('Fim da autorização')->date('d/m/Y')->placeholder('Sem data final'), TextColumn::make('revoked_at')->label('Revogação')->date('d/m/Y')->placeholder('—')])
            ->headerActions([Action::make('grant')->label('Conceder autorização')->icon('heroicon-o-plus')->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
                ->authorize(fn () => Gate::allows('create', TechnicalAuthorization::class))->schema([
                    Select::make('membership_id')->label('Profissional')->required()->searchable()->options(fn () => $this->members()->where('status', 'active')->where('user_id', '<>', Filament::auth()->id())->with('user')->get()->pluck('user.name', 'id')),
                    Select::make('service_id')->label('Serviço')->required()->searchable()->options(fn () => Service::where('active', true)->orderBy('name')->pluck('name', 'id')),
                    Select::make('classification')->label('Classificação')->options($classifications)->required(), DatePicker::make('valid_from')->label('Início da autorização')->required(), DatePicker::make('valid_until')->label('Fim da autorização'), Textarea::make('scope_notes')->label('Escopo e restrições')->maxLength(10000),
                ])->action(function (array $data) {
                    try {
                        app(ManageTechnicalAuthorization::class)->grant(Filament::auth()->user(), $this->members()->findOrFail($data['membership_id']), Service::findOrFail($data['service_id']), TechnicalClassification::from($data['classification']), $data['valid_from'], $data['valid_until'] ?? null, $data['scope_notes'] ?? null);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    $this->success('Autorização registrada');
                })])->recordActions([Action::make('revoke')->label('Revogar')->color('danger')->requiresConfirmation()->modalDescription('A autorização não poderá ser usada para novas aprovações. O histórico permanece disponível.')
            ->authorize(fn (TechnicalAuthorization $record) => Gate::allows('revoke', $record) && $record->revoked_at === null)->action(function (TechnicalAuthorization $record) {
                app(ManageTechnicalAuthorization::class)->revoke(Filament::auth()->user(), $record);
                $this->success('Autorização revogada');
            })]);
    }

    private function success(string $title): void
    {
        Notification::make()->success()->title($title)->send();
    }
}
