@php
    $completed = $this->record->operational_status === \App\Enums\WorkOrderStatus::Completed;
    $revisionId = $this->record->current_released_revision_id;
@endphp
<x-filament::section>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            @if($completed)
                <x-filament::badge color="success" icon="heroicon-o-check-circle">OS concluída</x-filament::badge>
                <p class="mt-2 font-semibold">{{ $this->record->completed_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $this->record->completedBy->user->name }}</p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $this->record->closure_reason }}</p>
            @elseif($closure['blockers'])
                <x-filament::badge color="warning">{{ count($closure['blockers']) }} {{ count($closure['blockers']) === 1 ? 'impedimento' : 'impedimentos' }}</x-filament::badge>
                <h2 class="mt-2 text-lg font-semibold">Encerramento pendente</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Resolva os itens abaixo para concluir a OS. Os certificados aptos podem ser publicados individualmente.</p>
            @else
                <x-filament::badge color="success" icon="heroicon-o-check-circle">Pronta para conclusão</x-filament::badge>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Todos os controles obrigatórios estão atendidos.</p>
            @endif
        </div>
        @if(!$completed && Gate::allows('close', $this->record))
            <x-filament::button icon="heroicon-m-check-circle" wire:click="mountAction('completeOrder', { revision: {{ $revisionId }} })" :disabled="(bool) $closure['blockers']">Concluir OS</x-filament::button>
        @endif
    </div>
    @if(!$completed && $closure['blockers'])
        <ul class="mt-4 space-y-2 border-t border-gray-200 pt-4 text-sm dark:border-white/10">
            @foreach($closure['blockers'] as $blocker)
                <li class="flex items-start gap-2"><x-filament::icon icon="heroicon-o-exclamation-circle" class="h-5 w-5 shrink-0 text-warning-600 dark:text-warning-300" /><span>{{ $blocker }}</span></li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
<x-filament::section heading="Destinação dos itens planejados">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @foreach($closure['planning'] as $row)
            @php($line = $row['line'])
            <div class="py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold">{{ $line->line_no }} · {{ $line->planning_snapshot['service']['name'] }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $line->planning_snapshot['asset']['tag'] ?? $line->planning_snapshot['asset']['internal_code'] ?? $line->planning_snapshot['type']['name'] ?? 'Serviço por quantidade' }}</p>
                        <p class="mt-1 text-sm">Previsto {{ $quantity($row['progress']['planned']) }} · Executado {{ $quantity($row['progress']['executed']) }} · Destinado {{ $quantity($row['disposed']) }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::badge :color="bccomp($row['remaining'], '0', 3) === 0 ? 'success' : 'warning'">{{ bccomp($row['remaining'], '0', 3) === 0 ? 'Destinação completa' : 'Saldo '.$quantity($row['remaining']) }}</x-filament::badge>
                        @if(bccomp($row['remaining'], '0', 3) > 0 && Gate::allows('reconcile', $this->record))
                            <x-filament::button size="sm" color="gray" wire:click="mountAction('finalDisposition', { target: 'planning', id: {{ $line->id }}, revision: {{ $revisionId }}, remaining: '{{ $row['remaining'] }}' })">Destinar saldo</x-filament::button>
                        @endif
                    </div>
                </div>
                @foreach($row['destinations'] as $event)
                    <div class="mt-2 flex flex-wrap items-start justify-between gap-2 rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">
                        <div><strong>{{ $event->label() }} · {{ $quantity($event->quantity) }}</strong><p>{{ $event->reason }}</p><p class="text-gray-500 dark:text-gray-400">{{ $event->authorization->authorized_by_name }} · {{ $event->authorization->reference }} · {{ $event->actor->user->name }}</p></div>
                        @can('reconcile', $this->record)
                            <x-filament::link color="danger" wire:click="mountAction('reverseDisposition', { target: 'planning', id: {{ $event->id }} })">Reverter</x-filament::link>
                        @endcan
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
</x-filament::section>
<x-filament::section heading="Documentos obrigatórios">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @forelse($closure['documents'] as $row)
            @php($item = $row['item'])
            <div class="py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <a class="font-semibold text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id]) }}">{{ $item->service_snapshot['name'] }}</a>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Execução #{{ $item->id }} · {{ $item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? 'Sem equipamento' }}</p>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                        @if($row['published'])
                            <x-filament::badge color="success">Publicado</x-filament::badge>
                        @elseif($row['destination'])
                            <x-filament::badge color="gray">{{ $row['destination']->label() }}</x-filament::badge>
                        @elseif($row['blocked'])
                            <x-filament::badge color="danger">Publicação impedida</x-filament::badge>
                        @else
                            <x-filament::badge color="warning">Aguardando publicação</x-filament::badge>
                        @endif
                        @foreach($item->certificates as $certificate)
                            @can('view', $certificate)
                                <x-filament::link :href="\App\Filament\Resources\CertificateResource::getUrl('edit', ['record' => $certificate->id, 'origem' => ($case ?? null) ? 'certificados' : null])">{{ $certificate->number?->display_number ?? 'Abrir certificado' }}</x-filament::link>
                            @endcan
                        @endforeach
                        @if(!$row['published'] && !$row['destination'] && Gate::allows('reconcile', $this->record))
                            <x-filament::button size="sm" color="gray" wire:click="mountAction('finalDisposition', { target: 'document', id: {{ $item->id }}, revision: {{ $revisionId }} })">Destinar documento</x-filament::button>
                        @endif
                    </div>
                </div>
                @if($event = $row['destination'])
                    <div class="mt-2 flex flex-wrap items-start justify-between gap-2 rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">
                        <div><p>{{ $event->reason }}</p><p class="text-gray-500 dark:text-gray-400">{{ $event->authorization->authorized_by_name }} · {{ $event->authorization->reference }} · {{ $event->actor->user->name }}</p></div>
                        @can('reconcile', $this->record)
                            <x-filament::link color="danger" wire:click="mountAction('reverseDisposition', { target: 'document', id: {{ $event->id }} })">Reverter</x-filament::link>
                        @endcan
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma execução realizada exige documento.</p>
        @endforelse
    </div>
</x-filament::section>
