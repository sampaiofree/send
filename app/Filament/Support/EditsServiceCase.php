<?php

namespace App\Filament\Support;

use App\Filament\Resources\ServiceCaseResource;
use App\Models\ServiceCase;
use App\Services\ServiceCases\CaseAccess;
use App\Services\ServiceCases\CaseFlow;
use Filament\Actions\Action;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

/** Keep the existing editor and its single unsaved-changes guard inside the case navigation. */
trait EditsServiceCase
{
    use SavesCaseItems;

    #[Locked]
    public string $caseTab = 'atendimento';

    public function mountEditsServiceCase(): void
    {
        if ($this->caseItemsOnly) {
            $this->caseTab = 'itens';
            $this->authorizeCaseItems();
            $this->itemBaseline = $this->data;

            return;
        }

        if (! empty($this->orderCaseId)) {
            $this->caseTab = 'os';

            return;
        }

        if (! empty($this->proposalCaseId)) {
            $this->caseTab = 'proposta';

            return;
        }

        $tab = request()->query('aba');
        if ($tab === 'itens' && ($url = $this->caseItemsUrl())) {
            $this->redirect($url);
        }
        if (in_array($tab, ['itens', 'proposta', 'os'], true)) {
            $this->caseTab = $tab;
        }
    }

    public function caseItemsUrl(): ?string
    {
        return ($case = $this->editingCase()) ? ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'itens']) : null;
    }

    public function getView(): string
    {
        return $this->caseItemsOnly ? 'filament.service-cases.items-editor' : parent::getView();
    }

    protected function editingCase(): ?ServiceCase
    {
        return once(fn () => ServiceCaseResource::sourceQuery($this->getRecord())?->first());
    }

    public function getHeading(): string|Htmlable|null
    {
        if ($this->caseItemsOnly || ! empty($this->proposalCaseId) || ! ($case = $this->editingCase())) {
            return parent::getHeading();
        }

        $step = app(CaseFlow::class)->build($case, $this->caseAreas($case), currentOnly: true)['current'];

        return view('filament.service-cases.heading', [
            'title' => $this->getTitle(),
            'label' => $step['title'],
            'color' => match ($step['tone']) {
                'done' => 'success',
                'warning', 'danger' => $step['tone'],
                default => 'info',
            },
        ]);
    }

    private function caseAreas(ServiceCase $case): array
    {
        return once(fn () => CaseNavigation::areas(...(new CaseAccess(auth()->user()))->records($case)));
    }

    public function getBreadcrumbs(): array
    {
        if (! $case = $this->editingCase()) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos',
            ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $this->caseTab]) => '#'.$case->display_number,
            'Editar',
        ];
    }

    protected function getLayoutData(): array
    {
        if (! $this->caseItemsOnly && empty($this->proposalCaseId) && empty($this->orderCaseId) && ($case = $this->editingCase())) {
            $areas = $this->caseAreas($case);
            CaseNavigation::register($case, $areas, isset($areas[$this->caseTab]) ? $this->caseTab : 'atendimento');
        }

        return parent::getLayoutData();
    }

    protected function getCancelFormAction(): Action
    {
        if (! $case = $this->editingCase()) {
            return parent::getCancelFormAction();
        }

        return Action::make('cancel')->label('Cancelar')->color('gray')
            ->url(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $this->caseTab]));
    }
}
