<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\Custody\CustodyRegistration;
use App\Actions\CustomerRequests\RequestRegistration;
use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Proposals\ProposalRegistration;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\WorkOrders\WorkOrderRegistration;
use App\Enums\AssetStatus;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\EquipmentServiceLabel;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevisionItem;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Executions\PlannedItemProgress;
use App\Services\ServiceCases\CaseAccess;
use App\Services\ServiceCases\EquipmentMode;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait ManagesItemEquipment
{
    private function equipmentSource(): array
    {
        return CaseAccess::equipmentSource($this->record, ...$this->records());
    }

    private function equipmentLine(array $arguments, bool $lock = false, bool $readOnly = false)
    {
        [$source, $document] = $this->equipmentSource();
        abort_unless($document && $source && $document->getTable() === ($arguments['document'] ?? null), 403);
        abort_unless($readOnly ? Gate::allows('view', $source) : CaseAccess::mayLink($this->record, $source), 403);
        $query = $document->items()->whereKey($arguments['line']);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function linkContractedServiceAction(): Action
    {
        return DrawerDiscard::protect(Action::make('linkContractedService')->label('Vincular serviço')->icon('heroicon-m-plus')
            ->hidden(fn () => $this->tab === 'atendimento')
            ->slideOver()->size('sm')->modalSubmitActionLabel(fn (array $arguments) => ! empty($arguments['start']) ? 'Vincular e continuar' : 'Vincular serviço')
            ->modalDescription(fn (array $arguments) => ! empty($arguments['start']) ? 'Escolha um serviço disponível. O vínculo será salvo antes de abrir a ficha de início.' : 'Escolha um serviço compatível. O saldo indica quantos equipamentos ainda podem ser vinculados. O recebimento físico é registrado separadamente.')
            ->schema(function (array $arguments) {
                [$source, $revision] = $this->equipmentSource();
                abort_unless($revision && CaseAccess::mayLink($this->record, $source), 403);
                $asset = $source->customer->assets()->findOrFail($arguments['equipment']);
                if ($asset->status !== AssetStatus::Active) {
                    return [Select::make('line')->label('Serviço')->required()->options([])
                        ->helperText('Este equipamento foi inativado. Selecione outro equipamento ativo.')];
                }
                $lines = $revision->items()->with('equipmentLinks')->get();
                $lineModes = EquipmentMode::lineModes($revision, $lines);
                $mode = EquipmentMode::forLines($lines, $lineModes)[$asset->id] ?? null;
                $inCustody = isset(EquipmentMode::inCustody([$asset->id])[$asset->id]);
                if (! empty($arguments['start'])) {
                    abort_unless($source instanceof WorkOrder && $source->id === $this->record->work_order_id && $revision->id === $source->current_released_revision_id, 403);
                    Gate::authorize('recordExecution', $source);
                    $lines->load(['executionItems', 'carriedExecutions']);
                    app(PlannedItemProgress::class)->loadDestinations($lines);
                }
                $alreadyLinked = $lines->filter(fn ($line) => $line->asset_id === $asset->id || $line->equipmentLinks->contains('asset_id', $asset->id))->pluck('service_id');
                $catalog = Service::with('assetTypeLinks')->where('active', true)->whereKey($lines->pluck('service_id')->all())->get()->keyBy('id');
                $options = [];
                foreach ($lines as $index => $line) {
                    if ($line->asset_id || ($source instanceof WorkOrder && $alreadyLinked->contains($line->service_id))
                        || ! EquipmentMode::allows($mode, $lineModes[$line->id] ?? null, $inCustody)) {
                        continue;
                    }
                    $service = $catalog->get($line->service_id);
                    $room = (int) $line->quantity - $line->equipmentLinks->count();
                    if (! empty($arguments['start'])) {
                        $room = min($room, (int) app(PlannedItemProgress::class)->calculate($line, $line->coveredExecutions())['available']);
                    }
                    if ($room > 0 && ItemEquipment::allowsEquipment($line) && $service?->acceptsAssetType($asset->asset_type_id)
                        && (! $line->asset_type_id || $line->asset_type_id === $asset->asset_type_id)
                        && ! $line->equipmentLinks->contains('asset_id', $asset->id)) {
                        $number = $line instanceof WorkOrderRevisionItem ? $line->line_no : $index + 1;
                        $options[$line->id] = EquipmentServiceLabel::option($number, $service, $line, $room);
                    }
                }

                return [Select::make('line')->label('Serviço para '.($asset->tag ?: $asset->internal_code))
                    ->required()->searchable()->options($options)->helperText($options ? null : 'Nenhum serviço compatível com saldo disponível.')];
            })->action(function (array $arguments, array $data) {
                try {
                    app(AuthorizationTransaction::class)->run(function () use ($arguments, $data) {
                        $this->record->refresh();
                        $line = $this->equipmentLine(['line' => $data['line'], 'document' => $arguments['document']], true);
                        if (! empty($arguments['start'])) {
                            [$source] = $this->equipmentSource();
                            abort_unless($source instanceof WorkOrder && $line instanceof WorkOrderRevisionItem && $source->current_released_revision_id === $line->work_order_revision_id, 403);
                            Gate::authorize('recordExecution', $source);
                            $progress = app(PlannedItemProgress::class);
                            $progress->loadDestinations(collect([$line]));
                            if (bccomp($progress->calculate($line, $line->coveredExecutions())['available'], '1', 3) < 0) {
                                throw ValidationException::withMessages(['line' => 'Serviço sem saldo disponível. Atualize a lista.']);
                            }
                        }
                        ItemEquipment::add($line, [$arguments['equipment']], 'assignment', 'line');
                    });
                    $this->refreshCaseSummary();
                    $this->dispatch('case-equipment-changed');
                    if (! empty($arguments['start'])) {
                        $this->replaceMountedAction('startService', ['line' => $data['line'], 'asset' => $arguments['equipment']]);
                    }
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getSchema($this->getMountedActionSchemaName()));
                }
            })->successNotificationTitle('Serviço vinculado'),
            'Descartar alterações?', 'A seleção do serviço será perdida.', 'Descartar');
    }

    private function linkedEquipment(array $arguments)
    {
        $line = $this->equipmentLine($arguments, readOnly: true);
        $ids = $line->asset_id ? [$line->asset_id] : $line->equipmentLinks()->pluck('asset_id');
        $assets = Asset::where('customer_id', $line->customer_id)->whereKey($ids)
            ->orderBy('internal_code')->get(['id', 'internal_code', 'name', 'tag', 'serial_number']);
        $service = Service::find($line->service_id);
        [$source] = $this->equipmentSource();
        $progress = null;
        $executions = collect();
        if ($source instanceof WorkOrder && $source->current_released_revision_id && $line instanceof WorkOrderRevisionItem) {
            $line->load(['executionItems.execution.workOrder', 'carriedExecutions.execution.workOrder']);
            $calculator = app(PlannedItemProgress::class);
            $calculator->loadDestinations(collect([$line]));
            $progress = $calculator->calculate($line, $line->coveredExecutions());
            $executions = $line->coveredExecutions()->filter(fn ($item) => Gate::allows('view', $item));
        }

        return view('filament.service-cases.linked-equipment', [
            'progress' => $progress, 'executions' => $executions, 'source' => $source,
            'assets' => $assets, 'quantity' => (int) $line->quantity,
            'service' => $service?->name, 'conditions' => EquipmentServiceLabel::conditions($line),
        ]);
    }

    public function viewEquipmentAction(): Action
    {
        return Action::make('viewEquipment')->label('Equipamentos vinculados')->slideOver()
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(fn (array $arguments) => $this->linkedEquipment($arguments));
    }

    public function linkEquipmentAction(): Action
    {
        return DrawerDiscard::protect(Action::make('linkEquipment')->label('Vincular equipamentos')->slideOver()->modalSubmitActionLabel('Salvar vínculos')->size('sm')
            ->hidden(fn () => $this->tab === 'atendimento')
            ->modalHeading('Equipamentos do serviço')
            ->modalContent(fn (array $arguments) => $this->linkedEquipment($arguments))
            ->schema(function (array $arguments) {
                $line = $this->equipmentLine($arguments);
                abort_if($line->asset_id, 403);
                $service = Service::with('assetTypeLinks')->findOrFail($line->service_id);
                $ids = $line->equipmentLinks()->pluck('asset_id');
                [$source, $document] = $this->equipmentSource();
                $fields = [];
                if ($ids->count() < (int) $line->quantity) {
                    $modes = EquipmentMode::forDocument($document);
                    $planned = EquipmentMode::lineModes($document, collect([$line]))[$line->id] ?? null;
                    $options = function () use ($line, $ids, $service, $modes, $planned) {
                        $assets = Asset::where('customer_id', $line->customer_id)->where('status', AssetStatus::Active)
                            ->whereNotIn('id', $ids)->when($line->asset_type_id, fn ($query, $type) => $query->where('asset_type_id', $type))
                            ->orderBy('internal_code')->get(['id', 'internal_code', 'name', 'tag', 'serial_number', 'asset_type_id']);
                        $inCustody = $planned === 'field' ? EquipmentMode::inCustody($assets->modelKeys()) : [];

                        return $assets->filter(fn ($asset) => $service->acceptsAssetType($asset->asset_type_id)
                            && EquipmentMode::allows($modes[$asset->id] ?? null, $planned, isset($inCustody[$asset->id])))
                            ->mapWithKeys(fn ($a) => [$a->id => implode(' · ', array_filter([$a->internal_code, $a->name, $a->tag, $a->serial_number]))]);
                    };
                    $context = match (true) {
                        $source instanceof Proposal => new ProposalRegistration($source),
                        $source instanceof WorkOrder && Gate::allows('recordExecution', $source) => new ExecutionRegistration($source),
                        $source instanceof WorkOrder && Gate::allows('update', $source) => new WorkOrderRegistration($source),
                        Gate::allows('receive', $source) => new CustodyRegistration($source instanceof WorkOrder ? $source->id : null, $source instanceof WorkOrder ? null : $source->id),
                        default => new RequestRegistration($source),
                    };
                    $registration = new RegistrationActions($context);
                    $fields[] = Select::make('asset_ids')->label('Equipamentos do cliente')->multiple()->searchable()
                        ->belowLabel('Cada equipamento ocupa uma vaga. Cadastrar e vincular não registram o recebimento.')
                        ->options($options)->maxItems((int) $line->quantity - $ids->count())
                        ->placeholder('Buscar por código, nome, TAG ou série')
                        ->belowContent($registration->asset(fn () => $line->customer_id, $service->id, $line->asset_type_id));
                }
                if ($ids->isNotEmpty() && Gate::allows('update', $source)) {
                    $linked = Asset::where('customer_id', $line->customer_id)->whereKey($ids)->orderBy('internal_code')
                        ->get(['id', 'internal_code', 'name', 'tag', 'serial_number']);
                    $fields[] = Select::make('remove')->label('Desvincular do rascunho')->multiple()->searchable()
                        ->options($linked->mapWithKeys(fn ($asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number')))]))
                        ->helperText('Selecione apenas os equipamentos que deseja retirar deste serviço. O cadastro e o histórico de recebimento serão preservados.');
                }

                return $fields;
            })
            ->action(function (array $arguments, array $data) {
                try {
                    app(AuthorizationTransaction::class)->run(function () use ($arguments, $data) {
                        $this->record->refresh();
                        $line = $this->equipmentLine($arguments, true);
                        abort_if($line->asset_id, 403);
                        if (empty($data['asset_ids']) && empty($data['remove'])) {
                            throw ValidationException::withMessages([$line->equipmentLinks()->count() < (int) $line->quantity ? 'asset_ids' : 'remove' => 'Selecione pelo menos um equipamento.']);
                        }
                        if ($remove = $data['remove'] ?? []) {
                            [$source] = $this->equipmentSource();
                            Gate::authorize('update', $source);
                            ItemEquipment::remove($line, $remove, 'remove');
                        }
                        ItemEquipment::add($line, $data['asset_ids'] ?? [], match ($this->tab) {
                            'execucao' => 'assignment',
                            'recebimento' => 'receipt',
                            default => 'planning',
                        }, 'asset_ids');
                    });
                    $this->refreshCaseSummary();
                    $this->dispatch('case-equipment-changed');
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getSchema($this->getMountedActionSchemaName()));
                }
            })->successNotificationTitle('Vínculos atualizados'),
            'Descartar alterações?', 'As alterações nos vínculos com o serviço serão perdidas. Os equipamentos já cadastrados permanecerão no atendimento.', 'Descartar');
    }
}
