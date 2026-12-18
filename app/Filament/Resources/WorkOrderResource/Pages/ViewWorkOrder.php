<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ViewWorkOrder extends ViewRecord
{
    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.view';

    #[Locked]
    public string $fingerprint = '';

    protected function fillForm(): void
    {
        if ($this->record->operational_status === WorkOrderStatus::Draft) {
            $this->fingerprint = $this->record->fingerprint();
        }
    }

    public function getTitle(): string
    {
        return $this->record->initialRevision->snapshot['number'] ?? 'Conferir rascunho';
    }

    protected function getViewData(): array
    {
        $order = $this->record;
        $revision = $order->initialRevision;
        if ($revision->snapshot) {
            return ['plan' => $revision->snapshot, 'draft' => false];
        }
        $plan = $order->planningData();
        $items = collect($plan['items']);
        $services = Service::query()->whereKey($items->pluck('service_id')->all())->get()->keyBy('id');
        $types = AssetType::query()->whereKey($items->pluck('asset_type_id')->filter()->all())->get()->keyBy('id');
        $assets = Asset::query()->where('customer_id', $order->customer_id)->whereKey($items->pluck('asset_id')->filter()->all())->get()->keyBy('id');
        $locations = CustomerLocation::query()->where('customer_id', $order->customer_id)->get()->keyBy('id');
        foreach ($plan['items'] as &$line) {
            $line['service'] = $services->get($line['service_id']);
            $line['asset'] = $assets->get($line['asset_id']);
            $line['type'] = $types->get($line['asset_type_id']);
            $line['location'] = $locations->get($line['customer_location_id'] ?? $revision->default_location_id);
        }

        return ['draft' => true, 'plan' => $plan + [
            'customer' => $order->customer, 'contact' => CustomerContact::query()->where('customer_id', $order->customer_id)->find($revision->customer_contact_id),
            'location' => $revision->location, 'coordinator' => $order->coordinator?->user->name,
        ]];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Editar rascunho')->color('gray'),
            Action::make('release')->label('Liberar OS')->icon('heroicon-m-check-circle')
                ->visible(fn () => $this->record->operational_status === WorkOrderStatus::Draft)
                ->authorize('release')->requiresConfirmation()->modalHeading('Liberar a revisão 00?')
                ->modalDescription('Confirme a autorização fictícia para todo o escopo conferido. A OS receberá o número definitivo e esta revisão ficará bloqueada para edição.')
                ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
                ->schema([
                    TextInput::make('authorized_by_name')->label('Quem autorizou')->maxLength(255)->required(),
                    Select::make('method')->label('Meio da autorização')->options(ReleaseWorkOrder::METHODS)->required(),
                    DateTimePicker::make('occurred_at')->label(fn () => 'Data e hora da autorização ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                    TextInput::make('reference')->label('Referência da autorização')->placeholder('Ex. PED-DEMO-01')->maxLength(255)->required(),
                ])->action(function (Action $action, array $data) {
                    try {
                        $opened = app(ReleaseWorkOrder::class)->execute(Filament::auth()->user(), $this->record, $this->fingerprint, $data);
                    } catch (ValidationException $failure) {
                        if (Arr::only($failure->errors(), ['authorized_by_name', 'occurred_at', 'method', 'reference'])) {
                            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                        }
                        Notification::make()->danger()->persistent()->title('Não foi possível liberar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('OS liberada')->body($opened->number->display_number.' · Revisão 00')->send();
                    $this->redirect(WorkOrderResource::getUrl('view', ['record' => $opened]));
                }),
        ];
    }
}
