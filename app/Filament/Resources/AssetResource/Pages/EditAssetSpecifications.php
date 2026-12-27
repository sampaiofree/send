<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Resources\CertificateResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CertificateNavigation;
use App\Filament\Support\FormErrors;
use App\Models\AssetTypeVersion;
use App\Models\CaseEquipment;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditAssetSpecifications extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected static ?string $title = 'Editar especificações técnicas';

    #[Locked]
    public ?int $expectedVersionId = null;

    #[Locked]
    public array $expectedValues = [];

    #[Locked]
    public array $origin = [];

    public function mount(int|string $record): void
    {
        $this->origin = array_filter(request()->only(['atendimento', 'execucao', 'certificado', 'revisao', 'origem', 'responsavelExecucao', 'filtro', 'busca', 'paginaExecucao']), 'is_scalar');
        if (isset($this->origin['certificado'])) {
            $this->origin += CertificateNavigation::listContext(request()->query());
        }
        parent::mount($record);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        $this->context();
    }

    /** Rebuild the return route from authorized records on every request. */
    private function context(): array
    {
        return once(function () {
            $asset = $this->getRecord();
            $access = new CaseAccess(auth()->user());
            $case = null;
            $area = null;
            $url = AssetResource::getUrl('view', ['record' => $asset]);
            if (isset($this->origin['atendimento'])) {
                $case = ServiceCaseResource::getEloquentQuery()->where('customer_id', $asset->customer_id)->findOrFail($this->origin['atendimento']);
                Gate::authorize('view', $case);
                [$request, $proposal, $order] = $access->records($case);
                [, $document] = CaseAccess::equipmentSource($case, $request, $proposal, $order);
                $source = $order ?? ($request && Gate::allows('recordCustody', $request) ? $request : null);
                if (! $document && $request && ! $proposal) {
                    $document = CaseAccess::receiptRevision($case, $request);
                }
                abort_unless(CaseEquipment::forCase($case, $source, $document)->whereKey($asset->id)->exists(), 404);
                $area = 'recebimento';
                $url = ServiceCaseResource::itemsUrl($case, $area);
            } elseif (isset($this->origin['execucao']) || isset($this->origin['certificado'])) {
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
            }

            return [$case, $area, $url];
        });
    }

    protected function getLayoutData(): array
    {
        [$case, $area] = $this->context();
        if ($case) {
            $tabs = CaseNavigation::areas(...(new CaseAccess(auth()->user()))->records($case));
            CaseNavigation::register($case, $tabs, $area);
        }

        return parent::getLayoutData();
    }

    public function getBreadcrumbs(): array
    {
        [$case, $area, $url] = $this->context();
        if (! $case) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('view', ['record' => $case]) => 'Atendimento #'.$case->display_number,
            $url => match ($area) {
                'execucao' => 'Execução do serviço',
                'recebimento' => 'Equipamentos',
                default => 'Certificado ou laudo',
            },
            $this->getBreadcrumb(),
        ];
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')->label('Cancelar')->color('gray')->url($this->getRedirectUrl());
    }

    public function getSubheading(): string
    {
        $name = $this->record->name;

        return $this->record->internal_code.(filled($name) ? ' · '.$name : '');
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
        // The locked version keeps the original fields available even if another editor changes the asset type.
        $version = fn () => AssetTypeVersion::query()->find($this->expectedVersionId);

        return $schema->components([
            Section::make('Especificações técnicas')
                ->description(fn () => 'Versão '.$version()?->version_no.' · As alterações atualizam o cadastro permanente do equipamento. Os registros históricos são preservados.')
                ->schema(fn () => AssetResource::technicalFields($version()?->schema['fields'] ?? []) ?: [
                    Text::make('Nenhum campo técnico configurado nesta versão.'),
                ])->columns(2)->columnSpanFull(),
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAsset::class)->saveSpecifications(
                Filament::auth()->user(), $record, $this->expectedVersionId, $this->expectedValues, $data['specifications'] ?? [],
            );
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['specifications'])) {
                Notification::make()->danger()->title('Não foi possível salvar as especificações')
                    ->body($failure->errors()['specifications'][0])->send();
            }

            throw FormErrors::forSchema($failure, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->context()[2];
    }
}
