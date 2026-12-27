<?php

namespace App\Filament\Resources\AssetResource;

use App\Filament\Resources\AssetResource;
use App\Filament\Support\RegistrationActions;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

final class RegistrationSpecifications
{
    private array $versions = [];

    public function __construct(private readonly RegistrationActions $catalog, private readonly ?int $serviceId) {}

    public function versionField(): Hidden
    {
        return Hidden::make('asset_type_version_id')
            ->default(fn (Get $get) => $this->currentVersionId($get));
    }

    public function typeChanged(Get $get, Set $set): void
    {
        $set('discard_specifications', false);
        $version = $this->version($get);
        if (! $version) {
            $set('asset_type_version_id', $this->currentVersionId($get));

            return;
        }
        if ($version->asset_type_id === $get->integer('asset_type_id') || AssetResource::hasSpecificationValues($get('specifications') ?? [])) {
            return;
        }

        $this->applyType($get, $set);
    }

    public function confirmation(): Checkbox
    {
        return Checkbox::make('discard_specifications')->columnSpanFull()->live()->dehydrated(false)
            ->visible(fn (Get $get) => filled($get('asset_type_id')) && $this->pendingChange($get))
            ->label('Descartar as especificações preenchidas e usar o novo tipo.')
            ->helperText(fn (Get $get) => 'Para manter os valores, selecione novamente “'.$this->catalog->compatibleTypes($this->serviceId)->get($this->version($get)?->asset_type_id).'”.')
            ->accepted()->validationMessages(['accepted' => 'Confirme a troca ou selecione o tipo anterior.'])
            ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                if ($state && $this->pendingChange($get)) {
                    $this->applyType($get, $set);
                }
            });
    }

    public function section(): Section
    {
        return Section::make('Especificações técnicas')->icon('heroicon-o-adjustments-horizontal')->compact()
            ->columns(2)->columnSpanFull()
            ->visible(fn (Get $get) => filled($this->version($get)?->schema['fields'] ?? []))
            ->disabled(fn (Get $get) => $this->pendingChange($get))
            ->description(fn (Get $get) => $this->pendingChange($get)
                ? 'Os valores do tipo anterior serão mantidos até você confirmar a troca.'
                : 'Preenchimento opcional. Você pode completar estes dados depois no cadastro do equipamento.')
            ->schema(fn (Get $get) => AssetResource::technicalFields($this->version($get)?->schema['fields'] ?? []));
    }

    public static function submission(array $data): array
    {
        // Without technical values a new asset may use the latest version even if the type changed.
        if (! AssetResource::hasSpecificationValues($data['specifications'] ?? [])) {
            unset($data['specifications'], $data['asset_type_version_id']);
        }

        return $data;
    }

    private function pendingChange(Get $get): bool
    {
        $version = $this->version($get);

        return $version && $version->asset_type_id !== $get->integer('asset_type_id');
    }

    private function applyType(Get $get, Set $set): void
    {
        $set('specifications', []);
        $set('asset_type_version_id', $this->currentVersionId($get));
        $set('discard_specifications', false);
    }

    private function currentVersionId(Get $get): ?int
    {
        $id = $get->integer('asset_type_id', isNullable: true);

        return $id && $this->catalog->compatibleTypes($this->serviceId)->has($id)
            ? AssetType::query()->whereKey($id)->value('current_version_id')
            : null;
    }

    private function version(Get $get): ?AssetTypeVersion
    {
        $id = $get->integer('asset_type_version_id', isNullable: true);
        if (! $id) {
            return null;
        }
        if (! array_key_exists($id, $this->versions)) {
            $version = AssetTypeVersion::query()->find($id);
            $this->versions[$id] = $version && $this->catalog->compatibleTypes($this->serviceId)->has($version->asset_type_id) ? $version : null;
        }

        return $this->versions[$id];
    }
}
