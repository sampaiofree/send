<?php

namespace App\Filament\Pages;

use App\Enums\PermissionKey;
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

    public function table(Table $table): Table
    {
        return $table->query($this->events()->leftJoin('users', 'users.id', '=', 'activity_logs.actor_user_id')
            ->select('activity_logs.id', 'activity_logs.tenant_id', 'activity_logs.actor_user_id', 'activity_logs.actor_type', 'activity_logs.action', 'activity_logs.subject_type', 'activity_logs.subject_id', 'activity_logs.customer_id', 'activity_logs.occurred_at', 'users.name as actor_name'))
            ->columns([
                TextColumn::make('occurred_at')->label('Data e hora')->dateTime('d/m/Y H:i:s', app(TenantContext::class)->tenant()->timezone)->sortable(),
                TextColumn::make('action')->weight('semibold')->label('Evento')->wrap()->searchable(),
                TextColumn::make('actor_name')->label('Responsável')->placeholder('Sistema')->wrap()->searchable(['users.name']),
                TextColumn::make('subject_type')->label('Entidade')->description(fn (ActivityLog $record) => '#'.$record->subject_id)->wrap(),
            ])->filters([
                Filter::make('period')->label('Período')->schema([DatePicker::make('from')->label('De'), DatePicker::make('until')->label('Até')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $date) => $q->where('occurred_at', '>=', now(app(TenantContext::class)->tenant()->timezone)->parse($date, app(TenantContext::class)->tenant()->timezone)->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->where('occurred_at', '<', now(app(TenantContext::class)->tenant()->timezone)->parse($date, app(TenantContext::class)->tenant()->timezone)->addDay()->startOfDay()->utc()))),
                SelectFilter::make('action')->label('Evento')->options(fn () => $this->events()->distinct()->orderBy('action')->pluck('action', 'action'))->searchable(),
                SelectFilter::make('subject_type')->label('Entidade')->options(fn () => $this->events()->distinct()->orderBy('subject_type')->pluck('subject_type', 'subject_type'))->searchable(),
                SelectFilter::make('actor_user_id')->label('Responsável')->options(fn () => $this->events()->join('users', 'users.id', '=', 'activity_logs.actor_user_id')->distinct()->orderBy('users.name')->pluck('users.name', 'users.id'))->searchable(),
            ])->defaultSort('activity_logs.id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordActions([Action::make('details')->label('Detalhes')->icon('heroicon-o-eye')->color('gray')->slideOver()->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                ->authorize(fn () => static::canAccess())->modalHeading('Detalhes do evento')->modalContent(function (ActivityLog $record) {
                    $event = $this->events()->findOrFail($record->id);

                    return view('filament.pages.audit-event', ['event' => $event, 'actorName' => $record->actor_name]);
                })]);
    }
}
