<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\FormErrors;
use App\Models\AssetTypeVersion;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

abstract class EditAssetRecord extends EditRecord
{
    protected static string $resource = AssetResource::class;

    #[Locked]
    public ?int $caseId = null;

    #[Locked]
    public ?int $expectedVersionId = null;

    public function mount(int|string $record): void
    {
        if (request()->has('atendimento')) {
            $id = filter_var(request()->query('atendimento'), FILTER_VALIDATE_INT);
            abort_unless($id > 0, 404);
            $this->caseId = $id;
        }
        parent::mount($record);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        $this->context();
    }

    /** Rebuild the return route from authorized records on every request. */
    private function context(): array
    {
        return once(function () {
            if ($this->caseId === null) {
                return $this->returnContext();
            }

            $case = (new CaseAccess(auth()->user()))->equipmentCase($this->caseId, $this->getRecord());

            return [$case, 'recebimento', ServiceCaseResource::itemsUrl($case, 'recebimento')];
        });
    }

    protected function returnContext(): array
    {
        return [null, null, AssetResource::getUrl('view', ['record' => $this->getRecord()])];
    }

    protected function getLayoutData(): array
    {
        [$case, $area] = $this->context();
        if ($case) {
            $tabs = CaseNavigation::areas(...(new CaseAccess(auth()->user()))->records($case));
            CaseNavigation::register($case, $tabs, $area);
        }

        return parent::getLayoutData();
    }

    public function getBreadcrumbs(): array
    {
        [$case, $area, $url] = $this->context();
        if (! $case) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('view', ['record' => $case]) => 'Atendimento #'.$case->display_number,
            $url => match ($area) {
                'execucao' => 'Execução do serviço',
                'recebimento' => 'Equipamentos',
                default => 'Certificado ou laudo',
            },
            $this->getBreadcrumb(),
        ];
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')->label('Cancelar')->color('gray')->url($this->getRedirectUrl());
    }

    public function getSubheading(): string
    {
        $name = $this->record->name;

        return $this->record->internal_code.(filled($name) ? ' · '.$name : '').' · As alterações atualizam o cadastro permanente do equipamento.';
    }

    // Keep the original fields available when another editor changes the type.
    protected function originalVersion(): AssetTypeVersion
    {
        return once(fn () => AssetTypeVersion::query()->findOrFail($this->expectedVersionId));
    }

    protected function specificationSection(): Section
    {
        return Section::make('Especificações técnicas')->icon('heroicon-o-adjustments-horizontal')->compact()
            ->description(fn () => 'Versão '.$this->originalVersion()->version_no.' · Preenchimento opcional. Os registros históricos são preservados.')
            ->schema(fn () => AssetResource::technicalFields($this->originalVersion()->schema['fields']) ?: [
                Text::make('Nenhum campo técnico configurado nesta versão.'),
            ])->columns(2)->columnSpanFull();
    }

    protected function validationFailure(ValidationException $failure): ValidationException
    {
        if (isset($failure->errors()['specifications'])) {
            Notification::make()->danger()->persistent()->title('Não foi possível salvar as alterações')
                ->body($failure->errors()['specifications'][0])->send();
        }

        $this->dispatch('form-validation-error', livewireId: $this->getId());

        return FormErrors::forSchema($failure, $this->form);
    }

    protected function getRedirectUrl(): string
    {
        return $this->context()[2];
    }
}
