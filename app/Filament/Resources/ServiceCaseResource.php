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

    public static function itemsUrl(ServiceCase|int $case, string $section, array $filters = []): string
    {
        return self::getUrl('view', ['record' => $case, 'aba' => 'itens', 'subaba' => $section] + $filters);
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

        if ($id && $tab === 'recebimento') {
            return self::itemsUrl($id, 'recebimento');
        }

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

        return $access->visible(parent::getEloquentQuery())->with($access->relations());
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
            $filters[] = SelectFilter::make('commercial')->label('Situação comercial')->options([
                ...ProposalResource::canCreate() ? ['action_required' => 'Pendentes de ação'] : [],
                'draft' => 'Em elaboração',
                'awaiting_approval' => 'Aguardando aprovação',
                'approved' => 'Aprovada',
                'rejected' => 'Recusada',
                'expired' => 'Vencida',
                'cancelled' => 'Cancelada',
                'pending' => 'Em elaboração ou aguardando aprovação',
            ])
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('proposal', fn ($q) => ProposalResource::filterStatus($q, $value))));
        }
        if ($access->orders) {
            $filters[] = SelectFilter::make('operation')->label('Situação operacional')
                ->options(['active' => 'Ativas'] + WorkOrderResource::statusOptions($access->drafts))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('workOrder',
                    fn ($orders) => WorkOrderResource::filterStatus($access->order($orders), $value))));
        }
        $filters[] = Filter::make('cancelled')->label('Atendimentos cancelados')->query($access->cancelled(...));
        if ($access->orders && Gate::allows(PermissionKey::WorkOrdersReconcile->value)) {
            $filters[] = Filter::make('pending_discrepancies')->label('Divergências pendentes')->query(fn (Builder $query) => $query->whereHas('workOrder', fn ($q) => WorkOrderResource::withPendingDiscrepancies($access->order($q))));
        }
        if ($access->commercial || $access->planning) {
            $filters[] = Filter::make('review')->label('Com revisão pendente')->query(fn (Builder $query) => $query->whereNull('service_cases.closed_at')->where(function ($q) use ($access) {
                $q->whereRaw('1=0');
                if ($access->commercial) {
                    $q->orWhereHas('proposal', fn ($proposal) => $proposal->whereNull('cancelled_at')
                        ->where(fn ($pending) => $pending->whereNotNull('service_cases.commercial_changes')
                            ->orWhereHas('draftRevision', fn ($q) => $q->where('revision_no', '>', 0))));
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
        $color = fn (ServiceCase $record) => CaseAccess::stage(...$access->records($record))[2];
        $pending = function (ServiceCase $record) use ($access) {
            if (! $record->allowsChanges()) {
                return '—';
            }
            [$r,$p,$o] = $access->records($record);

            if ($p?->isCancelled()) {
                return '—';
            }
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
        $pendingStyle = fn (string $state) => match (true) {
            $state === '—' => ['pendingIcon' => null, 'pendingColor' => 'gray'],
            str_starts_with($state, 'Aguardando ') => ['pendingIcon' => 'heroicon-o-clock', 'pendingColor' => 'gray'],
            default => ['pendingIcon' => 'heroicon-o-clipboard-document-check', 'pendingColor' => 'warning'],
        };

        return $table->modifyQueryUsing(fn (Builder $query) => $access->withActivity($query))->columns([
            TextColumn::make('display_number')->label('Nº')->visibleFrom('md')->prefix('#')->weight('bold')->sortable()->searchable(query: fn (Builder $query, string $search) => $access->search($query, $search)),
            TextColumn::make('customer.legal_name')->label('Cliente')->weight('semibold')->wrap()
                ->description(function (ServiceCase $record) use ($quantity, $state, $color, $pending, $pendingStyle, $zone) {
                    $next = $pending($record);

                    return view('filament.service-cases.mobile', [
                        'record' => $record, 'quantity' => $quantity($record), 'state' => $state($record), 'color' => $color($record),
                        'pending' => $next, 'zone' => $zone, ...$pendingStyle($next),
                    ]);
                }),
            TextColumn::make('quantity')->label('Qtd. solicitada')->visibleFrom('md')->alignEnd()->state($quantity),
            TextColumn::make('state')->label('Etapa')->visibleFrom('md')->wrap()->state($state)->badge()->color($color),
            TextColumn::make('pending')->label('Pendência')->wrap()->visibleFrom('xl')->state($pending)
                ->icon(fn (string $state) => $pendingStyle($state)['pendingIcon'])
                ->color(fn (string $state) => $pendingStyle($state)['pendingColor'])
                ->extraAttributes(fn (string $state) => ['class' => $state === '—' ? 'send-case-pending is-empty' : 'send-case-pending']),
            TextColumn::make('owner.user.name')->label('Responsável')->wrap()->visibleFrom('xl'),
            TextColumn::make('last_activity')->label('Atualização')->visibleFrom('lg')->date('d/m/Y')->timezone($zone)
                ->description(fn (ServiceCase $record) => Carbon::parse($record->last_activity, 'UTC')->timezone($zone)->format('H:i'))
                ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('last_activity', $direction)),
        ])->recordUrl(fn (ServiceCase $record) => self::getUrl('view', ['record' => $record]))
            ->searchPlaceholder('Número, cliente, TAG ou série')->defaultSort('last_activity', 'desc')->filters($filters)
            ->filtersTriggerAction(fn (Action $action) => $action->button()->label('Filtros')->icon('heroicon-o-funnel')
                ->extraAttributes(fn (Action $action) => ['class' => 'send-case-filters', 'data-count' => $action->getBadge()]))
            ->recordActions([
                Action::make('open')->label('Abrir')->icon('heroicon-m-chevron-right')->iconPosition('after')
                    ->extraAttributes(['class' => 'send-case-open'])->url(fn (ServiceCase $record) => self::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('Nenhum atendimento encontrado');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListServiceCases::route('/'), 'view' => Pages\ViewServiceCase::route('/{record}')];
    }
}
