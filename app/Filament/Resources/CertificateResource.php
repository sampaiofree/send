<?php

namespace App\Filament\Resources;

use App\Enums\CertificateStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\CertificateResource\Pages\ListCertificateQueue;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListPublishedCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListUnpublishedCertificates;
use App\Models\Certificate;
use App\Services\Certificates\CertificateWorkQueue;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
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

    public static function publishedQuery(): Builder
    {
        return self::getEloquentQuery()->without('workingRevision')->with('publishedRevision')
            ->whereHas('publishedRevision', fn (Builder $revision) => $revision->where('status', 'published'));
    }

    public static function recentPublications(Builder $query): Builder
    {
        return $query->whereHas('publishedRevision', fn (Builder $revision) => $revision
            ->where('status', 'published')->where('published_at', '>=', now()->subDays(30)));
    }

    public static function table(Table $table): Table
    {
        $published = $table->getLivewire() instanceof ListPublishedCertificates;
        $canApprove = Filament::auth()->user()->hasPermission(PermissionKey::CertificatesApprove);
        $relation = $published ? 'publishedRevision' : 'workingRevision';

        return $table->columns([
            TextColumn::make('document')->label('Certificado')->state(fn (Certificate $record) => $record->number?->display_number ?? ($record->document_kind === 'report' ? 'Laudo #' : 'Certificado #').$record->id)
                ->description(fn (Certificate $record) => view('filament.certificates.row-description', ['revision' => $record->{$relation}]))
                ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->whereHas('number', fn ($number) => $number->where('display_number', 'like', '%'.$search.'%'))
                    ->orWhereHas($published ? 'publishedRevision' : 'draft', fn ($revision) => $revision->where('service_snapshot->work_order_number', 'like', '%'.$search.'%')))),
            TextColumn::make('customer_name')->label('Cliente')->state(fn (Certificate $record) => $record->{$relation}?->customer_snapshot['legal_name'] ?? null)->wrap()->visibleFrom('md')
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas($relation, fn ($revision) => $revision->where('customer_snapshot->legal_name', 'like', '%'.$search.'%'))),
            TextColumn::make('equipment')->label('Equipamento')->state(fn (Certificate $record) => implode(' · ', array_filter([
                $record->{$relation}?->asset_snapshot['tag'] ?? null, $record->{$relation}?->asset_snapshot['name'] ?? $record->{$relation}?->asset_snapshot['internal_code'] ?? null,
            ])))->wrap()->visibleFrom('md')
                ->searchable(query: fn (Builder $query, string $search) => $query->whereHas($relation, fn ($revision) => $revision->where(fn ($asset) => $asset->where('asset_snapshot->tag', 'like', '%'.$search.'%')->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%')->orWhere('asset_snapshot->internal_code', 'like', '%'.$search.'%')->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')))),
            TextColumn::make('classified')->label('Classificação')->state(fn (Certificate $record) => $record->{$relation}?->classification === 'accredited' ? 'Acreditado' : 'Não acreditado')->visibleFrom('lg'),
            TextColumn::make($relation.'.revision_no')->label('Revisão')->formatStateUsing(fn ($state) => str_pad((string) $state, 2, '0', STR_PAD_LEFT))->visibleFrom('md'),
            TextColumn::make('workflow_status')->label('Situação')->state(fn (Certificate $record) => $record->{$relation}?->statusLabel())
                ->badge()->color(fn (Certificate $record) => CertificateStatus::from($record->{$relation}->status)->color()),
            TextColumn::make($published ? 'publishedRevision.published_at' : 'workingRevision.performed_on')->label($published ? 'Publicação' : 'Data de execução do serviço')->date('d/m/Y')->visibleFrom('xl'),
        ])->filters([
            Filter::make('recent_publications')->label('Publicações vigentes dos últimos 30 dias')->query(self::recentPublications(...)),
            SelectFilter::make('workflow')->hidden($published)->label('Situação')
                ->modifyFormFieldUsing(fn (Select $field) => $field->helperText($canApprove
                    ? '“Certificados que posso aprovar” exibe os documentos que sua autorização técnica permite aprovar.' : null))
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
        ])->recordUrl(fn (Certificate $record) => $published
            ? self::getUrl('revision', ['record' => $record->id, 'revision' => $record->publishedRevision->revision_no])
            : self::getUrl('edit', ['record' => $record->id]))
            ->defaultSort('id', 'desc')->paginated([10, 25, 50])->loadingSkeleton()
            ->emptyStateHeading('Nenhum certificado encontrado')
            ->emptyStateDescription($published ? 'Não há publicações vigentes para os filtros selecionados.' : 'Elabore um certificado a partir de uma execução concluída elegível.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificates::route('/'),
            'queue' => ListCertificateQueue::route('/queue'),
            'published' => ListPublishedCertificates::route('/published'),
            'unpublished' => ListUnpublishedCertificates::route('/unpublished'),
            'edit' => EditCertificateDraft::route('/{record}'),
            'revision' => EditCertificateDraft::route('/{record}/revisions/{revision}/edit'),
        ];
    }
}
