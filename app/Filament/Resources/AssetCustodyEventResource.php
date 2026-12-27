<?php

namespace App\Filament\Resources;

use App\Actions\Custody\RecordAssetCustody;
use App\Actions\ServiceCases\AddCaseEquipment;
use App\Enums\AssetCustodyEventType;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Resources\AssetCustodyEventResource\ReceiptServices;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Livewire\ServiceCases\CaseCustody;
use App\Models\AssetCustodyEvent;
use App\Models\CaseEquipment;
use App\Models\CustodyHistory;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\ServiceCase;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AssetCustodyEventResource extends Resource
{
    protected static ?string $model = CustodyHistory::class;

    protected static ?string $slug = 'equipment-receipts';

    protected static ?string $modelLabel = 'recebimento';

    protected static ?string $pluralModelLabel = 'Recebimento de equipamentos';

    protected static ?string $navigationLabel = 'Recebimento de equipamentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    public static function canViewAny(): bool
    {
        return ! ServiceCase::navigation() && parent::canViewAny();
    }

    public static function forSource(CustomerRequest|WorkOrder $source): ?string
    {
        if (ServiceCase::navigation()) {
            return ServiceCaseResource::forSource($source, 'recebimento');
        }

        $key = $source instanceof WorkOrder ? 'work_order_id' : 'customer_request_id';

        return self::getUrl('index', ['filters' => [$key => ['value' => $source->id]]]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where(function (Builder $query) {
            $query->whereIn('related_order_id', WorkOrderResource::getEloquentQuery()->select('id'));
            if (self::canSeeRequests()) {
                $query->orWhereNull('related_order_id');
            }
        });
    }

    public static function canSeeRequests(): bool
    {
        return Gate::allows('create', AssetCustodyEvent::class) && Gate::allows('viewAny', CustomerRequest::class);
    }

    public static function requestOptions(bool $receiving = false): array
    {
        if (! self::canSeeRequests()) {
            return [];
        }

        return CustomerRequest::query()->when($receiving, fn ($query) => $query->awaitingReceipt())
            ->with('customer:id,legal_name')->latest('id')->get(['id', 'customer_id', 'status'])
            ->mapWithKeys(fn ($request) => [$request->id => '#'.$request->id.' · '.$request->customer->legal_name.' · '.$request->status->getLabel()])->all();
    }

    public static function orderOptions(bool $receiving = false): array
    {
        return WorkOrderResource::getEloquentQuery()
            ->when($receiving, fn ($orders) => $orders->whereIn('operational_status', ['awaiting_opening', 'draft', 'open', 'in_progress'])
                ->where(fn ($available) => $available->where('origin', 'proposal')->orWhere('operational_status', '!=', 'draft')))
            ->with(['customer', 'number'])->latest('id')->get()
            ->mapWithKeys(fn (WorkOrder $order) => [$order->id => self::orderLabel($order)])->all();
    }

    public static function orderLabel(WorkOrder $order): string
    {
        return ($order->number?->display_number ?? $order->operational_status->getLabel().' #'.$order->id).' · '.$order->customer->legal_name;
    }

    public static function eventFields(AssetCustodyEventType $type, string $assetField = 'asset_ids', bool $single = false): array
    {
        $selected = Progressive::after($assetField, enabled: $type === AssetCustodyEventType::Received);
        $batch = $type === AssetCustodyEventType::Received && ! $single && $assetField === 'asset_ids';

        return [
            Hidden::make('registration_key')->default(fn () => (string) Str::uuid())->required()->rule('uuid'),
            DateTimePicker::make('occurred_at')->tap($selected)->label(fn () => 'Data e hora da movimentação ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')
                ->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s'))->required(),
            TextInput::make('external_person_name')->tap($selected)->label($type === AssetCustodyEventType::Returned ? 'Entregue a' : ($type === AssetCustodyEventType::Received ? 'Entregue por' : 'Pessoa de contato'))->maxLength(255),
            Textarea::make('condition_notes')->tap($selected)->label('Identificação, condição e observações')
                ->helperText($batch ? 'Se a observação ou o anexo variar entre equipamentos, registre recebimentos separados.' : null)->maxLength(10000)->rows(3)->required($type === AssetCustodyEventType::ConditionChecked)->columnSpanFull(),
            OptionalSection::make('Anexar evidência', 'heroicon-o-paper-clip', ['evidence'])->tap($selected)->schema([
                FileUpload::make('evidence')->label('Evidência (opcional)')->helperText('Foto em JPG ou PNG, ou documento PDF de até 10 MB.')->acceptedFileTypes(['image/png', 'image/jpeg', 'application/pdf'])->maxSize(10240)->storeFiles(false)->columnSpanFull(),
            ]),
        ];
    }

    public static function saveEquipment(Action $action, ServiceCase $case, array $data): void
    {
        try {
            validator($data, [
                'asset_id' => 'required|integer|min:1', 'receive_now' => 'sometimes|boolean',
                'service_lines' => 'nullable|array|list|max:100', 'service_lines.*' => 'required|string|distinct',
            ], [
                'service_lines.*.distinct' => 'Remova o serviço repetido para este equipamento.',
                'service_lines.*' => 'Confira os serviços selecionados.',
            ])->validate();
            $id = (int) $data['asset_id'];
            $lines = $data['service_lines'] ?? [];
            if (empty($data['receive_now'])) {
                app(AddCaseEquipment::class)->identify($case, $id, $lines);
                $action->getLivewire()->dispatch('case-items-saved');
                Notification::make()->success()->title('Equipamento adicionado ao atendimento')->send();

                return;
            }

            $source = AddCaseEquipment::receiptSource($case);
            throw_unless($source, AuthorizationException::class);
            $movement = Arr::only($data, ['registration_key', 'occurred_at', 'external_person_name', 'condition_notes', 'evidence']);
            $movement['asset_ids'] = [$id];
            $movement['services_by_asset'] = [$id => $lines];
        } catch (ValidationException $failure) {
            self::equipmentErrors($action, $failure->errors());
        } catch (AuthorizationException|ModelNotFoundException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Não foi possível adicionar o equipamento')
                ->body('Atualize o atendimento e tente novamente.')->send();
            $action->halt();
        }

        self::saveEvent($action, $source, AssetCustodyEventType::Received, $movement, single: true);
    }

    private static function equipmentErrors(Action $action, array $errors): never
    {
        $fields = [];
        foreach ($errors as $key => $messages) {
            $field = match (Str::before($key, '.')) {
                'asset_ids' => 'asset_id',
                'service_lines', 'services_by_asset', 'links' => 'service_lines',
                default => $key,
            };
            $fields[$field] ??= $messages;
        }
        $livewire = $action->getLivewire();
        $livewire->dispatch('form-validation-error', livewireId: $livewire->getId());
        throw FormErrors::forSchema(ValidationException::withMessages($fields), $livewire->getSchema($livewire->getMountedActionSchemaName()));
    }

    public static function saveEvent(Action $action, WorkOrder|CustomerRequest $source, AssetCustodyEventType $type, array $data, bool $single = false): void
    {
        try {
            if ($type === AssetCustodyEventType::Received) {
                $data['links'] = ReceiptServices::links($source, $data['asset_ids'], $data['services_by_asset'] ?? []);
                unset($data['services_by_asset']);
            }
            $events = app(RecordAssetCustody::class)->execute(Filament::auth()->user(), $source, $data['registration_key'], $type, $data, $data['evidence'] ?? null);
        } catch (ValidationException $failure) {
            $errors = $failure->errors();
            if ($single) {
                self::equipmentErrors($action, $errors);
            }
            foreach ($data['links'] ?? [] as $line => $ids) {
                if (isset($errors["links.$line"])) {
                    foreach ($ids as $id) {
                        $errors["services_by_asset.$id"] = $errors["links.$line"];
                    }
                    unset($errors["links.$line"]);
                }
            }
            if ($type !== AssetCustodyEventType::Received && isset($failure->errors()['asset_ids'])) {
                Notification::make()->danger()->persistent()->title('Evento indisponível')->body($failure->errors()['asset_ids'][0])->send();
                $action->halt();
            }
            $livewire = $action->getLivewire();
            // The action can reject a movement after the schema has already passed validation.
            $livewire->dispatch('form-validation-error', livewireId: $livewire->getId());
            throw FormErrors::forSchema(ValidationException::withMessages($errors), $livewire->getSchema($livewire->getMountedActionSchemaName()));
        } catch (AuthorizationException|ModelNotFoundException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);
            Notification::make()->danger()->persistent()->title('Falha ao registrar movimentação')
                ->body('Confira o histórico e tente novamente.')->send();
            $action->halt();
        }
        if ($action->getLivewire() instanceof CaseCustody) {
            $action->getLivewire()->dispatch('case-custody-saved');
        }
        if ($events->first()?->linkCapacityExceeded) {
            Notification::make()->warning()->persistent()->title('Recebimento registrado')->body('Alguns serviços ficaram sem saldo. Confira os vínculos na ficha.')->send();

            return;
        }
        Notification::make()->success()->title($type === AssetCustodyEventType::Received ? 'Recebimento registrado' : 'Movimentação registrada')
            ->body($events->count() === 1 ? '1 equipamento.' : $events->count().' equipamentos.')->send();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->latestPerAssetAndOrder()->with(['workOrder.number', 'customerRequest:id,tenant_id,customer_id,status', 'customer', 'recordedBy.user']))
            ->columns([
                TextColumn::make('equipment')->label('Equipamento')->weight('semibold')->state(fn (CustodyHistory $event) => implode(' · ', array_filter([$event->asset_snapshot['internal_code'], $event->asset_snapshot['name'] ?? null], fn ($value) => filled($value))))->wrap()->description(fn (CustodyHistory $event) => view('filament.custody.row-description', ['event' => $event]))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($q) => $q->where('asset_snapshot->internal_code', 'like', '%'.$search.'%')
                        ->orWhere('asset_snapshot->name', 'like', '%'.$search.'%')->orWhere('asset_snapshot->tag', 'like', '%'.$search.'%')->orWhere('asset_snapshot->serial_number', 'like', '%'.$search.'%'))),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap()->visibleFrom('md'),
                TextColumn::make('related_request_id')->label('Solicitação')->formatStateUsing(fn ($state) => '#'.$state)
                    ->url(fn (CustodyHistory $event) => $event->related_request_id ? CustomerRequestResource::getUrl('view', ['record' => $event->related_request_id]) : null)
                    ->visible(fn () => self::canSeeRequests())->visibleFrom('md')->searchable(),
                TextColumn::make('order_label')->label('OS')->state(fn (CustodyHistory $event) => $event->related_order_id ? ($event->workOrder->number?->display_number ?? $event->workOrder->operational_status->getLabel().' #'.$event->related_order_id) : null)
                    ->url(fn (CustodyHistory $event) => $event->related_order_id ? WorkOrderResource::getUrl('view', ['record' => $event->related_order_id]) : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('workOrder.number', fn ($number) => $number->where('display_number', 'like', '%'.$search.'%')))
                    ->visibleFrom('md'),
                TextColumn::make('event_type')->label('Situação')->badge(),
                TextColumn::make('occurred_at')->label('Data da última movimentação')->dateTime('d/m/Y H:i')->timezone(fn () => app(TenantContext::class)->tenant()->timezone)->sortable()->visibleFrom('md'),
                TextColumn::make('recordedBy.user.name')->label('Registrado por')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('external_person_name')->label('Pessoa de contato')->toggleable(isToggledHiddenByDefault: true)->wrap(),
            ])->filters([
                SelectFilter::make('event_type')->label('Situação do recebimento e da devolução')->options(AssetCustodyEventType::class),
                SelectFilter::make('work_order_id')->label('Ordem de serviço')->attribute('related_order_id')->options(fn () => self::orderOptions())->searchable(),
                SelectFilter::make('customer_request_id')->label('Solicitação')->attribute('related_request_id')->options(fn () => self::requestOptions())->searchable()->visible(fn () => self::canSeeRequests()),
                SelectFilter::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id'))->searchable(),
            ])->recordActions([self::movementActions()])->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading('Nenhum recebimento encontrado')->emptyStateDescription('Registre a entrada física dos equipamentos quando aplicável.');
    }

    private static function movement(CustodyHistory|CaseEquipment $record): ?CustodyHistory
    {
        return $record instanceof CaseEquipment ? $record->movement : $record;
    }

    public static function movementActions(array $additional = [], array $after = []): ActionGroup
    {
        return ActionGroup::make([
            ...$additional,
            self::transitionAction(AssetCustodyEventType::ConditionChecked, 'Conferir condição', 'heroicon-o-clipboard-document-check'),
            self::transitionAction(AssetCustodyEventType::Released, 'Liberar para devolução', 'heroicon-o-check-circle'),
            self::transitionAction(AssetCustodyEventType::Returned, 'Registrar devolução', 'heroicon-o-arrow-uturn-left'),
            Action::make('history')->label('Histórico')->icon('heroicon-o-clock')->authorize(fn ($record) => ($event = self::movement($record)) && Gate::allows('view', $event))
                ->modalHeading('Histórico de movimentações')->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
                ->modalContent(function ($record) {
                    $event = self::movement($record);

                    return view('filament.custody.history', [
                        'events' => $event->context()->custodyEvents()->where('asset_id', $event->asset_id)->with(['recordedBy.user', 'evidence'])->latest('id')->get(),
                        'timezone' => app(TenantContext::class)->tenant()->timezone,
                    ]);
                }),
            ...$after,
        ]);
    }

    private static function transitionAction(AssetCustodyEventType $type, string $label, string $icon): Action
    {
        return DrawerDiscard::protect(Action::make($type->value)->label($label)->icon($icon)->slideOver()->modalWidth(Width::ExtraLarge)
            ->authorize(fn ($record) => ($event = self::movement($record)) && Gate::allows('record', $event))
            ->visible(fn ($record) => self::movement($record)?->event_type->permits($type) ?? false)
            ->modalHeading($label)->modalDescription('Registre o evento físico e a condição do equipamento.')->modalSubmitActionLabel($label),
            'Descartar registro?', 'As informações deste evento ainda não foram salvas.', 'Descartar', 'discardCustodyEvent')
            ->schema(self::eventFields($type))->action(function (Action $action, $record, array $data) use ($type) {
                $event = self::movement($record);
                self::saveEvent($action, $event->context(), $type, ['asset_ids' => [$event->asset_id]] + $data);
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListAssetCustodyEvents::route('/')];
    }
}
