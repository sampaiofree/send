<?php

namespace App\Filament\Support;

use App\Models\Service;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/** Shared drawer for the request and proposal in an Atendimento. */
final class CaseItemFields
{
    public const EQUIPMENT_ICONS = [
        'none' => 'heroicon-o-minus-circle',
        'type' => 'heroicon-o-queue-list',
        'asset' => 'heroicon-o-magnifying-glass',
    ];

    public static function schema(array $fields, RegistrationActions $catalog, bool $request): array
    {
        $hidden = $details = $selectors = [];
        foreach ($fields as $field) {
            if ($field instanceof Hidden) {
                $hidden[] = $field;
            } elseif ($field instanceof Field && in_array($field->getName(), ['asset_id', 'asset_type_id', 'service_id', 'description', 'classification_hint'], true)) {
                $selectors[$field->getName()] = $field;
            } else {
                $details[] = $field;
            }
        }

        $kind = ToggleButtons::make('kind')->label('Equipamento (opcional)')->default('none')->required(! $request)->markAsRequired(false)->inline()->live()->columnSpanFull()
            ->options(['none' => 'Identificar depois', 'type' => 'Por tipo', 'asset' => 'Equipamento do cliente'])
            ->icons(self::EQUIPMENT_ICONS)->extraAttributes(['class' => 'send-choice send-equipment-choice']);
        $type = $selectors['asset_type_id']->visible(fn (Get $get) => $get('kind') === 'type')->required(false)->columnSpanFull();
        $asset = $selectors['asset_id']->visible(fn (Get $get) => $get('kind') === 'asset')->required()->columnSpanFull();

        if ($request) {
            $kind->dehydrated(false)->afterStateUpdated(fn (ToggleButtons $component, $livewire, $old, $state) => $livewire->selectEquipment($component, $old, $state));
        } else {
            $kind->afterStateUpdated(function (Set $set, ToggleButtons $component) {
                $set('asset_id', null);
                $set('asset_type_id', null);
                self::syncService($component);
            });
            foreach ([$type, $asset] as $selector) {
                $selector->live()->afterStateUpdated(fn (Select $component) => self::syncService($component));
            }
        }

        $hasEquipment = fn (Get $get) => filled($get('asset_id')) || filled($get('asset_type_id'));
        $options = function (Get $get, $livewire) use ($catalog, $request, $hasEquipment) {
            if (! $hasEquipment($get)) {
                return $catalog->services()->pluck('name', 'id')->all();
            }
            $typeId = $get('asset_type_id');
            if ($get('asset_id')) {
                $typeId = $request
                    ? ($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null)
                    : $catalog->assetTypeId($livewire->getRecord()->customer_id, $get('asset_id'));
            }

            // Preserve a previously recorded request even if the catalog has changed.
            $saved = $request && $get('id') ? $livewire->getRecord()->items->find($get('id')) : null;
            $original = $saved && $saved->asset_id == $get('asset_id') && $saved->asset_type_id == $get('asset_type_id')
                && $saved->service_id == $get('service_id') ? $saved->service_id : null;

            return $catalog->services()->filter(fn (Service $service) => $service->id === $original
                || ($typeId && $service->acceptsAssetType((int) $typeId)))->pluck('name', 'id')->all();
        };
        $adding = fn (Field|Group $component, $livewire) => ($livewire->originalItem['new'] ?? false)
            && $component->getContainer()->getStatePath() === 'data.items.'.$livewire->originalItem['key'];
        $showDetails = fn ($component, Get $get, $livewire) => ! $adding($component, $livewire)
            || filled($get('service_id'))
            || ($request && $hasEquipment($get))
            || ($request && filled($get('description')))
            || ($request && ! $options($get, $livewire));
        $service = $selectors['service_id']->columnSpanFull()->visible(true)->options($options)
            ->afterStateUpdated(function (Get $get, Set $set, $state) use ($catalog, $hasEquipment) {
                if ($get('kind') !== 'asset' && ! $hasEquipment($get) && ($id = $catalog->services()->get($state)?->soleAssetTypeId())) {
                    $set('kind', 'type');
                    $set('asset_type_id', $id, shouldCallUpdatedHooks: true);
                }
            })
            ->required(! $request)
            ->hint(fn (Get $get, $livewire) => ! $options($get, $livewire)
                ? ($request ? 'Nenhum serviço compatível. Você pode salvar apenas a descrição.' : 'Nenhum serviço compatível com esta escolha.')
                : ($request ? 'Opcional se você informar a descrição.' : null));
        $invalidService = fn (Get $get, $livewire) => ! $request && $get('service_id') && ! isset($options($get, $livewire)[$get('service_id')]);
        $serviceNotice = Callout::make(fn (Get $get, $livewire) => $invalidService($get, $livewire)
            ? 'O serviço escolhido é incompatível com o equipamento.'
            : 'Apenas um serviço compatível com a seleção atual.')
            ->description('Para consultar outros serviços, altere o equipamento ou escolha Identificar depois.')
            ->warning()
            ->extraAttributes(['role' => 'status'])
            ->columnSpanFull()
            ->visible(fn (Get $get, $livewire) => $hasEquipment($get) && ($invalidService($get, $livewire) || count($options($get, $livewire)) === 1));
        $description = $selectors['description']->visible(fn ($component, Get $get, $livewire) => $request || $showDetails($component, $get, $livewire));
        if ($request) {
            $description->live(onBlur: true);
        }

        return [
            ...$hidden, $service, $kind, $type, $asset, $serviceNotice,
            ...($request ? [] : [$selectors['classification_hint']]),
            $description,
            Group::make($details)->columns(2)->columnSpanFull()->visible($showDetails),
        ];
    }

    public static function syncService(Field $field): void
    {
        $service = $field->getContainer()->getComponentByStatePath('service_id', withHidden: true);
        if (! $service->isVisible()) {
            return;
        }
        $options = $service->getOptions();
        $current = $service->getState();
        if (isset($options[$current])) {
            return;
        }
        $get = $service->makeGetUtility();
        $hasScope = $get('asset_id') || $get('asset_type_id');
        $next = $hasScope && count($options) === 1 ? array_key_first($options) : null;
        if ($current || $next) {
            $field->getLivewire()->updatingInteractsWithSchemas($service->getStatePath());
            $service->makeSetUtility()('service_id', $next, shouldCallUpdatedHooks: true);
        }
    }
}
