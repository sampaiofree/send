@php
    use App\Enums\PermissionKey;
    use App\Enums\WorkOrderStatus;

    $revision = $released ?? $plan;
    $information = $orderPage === 'informacoes';
@endphp
<section data-order-view="{{ $orderPage }}" @class(['min-w-0', 'proposal-view' => !$information])
    x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail" aria-label="Ordem de serviço do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Ordem de serviço</h2>
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::badge :color="$order->operational_status->getColor()">Revisão {{ $revision->displayNumber() }} · {{ $order->operational_status->getLabel() }}</x-filament::badge>
                @if($released && $plan?->status === 'draft' && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true))
                    <x-filament::badge :color="$plan->state()->getColor()" data-order-draft>Revisão {{ $plan->displayNumber() }} · {{ $plan->state()->getLabel() }}</x-filament::badge>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($information && $case->allowsChanges())
                <div x-bind:inert="editing" class="inert:opacity-50">{{ $this->followUpAction }}</div>
            @endif
            @unless($information)
                <button type="button" class="min-h-11 cursor-pointer rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:border-white/20 dark:bg-gray-900 dark:text-primary-300 dark:hover:bg-gray-800" data-sheet-zoom aria-pressed="false" wire:ignore>Ampliar</button>
                @if($released && $order->operational_status !== \App\Enums\WorkOrderStatus::Cancelled)
                    <x-filament::button tag="a" icon="heroicon-o-printer" color="gray"
                        :href="route('work-orders.print', ['tenant' => filament()->getTenant()->slug, 'case' => $case, 'revision' => $released])"
                        target="_blank" rel="noopener">
                        Imprimir OS
                    </x-filament::button>
                @endif
            @endunless
            @if($information && $released && $case->allowsChanges() && $this->planningAction->isVisible())
                {{ $this->planningAction }}
            @endif
            @if($case->allowsChanges() && Gate::allows('cancel', $order))
                <div x-bind:inert="editing" class="inert:opacity-50">
                    <x-filament-actions::group :actions="[$this->cancelOrderAction]" label="Mais opções da OS" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
                </div>
            @endif
        </div>
    </div>
    @if($showDifferences && $operational && $plan?->status === 'draft')
        <div class="mb-4">@include('filament.service-cases.revision-changes', ['commercial' => []])</div>
    @endif
    @if($order->operational_status === \App\Enums\WorkOrderStatus::Cancelled)
        <p class="mb-4 text-sm" role="status">OS cancelada em {{ $order->cancelled_at->timezone($zone)->format('d/m/Y H:i') }}. A execução está interrompida.
            @can(PermissionKey::WorkOrdersCancel->value) {{ $order->cancellation_reason }} @endcan
        </p>
    @endif
    @if($information)
        @if($planning || $case->internal_assignee_id || $case->internal_delivery_date)
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                <div class="min-w-0 space-y-1 wrap-anywhere">
                    @if($case->internal_assignee_id || $case->internal_delivery_date)
                        <p>Acompanhamento interno · {{ $case->internalAssignee?->user->name ?? 'Sem responsável' }} · Entrega {{ $day($case->internal_delivery_date) }}</p>
                    @endif
                    @if($planning)
                        <p>Planejamento em revisão · Entrega {{ $day($planning['expected_delivery_date']) }}</p>
                        @if(filled($planning['notes']))<p class="whitespace-pre-line">Observação do laboratório · {{ $planning['notes'] }}</p>@endif
                    @endif
                </div>
            </div>
        @endif
        @include('filament.service-cases.order-information')
    @else
        <div class="proposal-scroll" tabindex="0" aria-label="Folhas da ordem de serviço">
            <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
                @include('filament.service-cases.work-order-page')
            </div></div>
        </div>
    @endif
</section>
@unless($information)
    @script
    <script>
        @include('filament.service-cases.sheet-layout')
    </script>
    @endscript
@endunless
