<?php

namespace App\Filament\Resources\AssetCustodyEventResource;

use App\Actions\ServiceCases\AddCaseEquipment;
use App\Actions\ServiceCases\CaseEquipmentRegistration;
use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\AssetCustodyEventType;
use App\Enums\AssetStatus;
use App\Filament\Resources\AssetCustodyEventResource as Receipts;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\ServiceCase;
use App\Services\ServiceCases\EquipmentMode;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

final class AddEquipment
{
    public static function make(ServiceCase $case): Action
    {
        return DrawerDiscard::protect(
            Action::make('addEquipment')->label('Adicionar equipamento')->icon('heroicon-m-plus')
                ->extraAttributes(['class' => 'send-custody-action', 'data-add-equipment' => true])
                ->authorize(fn () => AddCaseEquipment::canIdentify($case))
                ->slideOver()->modalWidth(Width::TwoExtraLarge)->modalHeading('Adicionar equipamento')
                ->modalSubmitActionLabel(fn (Action $action) => ($action->getRawData()['receive_now'] ?? false)
                    ? 'Adicionar e receber' : 'Adicionar equipamento')
                ->extraModalFooterActions(fn (Action $action) => [
                    $action->makeModalSubmitAction('addAnother', ['another' => true])->label('Salvar e adicionar outro'),
                ]),
            'Descartar alterações?',
            'As escolhas e os dados de recebimento serão descartados. Equipamentos já cadastrados neste painel permanecerão no atendimento.',
            'Descartar',
        )->extraModalWindowAttributes([
            'class' => 'send-add-equipment',
            'novalidate' => true,
            'x-on:reset-schema-component-state.window' => <<<'JS'
                if ($event.detail.livewireId === $wire.$id && $event.detail.schemaKey === 'mountedActionSchema' + registrationIndex) {
                    $nextTick(() => {
                        initialRegistration = JSON.stringify($wire.mountedActions[registrationIndex]?.data)
                        $el.querySelector('.fi-select-input-btn')?.focus()
                    })
                }
                JS,
        ], merge: true)
            ->schema(fn () => self::fields($case))
            ->action(function (Action $action, Schema $schema, array $arguments, array $data) use ($case): void {
                Receipts::saveEquipment($action, $case, $data);
                if ($arguments['another'] ?? false) {
                    $schema->rawState([])->fill();
                    $schema->dispatchClientSideStateReset();
                    $action->halt();
                }
            });
    }

    private static function fields(ServiceCase $case): array
    {
        $registration = new RegistrationActions(new CaseEquipmentRegistration($case));
        $source = AddCaseEquipment::receiptSource($case);
        $canReceive = $source !== null;
        $document = $source ? ItemEquipment::receiptDocument($source) : AddCaseEquipment::assignmentDocument($case);
        $modes = $choices = [];
        if ($document) {
            $lines = $document->items()->with('equipmentLinks')->get(['id', 'service_id', 'asset_id', 'planned_mode']);
            $lineModes = EquipmentMode::lineModes($document, $lines);
            $modes = EquipmentMode::forLines($lines, $lineModes);
            foreach ($lines as $line) {
                $choices[class_basename($line).'-'.$line->id] = $lineModes[$line->id] ?? null;
            }
        }
        $canReceiveSelection = static fn (Get $get): bool => $canReceive
            && ($modes[$get->integer('asset_id')] ?? null) !== 'field'
            && ! array_intersect(array_filter($get->array('service_lines'), 'is_string'), array_keys($choices, 'field', true));

        return [
            Select::make('asset_id')->label('Equipamento do cliente')->required()->rule('integer')->live()
                ->tap(CatalogFields::searchable(...))->placeholder('Buscar por código, nome, TAG ou série')
                ->options(fn (Get $get) => Asset::query()->where('customer_id', $case->customer_id)
                    ->unless($canReceive && $get->boolean('receive_now'), fn ($query) => $query->where('status', AssetStatus::Active))
                    ->orderBy('internal_code')->get(['id', 'internal_code', 'tag', 'name', 'serial_number', 'status'])
                    ->mapWithKeys(fn (Asset $asset) => [
                        $asset->id => CatalogFields::assetLabel($asset).($asset->status === AssetStatus::Active ? '' : ' · '.$asset->status->getLabel()),
                    ]))
                ->afterStateUpdated(function (Set $set, $state) use ($modes): void {
                    $set('service_lines', []);
                    if (($modes[(int) $state] ?? null) === 'field') {
                        $set('receive_now', false);
                    }
                })
                ->belowContent($registration->asset(fn () => $case->customer_id)),
            Group::make()->hiddenWhenAllChildComponentsHidden()->schema(function (Get $get) use ($case, $canReceive, $choices): array {
                $id = $get->integer('asset_id');
                if (! $id) {
                    return [];
                }
                $receive = $canReceive && $get->boolean('receive_now');
                $asset = ReceiptServices::forAsset($case, $id, $receive);
                if (! $asset || (! $asset['options'] && $get->blank('service_lines'))) {
                    return [];
                }

                $keys = array_filter($get->array('service_lines'), 'is_string');
                $selected = array_values(array_filter(array_intersect_key($choices, array_flip($keys))));

                return [
                    Select::make('service_lines')->key('service-lines-'.$id.'-'.(int) $receive)
                        ->label("Serviço para {$asset['label']} (opcional)")
                        ->placeholder('Selecione uma opção')->multiple()->searchable()->options($asset['options'])->live()
                        ->disableOptionWhen(fn (string $value): bool => ! EquipmentMode::allows($selected[0] ?? null, $choices[$value] ?? null)),
                ];
            }),
            Toggle::make('receive_now')->label('Registrar recebimento agora')->visible($canReceiveSelection)
                ->helperText('Ative se o cliente já entregou o equipamento. A entrada ficará disponível para emissão do recibo.')
                ->default(false)->live()->afterStateUpdated(function (Get $get, Set $set, bool $state) use ($case): void {
                    // A custody operator may only be allowed to assign services during a receipt.
                    if (! $state && $get->filled('service_lines') && ! AddCaseEquipment::assignmentDocument($case)) {
                        $set('service_lines', []);
                    }
                }),
            Group::make(Receipts::eventFields(AssetCustodyEventType::Received, 'receive_now', single: true))
                ->visible(fn (Get $get) => $canReceiveSelection($get) && $get->boolean('receive_now')),
        ];
    }
}
