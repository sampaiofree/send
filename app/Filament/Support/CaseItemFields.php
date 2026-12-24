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

        $kind = ToggleButtons::make('kind')->label('Equipamento')->required()->inline()->live()->columnSpanFull()
            ->options(['type' => 'Por tipo', 'asset' => 'Equipamento do cliente', 'none' => 'Sem equipamento']);
        $type = $selectors['asset_type_id']->visible(fn (Get $get) => $get('kind') === 'type')->required()->columnSpanFull();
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

        $ready = fn (Get $get) => match ($get('kind')) {
            'asset' => filled($get('asset_id')),
            'type' => filled($get('asset_type_id')),
            'none' => true,
            default => false,
        };
        $options = function (Get $get, $livewire) use ($catalog, $request) {
            $none = $get('kind') === 'none';
            $typeId = $get('asset_type_id');
            if ($get('kind') === 'asset') {
                $typeId = $request
                    ? ($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null)
                    : $catalog->assetTypeId($livewire->getRecord()->customer_id, $get('asset_id'));
            }

            // Preserve a previously recorded request even if the catalog has changed.
            $saved = $request && $get('id') ? $livewire->getRecord()->items->find($get('id')) : null;
            $original = $saved && $saved->asset_id == $get('asset_id') && $saved->asset_type_id == $get('asset_type_id')
                && $saved->service_id == $get('service_id') ? $saved->service_id : null;

            return $catalog->services()->filter(fn (Service $service) => $service->id === $original || ($none
                ? ! $service->requires_asset
                : $typeId && $service->acceptsAssetType((int) $typeId)))->pluck('name', 'id')->all();
        };
        $adding = fn (Field|Group $component, $livewire) => ($livewire->originalItem['new'] ?? false)
            && $component->getContainer()->getStatePath() === 'data.items.'.$livewire->originalItem['key'];
        $showDetails = fn ($component, Get $get, $livewire) => ! $adding($component, $livewire)
            || ($ready($get) && (filled($get('service_id')) || ($request && $get('kind') !== 'none' && ! $options($get, $livewire))));
        $service = $selectors['service_id']->columnSpanFull()->visible($ready)->options($options)
            ->required(fn (Get $get, $livewire) => ! $request || ($get('kind') !== 'none' && blank($get('description')) && $options($get, $livewire)))
            ->hint(fn (Get $get, $livewire) => ! $options($get, $livewire)
                ? ($request ? 'Nenhum serviço compatível. Você pode salvar apenas a descrição.' : 'Nenhum serviço compatível com esta escolha.')
                : ($request && $get('kind') === 'none' ? 'Opcional se você informar a descrição.' : null));
        $invalidService = fn (Get $get) => ! $request && $get('kind') !== 'none'
            && $catalog->services()->get($get('service_id'))?->requires_asset === false;
        $serviceNotice = Callout::make(fn (Get $get) => $invalidService($get)
            ? $catalog->services()->get($get('service_id'))->name.' não se aplica a equipamentos.'
            : 'Apenas um serviço compatível com a seleção atual.')
            ->description(fn (Get $get) => $invalidService($get)
                ? 'Escolha outro serviço ou selecione Sem equipamento.'
                : 'Para consultar outros serviços, altere o equipamento.')
            ->warning()
            ->extraAttributes(['role' => 'status'])
            ->columnSpanFull()
            ->visible(fn (Get $get, $livewire) => $ready($get) && ($invalidService($get) || count($options($get, $livewire)) === 1));
        $description = $selectors['description']->visible(fn ($component, Get $get, $livewire) => $get('kind') === 'none'
            || $showDetails($component, $get, $livewire));

        $classification = $request ? [] : [
            $selectors['classification_hint']->hidden(fn (Get $get) => ! $ready($get)),
        ];

        return [
            ...$hidden, $kind, $type, $asset,
            Group::make(fn (Get $get) => $get('kind') === 'none'
                ? [clone $description, clone $service, clone $serviceNotice, ...$classification]
                : [clone $service, clone $serviceNotice, ...$classification, clone $description])->columnSpanFull(),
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
        $next = count($options) === 1 ? array_key_first($options) : null;
        if ($current || $next) {
            $field->getLivewire()->updatingInteractsWithSchemas($service->getStatePath());
            $service->makeSetUtility()('service_id', $next, shouldCallUpdatedHooks: true);
        }
    }
}
