<?php

namespace App\Filament\Resources\ProposalResource;

use App\Actions\Proposals\MoveProposalAsset;
use App\Actions\Proposals\ProposalRegistration;
use App\Actions\Registrations\CatalogRegistration;
use App\Enums\AssetStatus;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\Proposal;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class EquipmentLocation
{
    private ?Collection $assets = null;

    private ?bool $canMove = null;

    public function __construct(private readonly ?Proposal $proposal, private readonly RegistrationActions $registrations) {}

    public function field(): Placeholder
    {
        return Placeholder::make('equipment_location')->label('Localização permanente do equipamento')
            ->visible(fn (Get $get) => $this->selected($get) !== null)
            ->content(function (Get $get) {
                $asset = $this->selected($get);

                return implode(' · ', array_filter([
                    $asset?->location?->name ?? 'Localização não cadastrada',
                    $asset?->locationSector?->catalog?->name, $asset?->location_detail,
                ], filled(...)));
            })->belowContent($this->drawer());
    }

    private function selected(Get $get): ?Asset
    {
        $customerId = (int) $get('../../customer_id');
        $id = (int) $get('asset_id');
        $service = $this->registrations->services()->get($get('service_id'));
        if (! $id || ! $customerId || ($this->proposal && $this->proposal->customer_id !== $customerId)
            || $get('kind') !== 'asset' || $get('planned_mode') !== 'field'
            || ! $service || $service->execution_modes === ServiceExecutionMode::Laboratory) {
            return null;
        }

        // The repeater shares one eager load per render, including repeated equipment.
        $this->assets ??= Asset::query()->where('customer_id', $customerId)->where('status', AssetStatus::Active)
            ->whereKey(collect($get('../../items'))->pluck('asset_id')->filter()->unique()->all())
            ->with(['location', 'locationSector.catalog'])->get()->keyBy('id');
        $asset = $this->assets->get($id);

        return $asset && $service->acceptsAssetType($asset->asset_type_id) ? $asset : null;
    }

    private function drawer(): Action
    {
        return DrawerDiscard::protect(
            Action::make('moveAsset')->link()->icon('heroicon-m-map-pin')->slideOver()->modalWidth(Width::ExtraLarge)
                ->label(fn (Get $get) => $this->selected($get)?->customer_location_id ? 'Editar localização do equipamento' : 'Cadastrar localização')
                ->authorize(fn (Get $get) => ($asset = $this->selected($get)) && ($this->canMove ??= Gate::allows('update', $asset)))
                ->modalSubmitActionLabel('Salvar localização no equipamento'),
            'Descartar alterações da localização?',
            'Os dados deste painel serão perdidos. A proposta será mantida.',
            'Descartar alterações',
        )
            ->schema(function (Schema $schema, Get $get) {
                $asset = $this->selected($get);

                $registrations = $asset ? new RegistrationActions(new CatalogRegistration(
                    Asset::class, $asset->id, new ProposalRegistration($this->proposal), $asset->customer_id, (int) $get('service_id'),
                )) : null;

                return $schema->model($asset ?? Asset::class)->components([
                    ...AssetResource::locationFields($asset?->customer_id, $registrations),
                    Textarea::make('movement_reason')->label('Motivo (opcional)')->maxLength(10000)->rows(2),
                    Callout::make('Esta alteração será salva no cadastro do equipamento e permanecerá mesmo se você descartar a proposta.')->warning(),
                ]);
            })
            ->fillForm(function (Get $get, $livewire) {
                $asset = $this->selected($get);
                $livewire->openedAssetLocation = $asset->locationFingerprint();

                return $asset->only('customer_location_id', 'location_detail') + ['sector_catalog_id' => $asset->locationSector?->sector_catalog_id];
            })
            ->action(function (Get $get, $livewire, Schema $schema, array $data, MoveProposalAsset $move) {
                try {
                    $move->execute(Filament::auth()->user(), $this->proposal, $livewire->sourceRequestId ?? null,
                        (int) $get('../../customer_id'), $get(''), $livewire->openedAssetLocation, $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $schema);
                }

                $this->assets = null;
                $livewire->openedAssetLocation = '';
                Notification::make()->success()->title('Localização salva no equipamento')->send();
            });
    }
}
