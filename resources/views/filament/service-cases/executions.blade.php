@php
    use App\Filament\Support\ExecutionBoard;

    $board = ExecutionBoard::table($case, $order, $this->executionFilter, $this->executionSearch, $this->executionPage, 10, $this->executionResponsible);
    $page = $board['page'];
    $filters = [
        'all' => 'Todos',
        'pending' => 'A iniciar',
        'in_progress' => 'Em execução',
        'performed' => 'Executados',
        'queue' => 'Aguardando responsável',
        'correction' => 'Correção solicitada',
        'interrupted' => 'Interrompidos',
        'not_performed' => 'Não realizados',
        'cancelled' => 'Cancelados',
        'mine' => 'Minhas execuções',
    ];
@endphp

<div id="execution-board" class="space-y-4 text-sm">
    @unless($canStart)
        <p>Consulta do histórico · {{ $order->operational_status->getLabel() }}. Não é possível iniciar serviços nesta OS com o acesso atual.</p>
    @endunless
    <div role="group" aria-label="Filtrar serviços" class="flex flex-wrap gap-2">
        @foreach($filters as $key => $label)
            @if($board['counts'][$key] || in_array($key, ['all', 'pending', $this->executionFilter], true))
                <x-filament::button size="sm" :color="$this->executionFilter === $key ? 'primary' : 'gray'"
                    data-execution-filter="{{ $key }}" wire:click="$set('executionFilter', '{{ $key }}')"
                    aria-pressed="{{ $this->executionFilter === $key ? 'true' : 'false' }}">
                    {{ $label }} ({{ $board['counts'][$key] }})
                </x-filament::button>
            @endif
        @endforeach
    </div>
    <div class="execution-toolbar">
        <x-filament::input.wrapper icon="heroicon-o-magnifying-glass">
            <x-filament::input data-execution-search type="search" wire:model.live.debounce.350ms="executionSearch"
                aria-label="Buscar serviço, equipamento ou responsável" placeholder="Serviço, equipamento ou responsável" />
        </x-filament::input.wrapper>
        <x-filament::input.wrapper>
            <x-filament::input.select data-execution-responsible wire:model.live="executionResponsible" aria-label="Filtrar por responsável">
                <option value="">Todos os responsáveis</option>
                <option value="0">Sem responsável</option>
                @foreach($board['responsibles'] as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>
    <div wire:loading.delay role="status">Atualizando serviços…</div>
    @if($board['rows']->isNotEmpty())
        <table class="execution-table" aria-label="Serviços da OS">
            <thead>
                <tr>
                    <th scope="col">Serviço</th>
                    <th scope="col">Equipamento</th>
                    <th scope="col">Status</th>
                    <th scope="col">Responsável</th>
                    <th scope="col">Ação</th>
                </tr>
            </thead>
            <tbody>
                @foreach($board['rows'] as $row)
                    @php
                        $line = $row['line'];
                        $item = $row['item'];
                        $key = 'execution-'.$row['key'];
                        $details = array_filter([
                            $item?->repeated_from_item_id ? 'Repetição' : null,
                            ! $line ? ($item->planned_item_id ? 'Revisão anterior' : 'Serviço adicional') : null,
                            $quantity($row['quantity']) !== '1' ? 'Quantidade '.$quantity($row['quantity']) : null,
                            $board['multipleLocations'] ? $row['location'] : null,
                        ]);
                        $status = $row['status'];
                        $badge = match ($status) {
                            'queue', 'correction' => 'warning',
                            default => $item?->status->getColor() ?? 'gray',
                        };
                    @endphp
                    <tr class="execution-row" wire:key="{{ $key }}" data-execution-status="{{ $status }}">
                        <th scope="row" id="{{ $key }}-service">
                            {{ $row['service'] }}
                            @if($details)
                                <span class="mt-0.5 block text-xs font-normal text-gray-600 dark:text-gray-400">{{ implode(' · ', $details) }}</span>
                            @endif
                        </th>
                        <td class="execution-equipment" id="{{ $key }}-equipment">
                            @if($canStart && ! $item && $row['requiresAsset'] && ! $row['asset'])
                                <x-filament::link tag="button" data-link-equipment aria-describedby="{{ $key }}-service"
                                    wire:click="mountAction('linkExecutionAsset', {line: {{ $line->id }}})">Vincular equipamento</x-filament::link>
                            @else
                                {{ $row['equipment'] }}
                            @endif
                        </td>
                        <td class="execution-status">
                            <x-filament::badge :color="$badge" class="fi-wrapped max-w-full">
                                {{ in_array($status, ['pending', 'queue', 'correction'], true) ? $filters[$status] : $item->status->getLabel() }}
                            </x-filament::badge>
                        </td>
                        <td class="execution-responsible">
                            @if($row['responsible'])
                                <span class="execution-mobile-label" aria-hidden="true">Responsável · </span>{{ $row['responsible'] }}
                            @else
                                <span class="execution-no-owner">Sem responsável</span><span aria-hidden="true">—</span>
                            @endif
                        </td>
                        <td class="execution-actions">
                            @if($item)
                                @include('filament.service-cases.execution-link')
                                @if($canStart && $row['canCorrect'])
                                    <x-filament::link tag="button" aria-describedby="{{ $key }}-service {{ $key }}-equipment"
                                        wire:click="mountAction('startService', {line: {{ $line->id }}, correction: {{ $item->id }}, quantity: '{{ $row['quantity'] }}'})">Iniciar correção</x-filament::link>
                                @endif
                            @elseif($canStart)
                                <x-filament::link tag="button" data-start-service data-linked="{{ $row['asset'] ? 'yes' : ($row['requiresAsset'] ? 'no' : 'na') }}"
                                    aria-describedby="{{ $key }}-service {{ $key }}-equipment"
                                    wire:click="mountAction('startService', {line: {{ $line->id }}, asset: {{ $row['asset'] ?? 'null' }}, quantity: '{{ $row['quantity'] }}'})">Iniciar serviço</x-filament::link>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p role="status" class="py-4 text-center text-gray-600 dark:text-gray-400">
            {{ $this->executionSearch !== '' || $this->executionFilter !== 'all' || $this->executionResponsible !== ''
                ? 'Nenhum serviço encontrado. Ajuste a busca ou os filtros.'
                : 'Nenhum serviço disponível nesta OS.' }}
        </p>
    @endif
    @if($board['pages'] > 1)
        <nav class="flex flex-wrap items-center justify-between gap-2" aria-label="Páginas de execução">
            <x-filament::button data-previous-executions size="sm" color="gray" :disabled="$page === 1" wire:click="$set('executionPage', {{ $page - 1 }})">Anterior</x-filament::button>
            <span>Página {{ $page }} de {{ $board['pages'] }}</span>
            <x-filament::button data-next-executions size="sm" color="gray" :disabled="$page === $board['pages']" wire:click="$set('executionPage', {{ $page + 1 }})">Próxima</x-filament::button>
        </nav>
    @endif
</div>
