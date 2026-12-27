@php
    $label = match (true) {
        $canStart && $item->queued => 'Assumir',
        $canStart && $row['mine'] && $status === 'correction' => 'Corrigir execução',
        $canStart && $row['mine'] => 'Continuar',
        default => 'Visualizar',
    };
    $url = \App\Filament\Resources\WorkOrderResource::getUrl('execution-item', [
        'record' => $order,
        'item' => $item->id,
        'filtro' => $this->executionFilter,
        'busca' => $this->executionSearch,
        'responsavelExecucao' => $this->executionResponsible,
        'paginaExecucao' => $page,
    ]);
@endphp
<x-filament::link :href="$url" data-execution-link aria-describedby="{{ $key }}-service {{ $key }}-equipment">{{ $label }}</x-filament::link>
