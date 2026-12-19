<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Services\Interventions\CurrentDueDateQuery;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;

class ViewAsset extends ViewRecord
{
    protected static string $resource = AssetResource::class;

    public function getTitle(): string
    {
        return filled($this->record->name) ? $this->record->name : $this->record->internal_code;
    }

    public function interventionHistoryAction(): Action
    {
        return Action::make('interventionHistory')
            ->authorize(fn () => Gate::allows('view', $this->getRecord()))
            ->slideOver()->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Histórico de intervenções')
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(function (array $arguments) {
                $serviceId = filter_var($arguments['service_id'] ?? null, FILTER_VALIDATE_INT);
                abort_unless($serviceId > 0, 404);
                $intervention = app(CurrentDueDateQuery::class)->forAsset(Filament::auth()->user(), $this->getRecord())
                    ->firstWhere('service_id', $serviceId);
                abort_if($intervention === null, 404);

                return view('filament.assets.intervention-history', ['intervention' => $intervention]);
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar equipamento'),
            ActionGroup::make(AssetResource::statusActions())->label('Mais ações')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
