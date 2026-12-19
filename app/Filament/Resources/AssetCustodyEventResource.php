<?php

namespace App\Filament\Resources;

use App\Actions\Custody\RecordAssetCustody;
use App\Enums\AssetCustodyEventType;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Models\AssetCustodyEvent;
use App\Models\Customer;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssetCustodyEventResource extends Resource
{
    protected static ?string $model = AssetCustodyEvent::class;

    protected static ?string $slug = 'equipment-receipts';

    protected static ?string $modelLabel = 'recebimento';

    protected static ?string $pluralModelLabel = 'Recebimento de equipamentos';

    protected static ?string $navigationLabel = 'Recebimento de equipamentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(Gate::denies('canViewDrafts', WorkOrder::class),
            fn (Builder $query) => $query->whereHas('workOrder', fn ($order) => $order->whereIn('operational_status', ['open', 'in_progress'])));
    }

    public static function orderOptions(): array
    {
        return WorkOrderResource::getEloquentQuery()->with(['customer', 'number'])->latest('id')->get()
            ->mapWithKeys(fn (WorkOrder $order) => [$order->id => self::orderLabel($order)])->all();
    }

    public static function orderLabel(WorkOrder $order): string
    {
        return ($order->number?->display_number ?? 'Rascunho #'.$order->id).' · '.$order->customer->legal_name;
    }

    public static function eventFields(AssetCustodyEventType $type): array
    {
        return [
            Hidden::make('registration_key')->default(fn () => (string) Str::uuid())->required()->rule('uuid'),
            DateTimePicker::make('occurred_at')->label(fn () => 'Data e hora reais ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')
                ->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s'))->required(),
            TextInput::make('external_person_name')->label($type === AssetCustodyEventType::Returned ? 'Entregue a' : ($type === AssetCustodyEventType::Received ? 'Entregue por' : 'Pessoa de contato'))->maxLength(255),
            Textarea::make('condition_notes')->label('Identificação, condição e observações')->maxLength(10000)->rows(3)->required($type === AssetCustodyEventType::ConditionChecked)->columnSpanFull(),
            FileUpload::make('evidence')->label('Evidência (opcional)')->acceptedFileTypes(['image/png', 'image/jpeg', 'application/pdf'])->maxSize(10240)->storeFiles(false)->columnSpanFull(),
        ];
    }

    public static function saveEvent(Action $action, WorkOrder $order, AssetCustodyEventType $type, array $data): void
    {
        try {
            $events = app(RecordAssetCustody::class)->execute(Filament::auth()->user(), $order, $data['registration_key'], $type, $data, $data['evidence'] ?? null);
        } catch (ValidationException $failure) {
            if (! $action->getRecord()) {
                throw FormErrors::forSchema($failure, $action->getLivewire()->getMountedActionSchema());
            }
            if (isset($failure->errors()['asset_ids'])) {
                Notification::make()->danger()->persistent()->title('Evento indisponível')->body($failure->errors()['asset_ids'][0])->send();
                $action->halt();
            }
            throw FormErrors::forSchema($failure, $action->getLivewire()->getMountedActionSchema());
        }
        Notification::make()->success()->title($type === AssetCustodyEventType::Received ? 'Recebimento registrado' : 'Custódia registrada')
            ->body($events->count().' equipamento(s).')->send();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->latestPerAssetAndOrder()->with(['workOrder.number', 'customer', 'recordedBy.user']))
            ->columns([
                TextColumn::make('equipment')->label('Equipamento')->state(fn (AssetCustodyEvent $event) => implode(' · ', array_filter([$event->asset_snapshot['internal_code'], $event->asset_snapshot['name'] ?? null, $event->asset_snapshot['tag'] ?? null, $event->asset_snapshot['serial_number'] ?? null])))->wrap()->description(fn (AssetCustodyEvent $event) => view('filament.custody.row-description', ['event' => $event]))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('asset_snapshot->internal_code', 'like', '%'.$search.'%')
                        ->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')->orWhere('asset_snapshot->tag', 'like', '%'.$search.'%')->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%'))),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap()->visibleFrom('md'),
                TextColumn::make('order_label')->label('OS')->state(fn (AssetCustodyEvent $event) => $event->workOrder->number?->display_number ?? 'Rascunho #'.$event->work_order_id)
                    ->url(fn (AssetCustodyEvent $event) => WorkOrderResource::getUrl('view', ['record' => $event->work_order_id]))->visibleFrom('md'),
                TextColumn::make('event_type')->label('Custódia')->badge(),
                TextColumn::make('occurred_at')->label('Último evento')->dateTime('d/m/Y H:i')->timezone(fn () => app(TenantContext::class)->tenant()->timezone)->sortable()->visibleFrom('md'),
                TextColumn::make('recordedBy.user.name')->label('Registrado por')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('external_person_name')->label('Pessoa de contato')->toggleable(isToggledHiddenByDefault: true)->wrap(),
            ])->filters([
                SelectFilter::make('event_type')->label('Situação de custódia')->options(AssetCustodyEventType::class),
                SelectFilter::make('work_order_id')->label('Ordem de serviço')->options(fn () => self::orderOptions())->searchable(),
                SelectFilter::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id'))->searchable(),
            ])->recordActions([
                ActionGroup::make([
                    self::transitionAction(AssetCustodyEventType::ConditionChecked, 'Conferir condição', 'heroicon-o-clipboard-document-check'),
                    self::transitionAction(AssetCustodyEventType::Released, 'Liberar para devolução', 'heroicon-o-check-circle'),
                    self::transitionAction(AssetCustodyEventType::Returned, 'Registrar devolução', 'heroicon-o-arrow-uturn-left'),
                    Action::make('history')->label('Histórico')->icon('heroicon-o-clock')->authorize('view')
                        ->modalHeading('Histórico da custódia')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                        ->modalContent(fn (AssetCustodyEvent $record) => view('filament.custody.history', [
                            'events' => $record->workOrder->custodyEvents()->where('asset_id', $record->asset_id)->with(['recordedBy.user', 'evidence'])->latest('id')->get(),
                            'timezone' => app(TenantContext::class)->tenant()->timezone,
                        ])),
                ]),
            ])->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading('Nenhum recebimento encontrado')->emptyStateDescription('Registre a entrada física dos equipamentos quando aplicável.');
    }

    private static function transitionAction(AssetCustodyEventType $type, string $label, string $icon): Action
    {
        return DrawerDiscard::protect(Action::make($type->value)->label($label)->icon($icon)->slideOver()->modalWidth(Width::ExtraLarge)
            ->authorize('record')->visible(fn (AssetCustodyEvent $record) => $record->event_type->permits($type))
            ->modalHeading($label)->modalDescription('Registre o evento físico e a condição do equipamento.')->modalSubmitActionLabel($label),
            'Descartar registro?', 'As informações deste evento ainda não foram salvas.', 'Descartar', 'discardCustodyEvent')
            ->schema(self::eventFields($type))->action(function (Action $action, AssetCustodyEvent $record, array $data) use ($type) {
                self::saveEvent($action, $record->workOrder, $type, ['asset_ids' => [$record->asset_id]] + $data);
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListAssetCustodyEvents::route('/')];
    }
}
