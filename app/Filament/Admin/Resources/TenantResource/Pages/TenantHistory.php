<?php

namespace App\Filament\Admin\Resources\TenantResource\Pages;

use App\Filament\Admin\Resources\TenantResource;
use App\Models\ActivityLog;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class TenantHistory extends Page implements HasTable
{
    use InteractsWithRecord, InteractsWithTable;

    protected static string $resource = TenantResource::class;

    protected static ?string $title = 'Histórico administrativo';

    protected string $view = 'filament.admin.tenant-history';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(TenantResource::canView($this->getRecord()), 403);
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->getFilamentName().' · alterações cadastrais e convites administrativos';
    }

    public function table(Table $table): Table
    {
        abort_unless(TenantResource::canView($this->getRecord()), 403);

        return $table
            ->query(ActivityLog::query()->where('tenant_id', $this->getRecord()->id)
                ->whereIn('action', ['tenant.owner_defined', 'tenant.initial_password_reissued', 'tenant.first_access_completed', 'tenant.created', 'tenant.updated', 'tenant.status_changed', 'administrator_invite.issued', 'administrator_invite.delivery_failed', 'administrator_invite.claimed', 'administrator_invite.revoked']))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('Data e hora (UTC)')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('action')->label('Evento')->formatStateUsing(fn (string $state) => match ($state) {
                    'tenant.owner_defined' => 'Proprietário definido',
                    'tenant.initial_password_reissued' => 'Senha temporária substituída',
                    'tenant.first_access_completed' => 'Primeiro acesso concluído',
                    'tenant.created' => 'Empresa cadastrada',
                    'tenant.updated' => 'Cadastro atualizado',
                    'tenant.status_changed' => 'Situação alterada',
                    'administrator_invite.issued' => 'Convite emitido',
                    'administrator_invite.delivery_failed' => 'Falha na entrega do convite',
                    'administrator_invite.claimed' => 'Convite aceito',
                    'administrator_invite.revoked' => 'Convite cancelado',
                    default => $state,
                }),
                TextColumn::make('actor_user_id')->label('ID do responsável')->visibleFrom('md'),
                TextColumn::make('context.purpose')->label('Finalidade')->formatStateUsing(fn (string $state) => $state === 'provision' ? 'Provisionamento' : 'Recuperação')->placeholder('—'),
                TextColumn::make('context.reason')->label('Motivo')->wrap()->placeholder('—'),
            ])
            ->paginated([10, 25, 50])->defaultPaginationPageOption(25)->enforcePaginationPageOptions()
            ->emptyStateHeading('Nenhum evento administrativo registrado')
            ->loadingSkeleton();
    }
}
