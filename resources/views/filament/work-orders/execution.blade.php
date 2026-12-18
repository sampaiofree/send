<x-filament-panels::page>
    @if ($execution)
        @can('record', $execution)
            <x-filament::button tag="a" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'attendance' => $execution->id])">Registrar execução</x-filament::button>
        @endcan
        <x-filament::section>
            <x-slot name="heading">Atendimento · Revisão {{ str_pad((string) $execution->revision->revision_no, 2, '0', STR_PAD_LEFT) }}</x-slot>
            <x-slot name="afterHeader"><x-filament::badge :color="$execution->status->getColor()">{{ $execution->status->getLabel() }}</x-filament::badge></x-slot>
            <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    'Modalidade' => $execution->mode->getLabel(),
                    'Local efetivo' => $execution->location_snapshot['name'],
                    'Técnico responsável' => $execution->responsible->user->name,
                    'Início real' => $execution->started_at?->setTimezone($timezone)->format('d/m/Y H:i'),
                    'Término real' => $execution->ended_at?->setTimezone($timezone)->format('d/m/Y H:i'),
                    'Registrado em' => $execution->created_at?->setTimezone($timezone)->format('d/m/Y H:i'),
                    'Registrado por' => $execution->registeredBy->user->name,
                    'Observações' => $execution->notes,
                ] as $label => $value)
                    <div class="min-w-0"><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-1 font-medium whitespace-pre-line wrap-anywhere">{{ $value ?: '—' }}</dd></div>
                @endforeach
            </dl>
            <div class="mt-4 text-sm text-gray-500">O atendimento agrupa os serviços executados. A autorização do serviço e a aprovação técnica seguem seus próprios procedimentos.</div>
        </x-filament::section>
        <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'executions'])">Voltar à OS</x-filament::button>
    @else
        <form novalidate wire:submit="save" class="space-y-6">
            <p class="text-sm text-gray-500">Revisão de referência {{ str_pad((string) $this->record->releasedRevision->revision_no, 2, '0', STR_PAD_LEFT) }} · Registre o atendimento real.</p>
            {{ $this->form }}
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button type="submit" wire:target="save">Salvar atendimento</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'executions'])">Cancelar</x-filament::button>
            </div>
        </form>
    @endif
</x-filament-panels::page>
