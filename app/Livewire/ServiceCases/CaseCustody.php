<?php

namespace App\Livewire\ServiceCases;

use App\Actions\ServiceCases\CaseEquipmentRegistration;
use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\AssetCustodyEventType;
use App\Enums\AssetStatus;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\CaseEquipment;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Services\ServiceCases\CaseAccess;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

final class CaseCustody extends CaseTable
{
    #[On('case-equipment-changed')]
    #[On('case-custody-saved')]
    public function refreshLinks(): void
    {
        $this->flushCachedTableRecords();
    }

    private function identifyAction(ServiceCase $case): Action
    {
        return DrawerDiscard::protect(
            Action::make('addEquipment')->label('Apenas adicionar')->icon('heroicon-o-cube')
                ->authorize(fn () => IdentifyCaseEquipment::allowed(auth()->user(), $case))
                ->slideOver()->modalHeading('Adicionar sem recebimento')->modalSubmitActionLabel('Adicionar ao atendimento')
                ->modalDescription('Use esta opção para serviços em campo ou quando o equipamento ainda não chegou. Você poderá recebê-lo depois, se necessário.')
                ->schema(function () use ($case) {
                    $registration = new RegistrationActions(new CaseEquipmentRegistration($case));

                    return [
                        Select::make('asset_ids')->label('Equipamentos do cliente')->multiple()->searchable()->required()
                            ->placeholder('Buscar por código, nome, TAG ou série')
                            ->options(fn () => $registration->assets($case->customer_id))
                            ->helperText('A inclusão não vincula serviços nem gera uma entrada para recibo.')
                            ->belowContent($registration->asset(fn () => $case->customer_id)),
                    ];
                })->action(function (array $data) use ($case) {
                    try {
                        app(IdentifyCaseEquipment::class)->execute(auth()->user(), $case, $data['asset_ids']);
                        $this->dispatch('case-items-saved');
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getSchema($this->getMountedActionSchemaName()));
                    }
                })->successNotificationTitle('Equipamentos adicionados ao atendimento'),
            'Descartar alterações?', 'A seleção será descartada. Os equipamentos já cadastrados neste painel permanecerão no atendimento.', 'Descartar',
        );
    }

    public function table(Table $table): Table
    {
        $case = $this->authorizedCase();
        [$request, $proposal, $order] = (new CaseAccess(auth()->user()))->records($case);
        $source = $order ?? ($request && Gate::allows('recordCustody', $request) ? $request : null);
        [$owner, $document] = CaseAccess::equipmentSource($case, $request, $proposal, $order);
        abort_unless($source || ($owner && Gate::allows('update', $owner)) || CaseAccess::canStartReceipt($case, $proposal, $order), 403);
        if ($order) {
            Gate::authorize('view', $order);
        }
        if (! $document && $request && ! $proposal) {
            $document = CaseAccess::receiptRevision($case, $request);
        }
        $canReceive = $source && Gate::allows('receive', $source);
        $canIdentify = IdentifyCaseEquipment::allowed(auth()->user(), $case);
        $add = [];
        if ($canReceive) {
            $add[] = ReceiveEquipment::make($source)->label('Adicionar e receber')->icon('heroicon-o-inbox-arrow-down')
                ->modalDescription('Use esta opção quando o cliente entregar o equipamento. A entrada ficará disponível para emissão do recibo.');
        }
        if ($canIdentify) {
            $add[] = $this->identifyAction($case);
        }
        $help = match (true) {
            $canReceive && $canIdentify => 'Se o equipamento chegou, escolha Adicionar e receber. Para identificá-lo sem entrada física, escolha Apenas adicionar.',
            $canReceive => 'Registre a entrada física dos equipamentos entregues pelo cliente.',
            $canIdentify => 'Adicione equipamentos ao atendimento sem registrar a entrada física.',
            default => null,
        };

        $services = [];
        $available = [];
        if ($document) {
            $lines = $document->items()->with('equipmentLinks')->get(['id', 'asset_id', 'asset_type_id', 'service_id', 'quantity']);
            $catalog = Service::with('assetTypeLinks')->whereKey($lines->pluck('service_id')->filter()->all())
                ->get(['id', 'name', 'active', 'compatibility_mode'])->keyBy('id');
            $mayLink = CaseAccess::mayLink($case, $owner);
            foreach ($lines as $index => $line) {
                $service = $catalog->get($line->service_id);
                $ids = $line->asset_id ? [$line->asset_id] : $line->equipmentLinks->pluck('asset_id')->all();
                // A released order cannot allocate the same service twice to one asset.
                $key = $order ? $line->service_id : $line->id;
                foreach ($ids as $id) {
                    $services[$id][$key] = ($index + 1).' · '.($service?->name ?? 'Serviço a definir');
                }
                if ($mayLink && $service?->active && ItemEquipment::allowsEquipment($line) && count($ids) < (int) $line->quantity) {
                    $available[] = [$key, $service, $line->asset_type_id];
                }
            }
        }
        $actions = [];
        if ($canReceive) {
            $actions[] = ReceiveEquipment::make($source, fromRow: true)->icon('heroicon-o-inbox-arrow-down')
                ->visible(fn (CaseEquipment $record) => $record->movement_id === null);
        }
        if ($available) {
            $actions[] = Action::make('linkService')->label('Vincular serviço')->icon('heroicon-o-link')
                ->visible(static function (CaseEquipment $record) use ($services, $available): bool {
                    if ($record->status !== AssetStatus::Active) {
                        return false;
                    }
                    foreach ($available as [$key, $service, $type]) {
                        if (! isset($services[$record->id][$key]) && (! $type || $type === $record->asset_type_id) && $service->acceptsAssetType($record->asset_type_id)) {
                            return true;
                        }
                    }

                    return false;
                })
                ->extraAttributes(fn (CaseEquipment $record) => [
                    'data-link-service' => true,
                    'aria-label' => 'Vincular serviço ao equipamento '.e($record->internal_code),
                ])
                ->actionJs(fn (CaseEquipment $record) => "\$wire.\$parent.mountAction('linkContractedService', {equipment: {$record->id}, document: '{$document->getTable()}'})");
        }
        $actions[] = Action::make('specifications')->label('Especificações técnicas')->icon('heroicon-o-adjustments-horizontal')
            ->visible(Gate::allows('viewAny', Asset::class))
            ->url(fn (CaseEquipment $record) => AssetResource::getUrl('specifications', ['record' => $record->id, 'atendimento' => $case->id]));

        return $table->heading('Equipamentos')->description($help)
            ->query(CaseEquipment::forCase($case, $source, $document))
            ->headerActions($add ? [ActionGroup::make($add)->button()->label('Adicionar equipamento')->icon('heroicon-m-plus')] : [])
            ->columns([
                TextColumn::make('internal_code')->label('Equipamento')->weight('semibold')->wrap()
                    ->state(fn (CaseEquipment $record) => implode(' · ', array_filter([$record->internal_code, $record->name])))
                    ->description(fn (CaseEquipment $record) => view('filament.custody.row-description', ['equipment' => $record, 'event' => $record->movement, 'services' => $services]))
                    ->searchable(['internal_code', 'name', 'tag', 'serial_number']),
                ViewColumn::make('services')->label('Serviços')->visibleFrom('md')
                    ->view('filament.service-cases.equipment-links', compact('services')),
                TextColumn::make('movement.event_type')->visible((bool) $source || ! $case->customer_request_id)->label('Situação')->badge()->default('Não recebido')
                    ->color(fn ($state) => $state instanceof AssetCustodyEventType ? $state->getColor() : 'gray'),
                TextColumn::make('movement.occurred_at')->visible((bool) $source)->label('Data da última movimentação')->dateTime('d/m/Y H:i')
                    ->timezone(fn () => app(TenantContext::class)->tenant()->timezone)->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('last_movement.occurred_at', $direction))->visibleFrom('md'),
                TextColumn::make('movement.recordedBy.user.name')->visible((bool) $source)->label('Registrado por')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('movement.external_person_name')->visible((bool) $source)->label('Pessoa de contato')->toggleable(isToggledHiddenByDefault: true)->wrap(),
            ])->filters([
                SelectFilter::make('event_type')->visible((bool) $source)->label('Situação')->options(['not_received' => 'Não recebido']
                    + collect(AssetCustodyEventType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->getLabel()])->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'not_received' => $query->whereNull('last_movement.movement_id'),
                        default => $query->where('last_movement.event_type', $data['value']),
                    }),
            ])->recordActionsColumnLabel('Ações')->recordActions([
                AssetCustodyEventResource::movementActions($actions)->button()->label('Ações')->size('sm')->color('gray')
                    ->icon('heroicon-m-chevron-down')->iconPosition('after')->dropdownPlacement('bottom-end')
                    ->extraAttributes(fn (CaseEquipment $record) => [
                        'data-equipment-actions' => true,
                        'aria-label' => 'Ações do equipamento '.e($record->internal_code),
                    ]),
            ])->defaultSort('last_movement.movement_id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading('Nenhum equipamento encontrado')
            ->emptyStateDescription('Equipamentos identificados, vinculados ou recebidos neste atendimento aparecerão aqui.');
    }
}
