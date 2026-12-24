<?php

namespace App\Filament\Resources;

use App\Enums\CustomerRequestStatus;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\ServiceCaseResource\Pages;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Services\ServiceCases\CaseAccess;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class ServiceCaseResource extends Resource
{
    protected static ?string $model = ServiceCase::class;

    protected static ?string $slug = 'atendimentos';

    protected static ?string $modelLabel = 'atendimento';

    protected static ?string $pluralModelLabel = 'Atendimentos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    public static function listKey(): string
    {
        return 'cases.'.app(TenantContext::class)->modeStamp();
    }

    public static function orderUrl(ServiceCase $case, string $page): string
    {
        return self::getUrl('view', ['record' => $case, 'aba' => 'os', 'subaba' => $page]);
    }

    public static function proposalUrl(ServiceCase $case, string $page): string
    {
        return self::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => $page]);
    }

    public static function requestUrl(ServiceCase $case): string
    {
        return self::getUrl('view', ['record' => $case, 'aba' => 'documentos', 'subaba' => 'solicitacao']);
    }

    public static function forSource(Model $source, string $tab = 'atendimento'): ?string
    {
        $id = self::sourceQuery($source)?->value('id');

        return $id ? self::getUrl('view', ['record' => $id, 'aba' => $tab]) : null;
    }

    public static function sourceQuery(Model $source): ?Builder
    {
        if (! ServiceCase::navigation()) {
            return null;
        }
        $column = match ($source->getTable()) {
            'customer_requests' => 'customer_request_id','proposals' => 'proposal_id','work_orders' => 'work_order_id',
        };

        return self::getEloquentQuery()->where($column, $source->id);
    }

    public static function getEloquentQuery(): Builder
    {
        $access = new CaseAccess(Filament::auth()->user());

        $query = $access->visible(parent::getEloquentQuery())->with($access->relations());

        // Atlas demonstrates the approval flow. Keep legacy orders and their execution history intact.
        if (app()->environment('local', 'testing') && config('ui.preview_enabled')
            && app(TenantContext::class)->tenant()->slug === 'ui-preview-atlas') {
            $query->whereDoesntHave('workOrder', fn (Builder $order) => $order->where('origin', 'direct'));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        $access = new CaseAccess(Filament::auth()->user());
        $zone = app(TenantContext::class)->tenant()->timezone;
        $filters = [
            Filter::make('period')->schema([DatePicker::make('from')->label('Abertura de'), DatePicker::make('until')->label('Até')])
                ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', Carbon::parse($date, $zone)->utc()))
                    ->when($data['until'] ?? null, fn ($q, $date) => $q->where('created_at', '<', Carbon::parse($date, $zone)->addDay()->utc()))),
            SelectFilter::make('owner_id')->label('Responsável pela abertura')->options(fn () => TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())->whereIn('id', self::getEloquentQuery()->select('owner_id'))->with('user')->get()->pluck('user.name', 'id')),
        ];
        if ($access->requests) {
            $filters[] = SelectFilter::make('request')->label('Solicitação')
                ->options(collect(CustomerRequestStatus::CASE_STATUSES)->mapWithKeys(fn ($status) => [$status->value => $status->getLabel()])->all())
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('customerRequest',
                    fn ($q) => $q->whereIn('status', CustomerRequestStatus::caseValues($value)))));
            if ($access->commercial) {
                $filters[] = SelectFilter::make('queue')->label('Fila de solicitações')->options(['pending' => 'Pendentes', 'awaiting_proposal' => 'Aguardando proposta'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('customerRequest',
                        fn ($q) => $q->where(fn ($q) => $q->waitingForProposal()->when($value === 'pending', fn ($q) => $q->orWhere('status', 'draft'))))));
            }
        }
        if ($access->commercial) {
            $filters[] = SelectFilter::make('commercial')->label('Situação comercial')->options(['draft' => 'Em elaboração', 'awaiting_approval' => 'Aguardando aprovação', 'approved' => 'Aprovada', 'rejected' => 'Recusada', 'expired' => 'Vencida', 'pending' => 'Pendentes'])
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('proposal', fn ($q) => ProposalResource::filterStatus($q, $value))));
        }
        if ($access->orders) {
            $filters[] = SelectFilter::make('operation')->label('Situação operacional')->options(($access->drafts ? ['awaiting_opening' => 'Aguardando abertura', 'draft' => 'Em planejamento'] : []) + ['active' => 'Ativas', 'open' => 'Liberada', 'in_progress' => 'Em execução', 'completed' => 'Concluída', 'cancelled' => 'Cancelada'])
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('workOrder', fn ($q) => $access->order($q)->whereIn('operational_status', $value === 'active' ? ['open', 'in_progress'] : [$value]))));
        }
        if ($access->orders && Gate::allows(PermissionKey::WorkOrdersReconcile->value)) {
            $filters[] = Filter::make('pending_discrepancies')->label('Divergências pendentes')->query(fn (Builder $query) => $query->whereHas('workOrder', fn ($q) => WorkOrderResource::withPendingDiscrepancies($access->order($q))));
        }
        if ($access->commercial || $access->planning) {
            $filters[] = Filter::make('review')->label('Com revisão pendente')->query(fn (Builder $query) => $query->whereNull('service_cases.closed_at')->where(function ($q) use ($access) {
                $q->whereRaw('1=0');
                if ($access->commercial) {
                    $q->orWhereNotNull('commercial_changes')->orWhereHas('proposal.draftRevision', fn ($q) => $q->where('revision_no', '>', 0));
                }
                if ($access->planning) {
                    $q->orWhereNotNull('planning_changes')->orWhereHas('workOrder.draftRevision', fn ($q) => $q->where('revision_no', '>', 0));
                }
            }));
        }

        $quantity = function (ServiceCase $record) use ($access) {
            [$r,$p,$o] = $access->records($record);
            $items = $p?->draftRevision?->items ?? $p?->currentRevision?->items ?? $o?->releasedRevision?->items ?? $o?->draftRevision?->items ?? $r?->items;

            if ($p && $record->commercial_changes) {
                $items = collect($record->commercial_changes['data']['items']);
            }

            return $items?->count() ? rtrim(rtrim(number_format($items->sum('quantity'), 3, ',', '.'), '0'), ',') : '—';
        };
        $state = fn (ServiceCase $record) => CaseAccess::stageLabel(...$access->records($record));
        $pending = function (ServiceCase $record) use ($access) {
            if (! $record->allowsChanges()) {
                return '—';
            }
            [$r,$p,$o] = $access->records($record);

            $cancelledOrder = $o?->operational_status === WorkOrderStatus::Cancelled;

            return match (true) {
                (bool) ($p && $record->commercial_changes || ! $cancelledOrder && $access->planning && $o && $record->planning_changes) => 'Preparar revisão',
                (bool) $p?->draftRevision => 'Conferir proposta',
                $p?->currentRevision?->displayStatus() === 'awaiting_approval' => 'Aguardando aprovação',
                $o?->operational_status === WorkOrderStatus::AwaitingOpening => 'Aguardando abertura',
                ! $cancelledOrder && $access->planning && $o?->draftRevision => 'A liberar',
                $access->commercial && ! $record->proposal_id && ! $record->work_order_id && $r?->status->forCase() === CustomerRequestStatus::Completed => 'Aguardando proposta',
                default => '—',
            };
        };

        return $table->modifyQueryUsing(fn (Builder $query) => $access->withActivity($query))->columns([
            TextColumn::make('display_number')->label('Nº')->visibleFrom('md')->prefix('#')->weight('bold')->sortable()->searchable(query: fn (Builder $query, string $search) => $access->search($query, $search)),
            TextColumn::make('customer.legal_name')->label('Cliente')->wrap()->description(fn (ServiceCase $record) => view('filament.service-cases.mobile', [
                'record' => $record, 'quantity' => $quantity($record), 'state' => $state($record), 'pending' => $pending($record), 'zone' => $zone,
            ])),
            TextColumn::make('quantity')->label('Qtd. solicitada')->visibleFrom('md')->state($quantity),
            TextColumn::make('state')->label('Etapa')->visibleFrom('md')->wrap()->state($state),
            TextColumn::make('pending')->label('Pendência')->wrap()->visibleFrom('lg')->state($pending),
            TextColumn::make('owner.user.name')->label('Responsável')->wrap()->visibleFrom('lg'),
            TextColumn::make('last_activity')->label('Atualização')->visibleFrom('lg')->dateTime('d/m/Y H:i')->timezone($zone)->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('last_activity', $direction)),
        ])->recordUrl(fn (ServiceCase $record) => self::getUrl('view', ['record' => $record]))
            ->searchPlaceholder('Número, cliente, TAG ou série')->defaultSort('last_activity', 'desc')->filters($filters)->recordActions([Action::make('open')->label('Abrir')->url(fn (ServiceCase $record) => self::getUrl('view', ['record' => $record]))])
            ->emptyStateHeading('Nenhum atendimento encontrado');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListServiceCases::route('/'), 'view' => Pages\ViewServiceCase::route('/{record}')];
    }
}
