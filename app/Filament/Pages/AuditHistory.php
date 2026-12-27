<?php

namespace App\Filament\Pages;

use App\Enums\PermissionKey;
use App\Filament\Support\AuditCatalog;
use App\Filament\Support\AuditChanges;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\ActivityLog;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

use function Filament\Support\apply_search_constraint;
use function Filament\Support\generate_search_pattern;

class AuditHistory extends Page implements HasTable
{
    use InteractsWithTable;
    use RendersPermissionSnapshot;

    protected static ?string $title = 'Auditoria';

    protected static ?string $slug = 'settings/audit';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected string $view = 'filament.pages.audit-history';

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::AuditView->value);
    }

    private function events(): Builder
    {
        Gate::authorize(PermissionKey::AuditView->value);

        return ActivityLog::query()->where('activity_logs.tenant_id', app(TenantContext::class)->tenantId());
    }

    private function searchEvents(Builder $query, string $search): void
    {
        $pattern = generate_search_pattern($search, true, true, $query->getConnection());
        apply_search_constraint($query, 'users.name', $pattern);
        apply_search_constraint($query, 'activity_logs.action', $pattern, 'or');
        apply_search_constraint($query, 'activity_logs.subject_type', $pattern, 'or');
        $query->orWhereIn('activity_logs.action', AuditCatalog::matchingCodes($search))
            ->orWhereIn('activity_logs.subject_type', AuditCatalog::matchingCodes($search, subjects: true));
        if (stripos('Sistema', $search) !== false) {
            $query->orWhereNull('activity_logs.actor_user_id');
        }
        if (preg_match('/^#([0-9]+)$/', $search, $matches)) {
            $query->orWhere('activity_logs.subject_id', $matches[1]);
        }
    }

    public function table(Table $table): Table
    {
        return $table->query($this->events()->leftJoin('users', 'users.id', '=', 'activity_logs.actor_user_id')
            ->select('activity_logs.id', 'activity_logs.tenant_id', 'activity_logs.actor_user_id', 'activity_logs.actor_type', 'activity_logs.action', 'activity_logs.subject_type', 'activity_logs.subject_id', 'activity_logs.customer_id', 'activity_logs.occurred_at', 'users.name as actor_name'))
            ->stackedOnMobile()
            ->searchPlaceholder('Buscar na auditoria')
            ->columns([
                TextColumn::make('action')->label('Evento')->weight('semibold')->wrap()
                    ->formatStateUsing(fn (string $state) => AuditCatalog::title($state))
                    ->description(fn (ActivityLog $record) => AuditCatalog::description($record->action))
                    ->icon(fn (string $state) => AuditCatalog::icon($state))
                    ->iconColor(fn (string $state) => AuditCatalog::color($state))
                    ->searchable(query: $this->searchEvents(...)),
                TextColumn::make('occurred_at')->label('Data e hora')->wrap()->dateTime('d/m/Y H:i:s', app(TenantContext::class)->tenant()->timezone)->sortable(),
                TextColumn::make('actor_name')->label('Responsável')->placeholder('Sistema')->wrap(),
                TextColumn::make('subject_type')->label('Registro')->wrap()
                    ->formatStateUsing(fn (string $state) => AuditCatalog::subject($state))
                    ->description(fn (ActivityLog $record) => $record->subject_id !== null ? '#'.$record->subject_id : null),
            ])->filters([
                Filter::make('period')->label('Período')->schema([DatePicker::make('from')->label('De'), DatePicker::make('until')->label('Até')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $date) => $q->where('occurred_at', '>=', now(app(TenantContext::class)->tenant()->timezone)->parse($date, app(TenantContext::class)->tenant()->timezone)->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->where('occurred_at', '<', now(app(TenantContext::class)->tenant()->timezone)->parse($date, app(TenantContext::class)->tenant()->timezone)->addDay()->startOfDay()->utc()))),
                SelectFilter::make('action')->label('Evento')->options(fn () => $this->events()->distinct()
                    ->pluck('action', 'action')->map(AuditCatalog::title(...))->sort(SORT_NATURAL | SORT_FLAG_CASE))->searchable(),
                SelectFilter::make('subject_type')->label('Registro')->options(fn () => $this->events()->distinct()
                    ->pluck('subject_type', 'subject_type')->map(AuditCatalog::subject(...))->sort(SORT_NATURAL | SORT_FLAG_CASE))->searchable(),
                SelectFilter::make('actor_user_id')->label('Responsável')->options(fn () => $this->events()->join('users', 'users.id', '=', 'activity_logs.actor_user_id')->distinct()->orderBy('users.name')->pluck('users.name', 'users.id'))->searchable(),
            ])->defaultSort('activity_logs.id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordActions([Action::make('details')->label('Detalhes')->icon('heroicon-o-eye')->color('gray')->slideOver()->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                ->extraAttributes(fn (ActivityLog $record) => ['aria-label' => 'Detalhes do evento #'.$record->id.' — '.AuditCatalog::title($record->action)])
                ->authorize(fn () => static::canAccess())
                ->modalHeading(fn (ActivityLog $record) => AuditCatalog::title($record->action))
                ->modalDescription(fn (ActivityLog $record) => AuditCatalog::description($record->action))
                ->modalContent(function (ActivityLog $record) {
                    $event = $this->events()->findOrFail($record->id);

                    return view('filament.pages.audit-event', [
                        'event' => $event,
                        'actorName' => $record->actor_name,
                        'category' => AuditCatalog::category($event->action)[0],
                        'subject' => AuditCatalog::subject($event->subject_type),
                        'result' => AuditChanges::result($event),
                        'changes' => AuditChanges::forEvent($event),
                    ]);
                })]);
    }
}
