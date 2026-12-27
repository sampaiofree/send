<?php

namespace App\Livewire\ServiceCases;

use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\ServiceCase;
use App\Services\ServiceCases\CaseAccess;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

abstract class CaseTable extends TableWidget
{
    use RendersPermissionSnapshot;

    protected static bool $isLazy = false;

    #[Locked]
    public int $caseId;

    protected function authorizedCase(): ServiceCase
    {
        $case = ServiceCaseResource::getEloquentQuery()->findOrFail($this->caseId);
        Gate::authorize('view', $case);

        return $case;
    }

    protected function records(): array
    {
        return (new CaseAccess(auth()->user()))->records($this->authorizedCase());
    }
}
