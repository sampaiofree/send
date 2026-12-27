<?php

namespace App\Livewire\ServiceCases;

use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\ServiceCases\RemoveCaseEquipment;
use App\Enums\AssetCustodyEventType;
use App\Enums\AssetStatus;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\AssetCustodyEventResource\AddEquipment;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\AssetResource;
use App\Models\Asset;
use App\Models\CaseEquipment;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Services\PlannedMode;
use App\Services\ServiceCases\CaseAccess;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Throwable;

final class CaseCustody extends CaseTable
{
    #[Locked]
    public array $removal = [];

    #[On('case-equipment-changed')]
    #[On('case-items-saved')]
    #[On('case-custody-saved')]
    public function refreshLinks(): void
    {
        $this->flushCachedTableRecords();
    }

    private function removeEquipmentAction(ServiceCase $case): Action
    {
        return Action::make('removeEquipment')->label('Remover do atendimento')
            ->color('danger')->icon('heroicon-o-link-slash')->requiresConfirmation()
            ->mountUsing(function (CaseEquipment $record) use ($case): void {
                $this->removal = app(RemoveCaseEquipment::class)->preview(auth()->user(), $case, $record->id);
            })
            ->modalHeading(fn () => filled($this->removal['blocked'] ?? null)
                ? 'Não é possível remover este equipamento' : 'Remover equipamento do atendimento?')
            ->modalDescription(function (CaseEquipment $record): string {
                if ($reason = $this->removal['blocked'] ?? null) {
                    return $reason;
                }
                $count = $this->removal['count'] ?? 0;
                $impact = match ($count) {
                    0 => '',
                    1 => ' O serviço continuará no rascunho, sem o vínculo e os dados deste equipamento.',
                    default => " Os $count serviços continuarão no rascunho, sem os vínculos e os dados deste equipamento.",
                };

                return "O equipamento {$record->internal_code} sairá deste atendimento.$impact Ele continuará cadastrado para o cliente.";
            })
            ->modalSubmitAction(fn (Action $action) => filled($this->removal['blocked'] ?? null) ? false : $action)
            ->modalSubmitActionLabel('Remover do atendimento')
            ->modalCancelActionLabel(fn () => filled($this->removal['blocked'] ?? null) ? 'Fechar' : 'Cancelar')
            ->action(function (CaseEquipment $record, Action $action) use ($case): void {
                if (filled($this->removal['blocked'] ?? null) || empty($this->removal['fingerprint'])) {
                    $action->cancel();
                }
                try {
                    app(RemoveCaseEquipment::class)->execute(auth()->user(), $case, $record->id, $this->removal['fingerprint']);
                } catch (AuthorizationException $failure) {
                    throw $failure;
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Confira o vínculo do equipamento')->body($failure->getMessage())->send();
                    $action->cancel();
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Não foi possível remover o equipamento')
                        ->body('Atualize o atendimento e tente novamente.')->send();
                    $action->cancel();
                }
                $this->removal = [];
                $this->flushCachedTableRecords();
                $this->dispatch('case-items-saved');
            })->successNotificationTitle('Equipamento removido do atendimento');
    }

    public function table(Table $table): Table
    {
        $case = $this->authorizedCase();
        $zone = app(TenantContext::class)->tenant()->timezone;
        [$request, $proposal, $order] = (new CaseAccess(auth()->user()))->records($case);
        $source = $order ?? ($request && Gate::allows('recordCustody', $request) ? $request : null);
        [$owner, $document] = CaseAccess::equipmentSource($case, $request, $proposal, $order);
        abort_unless($source || ($owner && Gate::allows($owner instanceof Proposal ? 'assignEquipment' : 'update', $owner))
            || CaseAccess::canStartReceipt($case, $proposal, $order), 403);
        if ($order) {
            Gate::authorize('view', $order);
        }
        if (! $document && $request && ! $proposal) {
            $document = CaseAccess::receiptRevision($case, $request);
        }
        $canReceive = $source && Gate::allows('receive', $source);
        $canViewReceipts = $source && Gate::allows('viewCustodyReceipts', $case);
        $canRemove = IdentifyCaseEquipment::allowed(auth()->user(), $case);

        $services = [];
        $available = [];
        $modes = [];
        if ($document) {
            $lines = $document->items()->with('equipmentLinks')->get(['id', 'asset_id', 'asset_type_id', 'service_id', 'quantity', 'planned_mode']);
            $lineModes = EquipmentMode::lineModes($document, $lines);
            $modes = EquipmentMode::forLines($lines, $lineModes);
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
                    $available[] = [$key, $service, $line->asset_type_id, $lineModes[$line->id] ?? null];
                }
            }
        }
        $externalIds = array_keys($modes, 'field', true);
        $notApplicable = static fn (CaseEquipment $record): bool => $record->movement_id === null && ($modes[$record->id] ?? null) === 'field';
        $query = CaseEquipment::forCase($case, $source, $document, $canViewReceipts);
        if (in_array('field', array_column($available, 3), true)) {
            // Check open custody across cases in one batch for the current page.
            $query->afterQuery(static function (Collection $records): void {
                if (! $records->first() instanceof CaseEquipment) {
                    return;
                }
                $inCustody = EquipmentMode::inCustody($records->pluck('id')->all());
                foreach ($records as $record) {
                    $record->in_custody = isset($inCustody[$record->id]);
                }
            });
        }
        $actions = [];
        if ($canReceive) {
            $actions[] = ReceiveEquipment::make($source, fromRow: true)->icon('heroicon-o-inbox-arrow-down')
                ->visible(fn (CaseEquipment $record) => $record->movement_id === null && ! $notApplicable($record));
        }
        if ($available) {
            $actions[] = Action::make('linkService')->label('Vincular serviço')->icon('heroicon-o-link')
                ->visible(static function (CaseEquipment $record) use ($services, $available, $modes): bool {
                    if ($record->status !== AssetStatus::Active) {
                        return false;
                    }
                    foreach ($available as [$key, $service, $type, $mode]) {
                        if (! isset($services[$record->id][$key]) && (! $type || $type === $record->asset_type_id)
                            && $service->acceptsAssetType($record->asset_type_id)
                            && EquipmentMode::allows($modes[$record->id] ?? null, $mode, $record->in_custody ?? false)) {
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
        $actions[] = Action::make('editEquipment')->label('Editar equipamento')->icon('heroicon-o-pencil-square')
            ->visible(Gate::allows('viewAny', Asset::class))
            ->url(fn (CaseEquipment $record) => AssetResource::getUrl('edit', ['record' => $record->id, 'atendimento' => $case->id]));

        return $table->heading(null)->extraAttributes(['class' => 'send-custody-table', 'role' => 'region', 'aria-label' => 'Equipamentos'])->stackedOnMobile()
            ->query($query)
            ->headerActions([AddEquipment::make($case)])
            ->searchPlaceholder('Código, nome, TAG ou série')
            ->filtersTriggerAction(fn (Action $action) => $action->button()->label('Filtros')->icon('heroicon-o-funnel')
                ->extraAttributes(fn (Action $action) => ['class' => 'send-custody-filters', 'data-count' => $action->getBadge()]))
            ->columnManagerTriggerAction(fn (Action $action) => $action->button()->label('Colunas')->icon('heroicon-o-view-columns')
                ->extraAttributes(['class' => 'send-custody-columns']))
            ->columns([
                TextColumn::make('internal_code')->label('Equipamento')->weight('semibold')->wrap()
                    ->state(fn (CaseEquipment $record) => implode(' · ', array_filter([$record->internal_code, $record->name])))
                    ->formatStateUsing(fn (CaseEquipment $record) => view('filament.service-cases.custody-name', ['equipment' => $record]))
                    ->description(fn (CaseEquipment $record) => view('filament.custody.row-description', ['equipment' => $record, 'services' => $services]))
                    ->searchable(['internal_code', 'name', 'tag', 'serial_number']),
                ViewColumn::make('services')->label('Serviços')->visibleFrom('md')
                    ->view('filament.service-cases.equipment-links', compact('services')),
                TextColumn::make('planned_mode')->label('Modalidade')
                    ->state(fn (CaseEquipment $record) => $modes[$record->id] ?? null)
                    ->formatStateUsing(fn (string $state) => $state === 'mixed' ? 'Mista' : PlannedMode::OPTIONS[$state])
                    ->placeholder('A definir'),
                TextColumn::make('movement.event_type')->visible((bool) $source || ! $case->customer_request_id)->label('Situação')->badge()
                    ->default(fn (CaseEquipment $record) => $notApplicable($record) ? 'Não se aplica' : 'Não recebido')
                    ->icon(fn ($state) => match ($state) {
                        AssetCustodyEventType::Received => 'heroicon-o-inbox-arrow-down',
                        AssetCustodyEventType::ConditionChecked => 'heroicon-o-clipboard-document-check',
                        AssetCustodyEventType::Released => 'heroicon-o-arrow-up-tray',
                        AssetCustodyEventType::Returned => 'heroicon-o-check-circle',
                        'Não se aplica' => null,
                        default => 'heroicon-o-cube',
                    })
                    ->color(fn ($state) => $state instanceof AssetCustodyEventType ? $state->getColor() : 'gray'),
                TextColumn::make('receipt_status')->visible($canViewReceipts)->label('Recibo')->badge()->placeholder('—')
                    ->formatStateUsing(fn (string $state) => $state === 'issued' ? 'Emitido' : 'Não emitido')
                    ->color(fn (string $state) => $state === 'issued' ? 'success' : 'gray'),
                TextColumn::make('movement.occurred_at')->visible((bool) $source)->label('Data da última movimentação')->date('d/m/Y')->timezone($zone)
                    ->description(fn (CaseEquipment $record) => $record->movement?->occurred_at?->timezone($zone)->format('H:i'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('last_movement.occurred_at', $direction))->visibleFrom('md'),
                TextColumn::make('movement.recordedBy.user.name')->visible((bool) $source)->label('Registrado por')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('movement.external_person_name')->visible((bool) $source)->label('Pessoa de contato')->toggleable(isToggledHiddenByDefault: true)->wrap(),
            ])->filters([
                SelectFilter::make('event_type')->visible((bool) $source)->label('Situação')->options(['not_received' => 'Não recebido', 'not_applicable' => 'Não se aplica']
                    + collect(AssetCustodyEventType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->getLabel()])->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'not_received' => $query->whereNull('last_movement.movement_id')->whereIntegerNotInRaw('assets.id', $externalIds),
                        'not_applicable' => $query->whereNull('last_movement.movement_id')->whereIntegerInRaw('assets.id', $externalIds),
                        default => $query->where('last_movement.event_type', $data['value']),
                    }),
            ])->recordActionsColumnLabel('Ações')->recordActions([
                AssetCustodyEventResource::movementActions($actions, $canRemove ? [$this->removeEquipmentAction($case)] : [])->button()->label('Ações')->size('sm')->color('gray')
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
