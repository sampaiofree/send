<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CertificateNavigation;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditAssetSpecifications extends EditAssetRecord
{
    protected static ?string $title = 'Editar especificações técnicas';

    #[Locked]
    public array $expectedValues = [];

    #[Locked]
    public array $origin = [];

    public function mount(int|string $record): void
    {
        $this->origin = array_filter(request()->only(['execucao', 'certificado', 'revisao', 'origem', 'responsavelExecucao', 'filtro', 'busca', 'paginaExecucao']), 'is_scalar');
        if (isset($this->origin['certificado'])) {
            $this->origin += CertificateNavigation::listContext(request()->query());
        }
        parent::mount($record);
    }

    protected function returnContext(): array
    {
        if (! isset($this->origin['execucao']) && ! isset($this->origin['certificado'])) {
            return parent::returnContext();
        }

        $asset = $this->getRecord();
        $case = null;
        $items = ServiceExecutionItem::where('customer_id', $asset->customer_id)->where('asset_id', $asset->id);
        if (isset($this->origin['certificado'])) {
            $certificate = Certificate::where('customer_id', $asset->customer_id)->where('origin', 'internal')->findOrFail($this->origin['certificado']);
            Gate::authorize('view', $certificate);
            $item = $items->findOrFail($certificate->execution_item_id);
            $area = in_array($this->origin['origem'] ?? null, ['certificados', 'documentos'], true) ? $this->origin['origem'] : null;
            $revision = isset($this->origin['revisao']) ? $certificate->revisions()->where('revision_no', $this->origin['revisao'])->firstOrFail() : null;
            $url = CertificateResource::getUrl($revision ? 'revision' : 'edit', ['record' => $certificate, 'revision' => $revision?->revision_no, 'origem' => $area] + CertificateNavigation::listContext($this->origin));
        } else {
            $item = $items->findOrFail($this->origin['execucao']);
            Gate::authorize('view', $item);
            $area = 'execucao';
            $url = WorkOrderResource::getUrl('execution-item', ['record' => $item->work_order_id, 'item' => $item->id]
                + array_intersect_key($this->origin, array_flip(['responsavelExecucao', 'filtro', 'busca', 'paginaExecucao'])));
        }
        if ($area && Gate::allows('view', $item->execution->workOrder)) {
            $case = ServiceCaseResource::sourceQuery($item->execution->workOrder)?->first();
        }

        return [$case, $area, $url];
    }

    public function getBreadcrumb(): string
    {
        return 'Especificações técnicas';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->expectedVersionId = $data['asset_type_version_id'];
        $this->expectedValues = $data['specifications'];

        return ['specifications' => AssetResource::formSpecifications($this->expectedValues)];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([$this->specificationSection()]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAsset::class)->saveSpecifications(
                Filament::auth()->user(), $record, $this->expectedVersionId, $this->expectedValues, $data['specifications'] ?? [],
            );
        } catch (ValidationException $failure) {
            throw $this->validationFailure($failure);
        }
    }
}
