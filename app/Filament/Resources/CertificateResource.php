<?php

namespace App\Filament\Resources;

use App\Enums\CertificateStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\CertificateResource\Pages\ListCertificateQueue;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListPublishedCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListUnpublishedCertificates;
use App\Filament\Resources\CertificateResource\Pages\PrintCertificateLabel;
use App\Filament\Support\ArchiveImport;
use App\Filament\Support\CertificateLabel;
use App\Filament\Support\CertificateNavigation;
use App\Filament\Support\CertificatePortal;
use App\Models\Certificate;
use App\Models\Customer;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

use function Filament\Support\original_request;

class CertificateResource extends Resource
{
    protected static ?string $model = Certificate::class;

    protected static ?string $slug = 'certificates';

    protected static ?string $modelLabel = 'certificado';

    protected static ?string $pluralModelLabel = 'Certificados';

    protected static ?string $navigationLabel = 'Certificados';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    public static function canViewAny(): bool
    {
        return parent::canViewAny() || Gate::allows('importExisting', Certificate::class);
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        $base = static::getRouteBaseName();
        $children = [
            NavigationItem::make('Todos os certificados')
                ->url(static::getUrl('index'))
                ->activeWhen(fn () => original_request()->routeIs("$base.index", "$base.edit", "$base.revision", "$base.published", "$base.label")),
        ];

        if (static::canCreate()) {
            $children[] = NavigationItem::make('A elaborar')
                ->url(static::getUrl('queue'))
                ->activeWhen(fn () => original_request()->routeIs("$base.queue"));
        }

        $items[0]->childItems($children);

        return $items;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->when(! Gate::allows('viewAny', Certificate::class), fn (Builder $query) => $query->where('origin', 'archive'))
            ->select('certificates.*')
            ->addSelect(['portal_available' => DB::table('portal_certificate_policies')->select('available')
                ->whereColumn('certificate_id', 'certificates.id')->whereColumn('tenant_id', 'certificates.tenant_id')])
            ->with(['workingRevision', 'number', 'asset']);
    }

    public static function publishedQuery(): Builder
    {
        return self::getEloquentQuery()->where('origin', 'internal')->without('workingRevision')->with('publishedRevision')
            ->whereHas('publishedRevision', fn (Builder $revision) => $revision->where('status', 'published'));
    }

    public static function recentPublications(Builder $query): Builder
    {
        return $query->where('origin', 'internal')->whereHas('publishedRevision', fn (Builder $revision) => $revision
            ->where('status', 'published')->where('published_at', '>=', now()->subDays(30)));
    }

    public static function table(Table $table): Table
    {
        $published = $table->getLivewire() instanceof ListPublishedCertificates;
        $canApprove = Filament::auth()->user()->hasPermission(PermissionKey::CertificatesApprove);
        $relation = $published ? 'publishedRevision' : 'workingRevision';

        $portal = CertificatePortal::enabled();
        $showAvailability = $portal || Gate::allows('importExisting', Certificate::class);

        $editor = fn (Certificate $record) => $record->origin === 'archive' || Gate::denies('view', $record) ? null : CertificateNavigation::editorUrl(
            $table->getLivewire(), $record, $published ? $record->publishedRevision->revision_no : null,
        );
        $editable = fn (Certificate $record) => ! $published && Gate::allows('update', $record);
        $equipment = fn (Certificate $record) => self::equipment($record, $relation);
        $timezone = app(TenantContext::class)->tenant()->timezone;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('publishedRevision.template'))
            ->extraAttributes(['class' => 'send-certificate-list'])
            ->stackedOnMobile()
            ->searchPlaceholder('Número, cliente, OS, TAG ou série')
            ->recordActions([
                ActionGroup::make([
                    Action::make('openDocument')->extraAttributes(['data-certificate-action' => true])
                        ->visible(fn (Certificate $record) => $record->origin === 'internal' && Gate::allows('view', $record))
                        ->label(fn (Certificate $record) => $editable($record) ? 'Continuar edição' : 'Visualizar')
                        ->icon(fn (Certificate $record) => $editable($record) ? 'heroicon-o-pencil-square' : 'heroicon-o-eye')
                        ->url($editor),
                    ArchiveImport::detail()->icon('heroicon-o-eye')->extraAttributes(['data-certificate-action' => true]),
                    ArchiveImport::link()->icon('heroicon-o-link'),
                    CertificateLabel::action(),
                    ...($portal ? [CertificatePortal::actions()->dropdown(false)] : []),
                ])->label('Ações')->icon('heroicon-o-ellipsis-horizontal')
                    // A teleported menu lives outside its trigger. Keep Filament's Escape and focus handling.
                    ->extraDropdownAttributes(['x-on:keydown.escape.window.capture' => 'if ($refs.panel.contains($event.target)) handleEscape($event)'])
                    ->dropdownWidth(Width::TwoExtraSmall),
            ])
            ->selectableRecordsQuery(fn (Builder $query) => $query->where('document_kind', 'certificate')->whereNotNull('current_published_revision_id'))
            ->toolbarActions($portal ? [CertificatePortal::bulk('add'), CertificatePortal::bulk('remove')] : [])
            ->columns([
                TextColumn::make('document')->weight('semibold')->wrap()->label('Certificado')
                    ->state(fn (Certificate $record) => $record->number?->display_number ?? ($record->document_kind === 'report' ? 'Laudo #' : 'Certificado #').$record->id)
                    ->description(fn (Certificate $record) => view('filament.certificates.row-description', [
                        'revision' => $record->{$relation}, 'certificate' => $record, 'published' => $published, 'timezone' => $timezone,
                    ]))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->whereHas('number', fn ($number) => $number->where('display_number', 'like', '%'.$search.'%'))
                        ->orWhereHas($relation, fn ($revision) => $revision->where('service_snapshot->work_order_number', 'like', '%'.$search.'%')))),
                TextColumn::make('customer_name')->label('Cliente')->weight('medium')->wrap()
                    ->state(fn (Certificate $record) => $record->{$relation}?->customer_snapshot['legal_name'] ?? null)
                    ->description(fn (Certificate $record) => implode(' · ', $equipment($record)))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas($relation, fn ($revision) => $revision->where('customer_snapshot->legal_name', 'like', '%'.$search.'%'))),
                TextColumn::make('equipment')->label('Equipamento')->weight('medium')->wrap()
                    ->state(fn (Certificate $record) => $equipment($record)[0] ?? null)
                    ->description(fn (Certificate $record) => implode(' · ', array_slice($equipment($record), 1)))
                    ->placeholder('Não informado')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($equipment) => $equipment
                        ->whereHas($relation, fn ($revision) => $revision->where(fn ($asset) => $asset->where('asset_snapshot->tag', 'like', '%'.$search.'%')->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%')->orWhere('asset_snapshot->internal_code', 'like', '%'.$search.'%')->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')))
                        ->orWhereHas('asset', fn ($asset) => $asset->whereAny(['tag', 'serial_number', 'internal_code', 'name'], 'like', '%'.$search.'%')))),
                TextColumn::make('workflow_status')->label('Situação')->badge()->listWithLineBreaks()
                    ->description(fn (Certificate $record) => $record->{$relation}?->classification === 'accredited' ? 'Acreditado' : 'Não acreditado')
                    ->state(function (Certificate $record) use ($relation, $showAvailability): array {
                        $labels = [$record->{$relation}?->statusLabel()];
                        if ($showAvailability && $record->document_kind === 'certificate' && $record->current_published_revision_id) {
                            $portalState = $record->portal_available ? 'Disponível no portal' : 'Retido no portal';
                            if ($record->{$relation}?->id !== $record->current_published_revision_id && $record->publishedRevision) {
                                $portalState .= sprintf(' · Rev. %02d', $record->publishedRevision->revision_no);
                            }
                            $labels[] = $portalState;
                        }

                        return $labels;
                    })
                    ->color(fn (Certificate $record, string $state) => match (true) {
                        str_starts_with($state, 'Disponível no portal') => 'success',
                        str_starts_with($state, 'Retido no portal') => 'warning',
                        default => CertificateStatus::from($record->{$relation}->status)->color(),
                    }),
            ])->filters([
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->columnSpanFull()
                    ->placeholder('Todos os clientes')
                    ->modifyFormFieldUsing(fn (Select $field) => $field->searchPrompt('Digite o nome do cliente'))
                    ->options(fn () => Customer::query()
                        ->whereIn('id', ($published ? self::publishedQuery() : self::getEloquentQuery())->select('customer_id'))
                        ->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('origin')->hidden($published)->label('Origem')->placeholder('Todas as origens')->options(['internal' => 'SEND', 'archive' => 'Acervo importado']),
                SelectFilter::make('workflow')->hidden($published)->label('Situação')->placeholder('Todas as situações')
                    ->modifyFormFieldUsing(fn (Select $field) => $field->helperText(match (true) {
                        ! $canApprove => null,
                        app(TenantContext::class)->tenant()->usesProfileCertificateApproval() => '“Certificados que posso aprovar” inclui todos os serviços e classificações após a conferência.',
                        default => '“Certificados que posso aprovar” considera sua autorização técnica.',
                    }))
                    ->options([
                        'draft' => 'Rascunho', 'to_check' => 'Para conferir', 'to_approve' => 'Para aprovar', 'returned' => 'Devolvido', 'approved' => 'Aprovado', 'published' => 'Publicado', 'cancelled' => 'Cancelado',
                    ] + ($canApprove ? ['my_approval' => 'Certificados que posso aprovar'] : []))
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (! $value) {
                            return $query;
                        }

                        return CertificateWorkQueue::filterWorkflow($query, $value, Filament::auth()->user());
                    }),
                Filter::make('recent_publications')->label('Publicações vigentes do SEND nos últimos 30 dias')
                    ->columnSpanFull()->query(self::recentPublications(...)),
            ])
            ->filtersTriggerAction(fn (Action $action) => $action->button()->label('Filtros'))
            ->filtersFormColumns(2)
            ->filtersResetAction(fn (Action $action) => $action->label('Limpar filtros')->color('gray'))
            ->filtersApplyAction(fn (Action $action) => $action->label('Aplicar filtros'))
            ->recordUrl($editor)
            ->recordAction(fn (Certificate $record) => $record->origin === 'archive' && Gate::allows('view', $record) ? 'archiveDetail' : null)
            ->defaultSort('id', 'desc')->paginated([10, 25, 50])->loadingSkeleton()
            ->emptyStateHeading('Nenhum certificado encontrado')
            ->emptyStateDescription($published ? 'Não há publicações vigentes para os filtros selecionados.' : 'Elabore um certificado a partir de uma execução concluída elegível.');
    }

    /** @return list<string> */
    private static function equipment(Certificate $record, string $relation): array
    {
        $asset = $record->asset ?? $record->{$relation}?->asset_snapshot;

        return array_values(array_unique(array_filter([
            $asset['tag'] ?? null, $asset['name'] ?? null, $asset['internal_code'] ?? null,
        ], filled(...))));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificates::route('/'),
            'queue' => ListCertificateQueue::route('/queue'),
            'published' => ListPublishedCertificates::route('/published'),
            'unpublished' => ListUnpublishedCertificates::route('/unpublished'),
            'label' => PrintCertificateLabel::route('/{record}/label/{revision}'),
            'edit' => EditCertificateDraft::route('/{record}'),
            'revision' => EditCertificateDraft::route('/{record}/revisions/{revision}/edit'),
        ];
    }
}
