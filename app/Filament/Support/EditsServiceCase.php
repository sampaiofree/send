<?php

namespace App\Filament\Support;

use App\Filament\Resources\ServiceCaseResource;
use App\Models\ServiceCase;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;

/** Keep the existing editor and its single unsaved-changes guard inside the case navigation. */
trait EditsServiceCase
{
    protected function editingCase(): ?ServiceCase
    {
        return once(fn () => ServiceCaseResource::sourceQuery($this->getRecord())?->first());
    }

    public function getBreadcrumbs(): array
    {
        if (! $case = $this->editingCase()) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos',
            ServiceCaseResource::getUrl('view', ['record' => $case]) => '#'.$case->display_number,
            'Editar',
        ];
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        if (! $case = $this->editingCase()) {
            return parent::content($schema);
        }
        [$request, $proposal, $order] = (new CaseAccess(auth()->user()))->records($case);

        return $schema->components([
            View::make('filament.service-cases.tabs')->viewData([
                'case' => $case, 'active' => 'atendimento',
                'tabs' => CaseAccess::tabs($request, $order, false),
            ]),
            $this->getFormContentComponent(),
        ]);
    }

    protected function getCancelFormAction(): Action
    {
        if (! $case = $this->editingCase()) {
            return parent::getCancelFormAction();
        }

        return Action::make('cancel')->label('Cancelar')->color('gray')
            ->url(ServiceCaseResource::getUrl('view', ['record' => $case]));
    }
}
