<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Actions\Assets\SaveAsset;
use App\Filament\Resources\AssetResource;
use App\Filament\Support\FormErrors;
use App\Models\AssetTypeVersion;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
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
                ->description(fn () => 'Versão '.$version()?->version_no.' · Preencha os dados disponíveis.')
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
        return AssetResource::getUrl('view', ['record' => $this->record]);
    }
}
