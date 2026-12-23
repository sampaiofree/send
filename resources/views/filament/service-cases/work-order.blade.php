@php
    use App\Enums\PermissionKey;

    $revision = $released ?? $plan;
    $needsPlanning = !$released && (!$order->coordinator_membership_id || blank($revision->scope));
@endphp
<section class="proposal-view" aria-label="Ordem de serviço do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Ordem de serviço</h2>
            <x-filament::badge :color="$order->operational_status->getColor()">Revisão {{ $revision->displayNumber() }} · {{ $order->operational_status->getLabel() }}</x-filament::badge>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="min-h-11 cursor-pointer rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:border-white/20 dark:bg-gray-900 dark:text-primary-300 dark:hover:bg-gray-800" data-sheet-zoom aria-pressed="false" wire:ignore>Ampliar</button>
            @if($released && $order->operational_status !== \App\Enums\WorkOrderStatus::Cancelled)
                <x-filament::button tag="a" icon="heroicon-o-printer" color="gray"
                    :href="route('work-orders.print', ['tenant' => filament()->getTenant()->slug, 'case' => $case, 'revision' => $released])"
                    target="_blank" rel="noopener">
                    Imprimir OS
                </x-filament::button>
            @endif
            @if($edit['order'])
                <x-filament::button tag="a" :href="$edit['order']" color="gray" icon="heroicon-o-pencil-square" :aria-label="$needsPlanning ? 'Completar planejamento' : 'Editar planejamento'">
                    {{ $needsPlanning ? 'Completar' : 'Editar' }} planejamento
                </x-filament::button>
            @endif
            @if($case->allowsChanges() && Gate::allows('cancel', $order))
                <x-filament-actions::group :actions="[$this->cancelOrderAction]" label="Mais opções da OS" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
            @endif
        </div>
    </div>
    @if($order->operational_status === \App\Enums\WorkOrderStatus::Cancelled)
        <p class="mb-4 text-sm" role="status">OS cancelada em {{ $order->cancelled_at->timezone($zone)->format('d/m/Y H:i') }}. A execução está interrompida.
            @can(PermissionKey::WorkOrdersCancel->value) {{ $order->cancellation_reason }} @endcan
        </p>
    @elseif($needsPlanning && !$advance)
        <div role="status" class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">
            Confira o responsável e o escopo antes de gerar a OS.
        </div>
    @endif
    <div class="proposal-scroll" tabindex="0" aria-label="Folhas da ordem de serviço">
        <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
            @include('filament.service-cases.work-order-page')
        </div></div>
    </div>
</section>
@script
<script>
    @include('filament.service-cases.sheet-layout')
</script>
@endscript
