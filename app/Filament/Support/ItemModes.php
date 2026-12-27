<?php

namespace App\Filament\Support;

use App\Services\PlannedMode;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\GridDirection;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

final class ItemModes
{
    public static function defaultMode(bool $openingRequest = false): Select|ToggleButtons
    {
        $field = $openingRequest
            ? ToggleButtons::make('default_mode')->label('Modalidade de atendimento')
                ->options([
                    'field' => new HtmlString('<span>'.e(PlannedMode::OPTIONS['field']).' <small>Nas instalações do cliente</small></span>'),
                    'laboratory' => new HtmlString('<span>'.e(PlannedMode::OPTIONS['laboratory']).' <small>Nas instalações permanentes</small></span>'),
                ])
                ->icons(['field' => 'heroicon-o-building-office-2', 'laboratory' => 'heroicon-o-beaker'])
                ->columns(['default' => 2])->gridDirection(GridDirection::Row)->fullWidth()->columnSpanFull()
                ->extraAttributes(['class' => 'send-request-mode'])
            : Select::make('default_mode')->label('Modalidade padrão')->options(PlannedMode::OPTIONS)->placeholder('A definir');

        return $field->default('laboratory')->live();
    }

    public static function header(Collection $services, string $kind, bool $openingRequest = false): Select|ToggleButtons
    {
        return self::defaultMode($openingRequest)
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($services, $kind) {
                foreach ($get('items') ?? [] as $key => $row) {
                    $mode = $services->get($row['service_id'] ?? null)?->execution_modes;
                    if ($kind === 'request') {
                        if (PlannedMode::resolve($mode, $state, $row['planned_mode'] ?? null) !== 'field') {
                            $set("items.$key.customer_location_id", null);
                        }

                        continue;
                    }
                    if (! $mode || filled($row['mode_override'] ?? null) || PlannedMode::fixed($mode)) {
                        continue;
                    }
                    self::update($get, $set, $state, $kind, "items.$key.");
                }
            });
    }

    public static function fields(Collection $services, string $kind): array
    {
        $fixed = fn (Get $get) => PlannedMode::fixed($services->get($get('service_id'))?->execution_modes);
        $field = Select::make($kind === 'request' ? 'planned_mode' : 'mode_override')
            ->label('Modalidade')->options(PlannedMode::OPTIONS)->live()
            ->disabled(fn (Get $get) => $fixed($get) !== null)
            ->prefixIcon(fn (Get $get, $livewire) => ! empty($livewire->caseItemsOnly) && $fixed($get) ? 'heroicon-m-lock-closed' : null)
            ->helperText(function (Get $get, $livewire, $state) use ($fixed) {
                if (empty($livewire->caseItemsOnly)) {
                    return null;
                }

                return match ($fixed($get)) {
                    'laboratory' => 'Este serviço está cadastrado para execução exclusiva em laboratório.',
                    'field' => 'Este serviço está cadastrado para execução exclusiva em local externo.',
                    default => $state ? 'Definida neste item.' : null,
                };
            })
            ->placeholder(function (Get $get, $livewire) use ($fixed) {
                if ($mode = $fixed($get)) {
                    return PlannedMode::OPTIONS[$mode];
                }
                if (! empty($livewire->caseItemsOnly)) {
                    $default = PlannedMode::OPTIONS[$get('../../default_mode')] ?? null;

                    return $default ? $default.' (padrão)' : 'A definir';
                }

                return 'Usar padrão';
            });
        if ($kind === 'request') {
            return [$field->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($fixed) {
                if (blank($state)) {
                    $set('planned_mode', null);
                }
                if (($fixed($get) ?? $state ?? $get('../../default_mode')) !== 'field') {
                    $set('customer_location_id', null);
                }
            })];
        }

        return [
            Hidden::make('planned_mode'),
            $field->afterStateHydrated(function (Get $get, Set $set, $state) use ($fixed) {
                if (! $fixed($get) && ! $state && ! $get('../../default_mode') && $get('planned_mode')) {
                    $set('mode_override', $get('planned_mode'));
                }
            })->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => self::update($get, $set, $fixed($get) ?? $state ?? $get('../../default_mode'), $kind)),
        ];
    }

    public static function location(RegistrationActions $options, bool $pricing = false, array $existing = []): Select
    {
        return Select::make('customer_location_id')->label('Local solicitado para o serviço')->live()
            ->afterStateUpdated(function (Set $set, $state) {
                if (blank($state)) {
                    $set('customer_location_id', null);
                }
            })
            ->disabled($pricing)->columnSpanFull()
            ->options(fn (Get $get) => $options->locations($get('../../customer_id'), $existing[$get('id')] ?? null))
            ->placeholder(function (Get $get) use ($options) {
                $name = $options->locations($get('../../customer_id'))->get($get('../../customer_location_id'));

                return $name ? $name.' (padrão)' : 'A definir';
            })
            ->hint(fn ($state) => filled($state) ? 'Definido neste item.' : null)
            ->belowContent($options->location('../../customer_id')->hidden($pricing));
    }

    public static function serviceChanged(Get $get, Set $set, $service, string $kind): void
    {
        $set('mode_override', null);
        $mode = $service ? PlannedMode::resolve($service->execution_modes, $get('../../default_mode'), null) : null;
        self::update($get, $set, $mode, $kind);
    }

    private static function update(Get $get, Set $set, ?string $mode, string $kind, string $path = ''): void
    {
        if ($get($path.'planned_mode') === $mode) {
            return;
        }
        $set($path.'planned_mode', $mode);
        if ($kind === 'proposal' && $mode !== 'field') {
            $set($path.'customer_location_id', null);
        }
        if ($kind === 'order') {
            $location = $get($path.'location_kind');
            $prefix = $path === '' ? '../../' : '';
            $defaultLocation = $get($prefix.'default_location_kind') ?: ($get($prefix.'default_location_id') ? 'customer_location' : null);
            if ($mode === 'field' && $location === 'own_laboratory') {
                $set($path.'location_kind', $defaultLocation === 'own_laboratory' ? 'customer_location' : 'inherit');
            } elseif ($mode === 'laboratory' && (in_array($location, ['customer_location', 'asset_unlocated'], true)
                || (in_array($location, [null, 'inherit'], true) && $defaultLocation === 'customer_location'))) {
                $set($path.'location_kind', 'own_laboratory');
                $set($path.'customer_location_id', null);
            }
        }
    }
}
