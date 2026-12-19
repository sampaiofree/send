<?php

namespace App\Filament\Resources;

use App\Enums\CertificateStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Models\Certificate;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CertificateResource extends Resource
{
    protected static ?string $model = Certificate::class;

    protected static ?string $slug = 'certificates';

    protected static ?string $modelLabel = 'certificado';

    protected static ?string $pluralModelLabel = 'Certificados';

    protected static ?string $navigationLabel = 'Certificados';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['workingRevision', 'number']);
    }

    public static function filterWorkflow(Builder $query, string $value): Builder
    {
        if ($value === 'my_approval') {
            $grants = app(TechnicalAuthorizationResolver::class)->eligibleApprovals(Filament::auth()->user())
                ->join('service_execution_items as approval_item', fn ($join) => $join->on('approval_item.tenant_id', '=', 'technical_authorizations.tenant_id')->on('approval_item.service_id', '=', 'technical_authorizations.service_id'))
                ->whereColumn('approval_item.id', 'certificate_revisions.execution_item_id')
                ->whereColumn('approval_item.customer_id', 'certificate_revisions.customer_id')
                ->whereColumn('technical_authorizations.tenant_id', 'certificate_revisions.tenant_id')
                ->whereRaw('CAST(technical_authorizations.classification AS BINARY) = CAST(certificate_revisions.classification AS BINARY)')->selectRaw('1');

            return self::filterWorkflow($query, 'to_approve')->whereHas('workingRevision', fn (Builder $revision) => $revision->whereExists($grants->toBase()));
        }

        return $query->whereHas('workingRevision', fn (Builder $revision) => match ($value) {
            'to_check' => $revision->where('status', 'awaiting_approval')->whereNull('checked_event_id'),
            'to_approve' => $revision->where('status', 'awaiting_approval')->whereNotNull('checked_event_id'),
            default => $revision->where('status', $value),
        });
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('document')->label('Certificado')->state(fn (Certificate $record) => $record->number?->display_number ?? ($record->document_kind === 'report' ? 'Laudo #' : 'Certificado #').$record->id)
                ->description(fn (Certificate $record) => view('filament.certificates.row-description', ['record' => $record]))
                ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->whereHas('number', fn ($number) => $number->where('display_number', 'like', '%'.$search.'%'))
                    ->orWhereHas('draft', fn ($revision) => $revision->where('service_snapshot->work_order_number', 'like', '%'.$search.'%')))),
            TextColumn::make('customer_name')->label('Cliente')->state(fn (Certificate $record) => $record->workingRevision?->customer_snapshot['legal_name'] ?? null)->wrap()->visibleFrom('md')
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('workingRevision', fn ($revision) => $revision->where('customer_snapshot->legal_name', 'like', '%'.$search.'%'))),
            TextColumn::make('equipment')->label('Equipamento')->state(fn (Certificate $record) => implode(' · ', array_filter([
                $record->workingRevision?->asset_snapshot['tag'] ?? null, $record->workingRevision?->asset_snapshot['name'] ?? $record->workingRevision?->asset_snapshot['internal_code'] ?? null,
            ])))->wrap()->visibleFrom('md')
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('workingRevision', fn ($revision) => $revision->where(fn ($asset) => $asset->where('asset_snapshot->tag', 'like', '%'.$search.'%')->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%')->orWhere('asset_snapshot->internal_code', 'like', '%'.$search.'%')->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')))),
            TextColumn::make('classified')->label('Classificação')->state(fn (Certificate $record) => $record->workingRevision?->classification === 'accredited' ? 'Acreditado' : 'Não acreditado')->visibleFrom('lg'),
            TextColumn::make('workingRevision.revision_no')->label('Rev.')->formatStateUsing(fn ($state) => str_pad((string) $state, 2, '0', STR_PAD_LEFT))->visibleFrom('md'),
            TextColumn::make('workflow_status')->label('Situação')->state(fn (Certificate $record) => $record->workingRevision?->statusLabel())
                ->badge()->color(fn (Certificate $record) => CertificateStatus::from($record->workingRevision->status)->color()),
            TextColumn::make('workingRevision.performed_on')->label('Data real')->date('d/m/Y')->visibleFrom('xl'),
        ])->filters([
            Filter::make('recent_publications')->label('Publicações vigentes dos últimos 30 dias')->query(fn (Builder $query) => $query->whereHas('publishedRevision', fn (Builder $revision) => $revision->where('status', 'published')->where('published_at', '>=', now()->subDays(30)))),
            SelectFilter::make('workflow')->label('Situação')->options(fn () => [
                'draft' => 'Rascunho', 'to_check' => 'Para conferir', 'to_approve' => 'Para aprovar', 'returned' => 'Devolvido', 'approved' => 'Aprovado', 'published' => 'Publicado', 'cancelled' => 'Cancelado',
            ] + (Filament::auth()->user()->hasPermission(PermissionKey::CertificatesApprove) ? ['my_approval' => 'Para aprovar no meu escopo'] : []))->query(function (Builder $query, array $data): Builder {
                $value = $data['value'] ?? null;
                if (! $value) {
                    return $query;
                }

                return self::filterWorkflow($query, $value);
            }),
        ])->recordUrl(fn (Certificate $record) => self::getUrl('edit', ['record' => $record->id]))
            ->defaultSort('id', 'desc')->paginated([10, 25, 50])->loadingSkeleton()
            ->emptyStateHeading('Nenhum certificado em elaboração')
            ->emptyStateDescription('Elabore um certificado a partir de uma execução concluída elegível.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificates::route('/'),
            'edit' => EditCertificateDraft::route('/{record}'),
            'revision' => EditCertificateDraft::route('/{record}/revisions/{revision}/edit'),
        ];
    }
}
