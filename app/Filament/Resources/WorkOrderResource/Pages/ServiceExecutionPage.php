<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Executions\RecordServiceExecution;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionStatus;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Models\CustomerLocation;
use App\Models\ServiceExecution;
use App\Models\TenantMembership;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ServiceExecutionPage extends Page
{
    use HasUnsavedDataChangesAlert;
    use InteractsWithRecord;

    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.execution';

    #[Locked]
    public ?int $visitId = null;

    #[Locked]
    public string $registrationKey = '';

    public ?array $data = [];

    public function mount(int|string $record, ?int $visit = null): void
    {
        $this->record = $this->resolveRecord($record);
        $this->visitId = $visit;
        $this->authorizeVisit();
        if ($visit === null) {
            $this->registrationKey = (string) Str::uuid();
            $revision = $this->record->releasedRevision;
            $modes = collect($revision->snapshot['items'])->pluck('planned_mode')->unique();
            $mode = $modes->count() === 1 ? $modes->first() : null;
            $this->form->fill([
                'mode' => $mode,
                'responsible_membership_id' => app(TenantContext::class)->membership()->id,
                'customer_location_id' => $mode === 'field' && CustomerLocation::query()->where('active', true)->where('customer_id', $this->record->customer_id)->whereKey($revision->default_location_id)->exists() ? $revision->default_location_id : null,
            ]);
        }
        $this->rememberData();
    }

    public function hydrate(): void
    {
        $this->authorizeVisit();
    }

    private function authorizeVisit(): void
    {
        Gate::authorize('view', $this->record);
        if ($this->visitId === null) {
            Gate::authorize('recordExecution', $this->record);
        } else {
            Gate::authorize('view', $this->visit());
        }
    }

    private function visit(): ?ServiceExecution
    {
        return $this->visitId === null ? null : $this->record->executions()->with(['responsible.user', 'registeredBy.user', 'revision'])->findOrFail($this->visitId);
    }

    public function getTitle(): string
    {
        return $this->visitId === null ? 'Registrar atendimento' : 'Detalhes do atendimento';
    }

    public function getSubheading(): string
    {
        return 'OS '.$this->record->number->display_number.' · '.$this->record->releasedRevision->snapshot['customer']['legal_name'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Atendimento')->columns(2)->schema([
                Select::make('mode')->label('Modalidade')->options(['field' => 'Campo', 'laboratory' => 'Laboratório'])->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('customer_location_id', null)),
                Select::make('responsible_membership_id')->label('Técnico responsável')->required()->searchable()
                    ->options(fn () => TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())
                        ->where('status', 'active')->whereNull('disabled_at')->whereHas('user', fn ($q) => $q->whereNull('disabled_at'))
                        ->when(Gate::denies(PermissionKey::WorkOrdersAssign->value), fn ($q) => $q->whereKey(app(TenantContext::class)->membership()->id))
                        ->with('user')->get()->mapWithKeys(fn ($m) => [$m->id => $m->user->name])->all()),
                Select::make('customer_location_id')->label('Instalação do cliente')->searchable()->live()->visible(fn (Get $get) => $get('mode') === 'field')
                    ->options(fn () => CustomerLocation::query()->where('customer_id', $this->record->customer_id)->where('active', true)->orderBy('name')->pluck('name', 'id')),
                TextInput::make('location_name')->label('Local efetivo')->maxLength(255)
                    ->visible(fn (Get $get) => $get('mode') === 'laboratory' || ($get('mode') === 'field' && ! $get('customer_location_id')))
                    ->required(fn (Get $get) => $get('mode') === 'field' && ! $get('customer_location_id'))
                    ->placeholder(fn (Get $get) => $get('mode') === 'laboratory' ? app(TenantContext::class)->tenant()->getFilamentName() : 'Descreva o local do atendimento'),
            ]),
            Section::make('Datas reais')->description('Informe os horários já ocorridos. Deixe em branco para registrar um atendimento aberto.')->columns(2)->schema([
                $this->dateField('started_at', 'Início real'),
                $this->dateField('ended_at', 'Término real'),
                Textarea::make('notes')->label('Observações')->maxLength(10000)->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    private function dateField(string $field, string $label): DateTimePicker
    {
        return DateTimePicker::make($field)->label($label.' ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s');
    }

    public function save(): void
    {
        abort_unless($this->visitId === null, 403);
        $this->authorizeVisit();
        try {
            $execution = app(RecordServiceExecution::class)->create(Filament::auth()->user(), $this->record, $this->registrationKey, $this->form->getState());
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
        $this->rememberData();
        Notification::make()->success()->title('Atendimento registrado')->send();
        $this->redirect(WorkOrderResource::getUrl('execution', ['record' => $this->record, 'visit' => $execution->id]));
    }

    protected function getViewData(): array
    {
        return ['execution' => $this->visit(), 'timezone' => app(TenantContext::class)->tenant()->timezone];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->transitionAction(ServiceExecutionStatus::InProgress, 'Iniciar atendimento', 'started_at', 'Início real', ServiceExecutionStatus::Open),
            $this->transitionAction(ServiceExecutionStatus::Completed, 'Concluir atendimento', 'ended_at', 'Término real', ServiceExecutionStatus::InProgress),
        ];
    }

    private function transitionAction(ServiceExecutionStatus $target, string $label, string $field, string $dateLabel, ServiceExecutionStatus $from): Action
    {
        return Action::make($target->value)->label($label)->visible(function () use ($from) {
            $visit = $this->visit();

            return $visit && $visit->status === $from && Gate::allows('record', $visit);
        })->requiresConfirmation()->modalHeading($label)->modalDescription($target === ServiceExecutionStatus::Completed
            ? 'Registre o término real do atendimento. A OS continuará em execução.' : 'Registre o horário em que o atendimento começou.')
            ->schema([$this->dateField($field, $dateLabel)->required()])
            ->action(function (array $data) use ($target, $field) {
                abort_unless($this->visitId !== null, 403);
                try {
                    app(RecordServiceExecution::class)->transition(Filament::auth()->user(), $this->visit(), $target, $data[$field]);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Atendimento atualizado')->send();
            });
    }
}
