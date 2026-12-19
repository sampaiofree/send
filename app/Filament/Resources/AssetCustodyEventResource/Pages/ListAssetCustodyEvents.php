<?php

namespace App\Filament\Resources\AssetCustodyEventResource\Pages;

use App\Actions\Custody\CustodyRegistration;
use App\Enums\AssetCustodyEventType;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\AuthorizedListRecords;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ListAssetCustodyEvents extends AuthorizedListRecords
{
    protected static string $resource = AssetCustodyEventResource::class;

    protected static ?string $title = 'Recebimento de equipamentos';

    protected function getHeaderActions(): array
    {
        return [
            DrawerDiscard::protect(Action::make('receive')->label('Registrar recebimento')->icon('heroicon-m-plus')
                ->authorize(fn () => Gate::allows('create', AssetCustodyEvent::class))->slideOver()->modalWidth(Width::ThreeExtraLarge)
                ->modalHeading('Registrar recebimento')->modalDescription('Registre a entrada física dos equipamentos na OS selecionada.')->modalSubmitActionLabel('Registrar recebimento'),
                'Descartar recebimento?', 'Os dados do recebimento ainda não salvo serão perdidos.', 'Descartar', 'discardReceipt')

                ->fillForm(function () {
                    $order = WorkOrderResource::getEloquentQuery()->find($this->tableFilters['work_order_id']['value'] ?? null);

                    return [
                        'registration_key' => (string) Str::uuid(),
                        'occurred_at' => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s'),
                        'work_order_id' => $order?->id, 'customer_id' => $order?->customer_id,
                    ];
                })->schema([
                    Select::make('work_order_id')->label('Ordem de serviço')->options(fn () => AssetCustodyEventResource::orderOptions())->searchable()->required()->rule('integer')->live()
                        ->afterStateUpdated(function (Set $set, $state) {
                            $order = WorkOrderResource::getEloquentQuery()->find($state);
                            $set('customer_id', $order?->customer_id);
                            $set('asset_ids', []);
                        }),
                    Hidden::make('customer_id')->dehydrated(false),
                    Select::make('asset_ids')->label('Equipamentos recebidos')->multiple()->searchable()->required()->disabled(fn (Get $get) => ! $get('work_order_id'))
                        ->options(function (Get $get) {
                            $order = WorkOrderResource::getEloquentQuery()->find($get('work_order_id'));

                            return $order ? Asset::query()->where('customer_id', $order->customer_id)->orderBy('internal_code')->get()->mapWithKeys(fn (Asset $asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number')))]) : [];
                        })
                        ->belowContent(fn (Get $get) => (new RegistrationActions(new CustodyRegistration((int) $get('work_order_id'))))->asset()),
                    ...AssetCustodyEventResource::eventFields(AssetCustodyEventType::Received),
                ])->action(function (Action $action, array $data) {
                    $order = WorkOrderResource::getEloquentQuery()->findOrFail($data['work_order_id']);
                    AssetCustodyEventResource::saveEvent($action, $order, AssetCustodyEventType::Received, $data);
                }),
            Action::make('newOrder')->label('Nova OS')->color('gray')->visible(fn () => Gate::allows('create', WorkOrder::class))
                ->url(fn () => WorkOrderResource::getUrl('create')),
        ];
    }
}
