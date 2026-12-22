<div class="space-y-4">
    <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5 space-y-1 text-sm">
        <p class="font-semibold">{{ $difference->label() }}</p>
        <p class="whitespace-pre-line wrap-anywhere">{{ $difference->description }}</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">Detectada em {{ $difference->detected_at->setTimezone($timezone)->format('d/m/Y H:i') }}</p>
    </div>
    @forelse($events as $event)
        <article class="rounded-lg border border-gray-200 dark:border-white/10 p-4 space-y-3 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">{{ $event->label() }}</h3>
                <x-filament::badge :color="$event->blocking_status === 'blocking' ? 'warning' : 'success'">{{ $event->blocking_status === 'blocking' ? 'Publicação impedida' : 'Sem impedimento por esta decisão' }}</x-filament::badge>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $event->created_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $event->actor->user->name }}</p>
            <dl class="grid grid-cols-2 gap-3">
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Impacto</dt><dd>{{ \App\Models\ExecutionDiscrepancy::impactOptions()[$event->impact] }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Alcance</dt><dd>{{ $event->scope === 'whole_order' ? 'Toda a OS' : 'Execuções afetadas' }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Novo aceite comercial</dt><dd>{{ $event->requires_commercial_acceptance ? 'Necessário' : 'Dispensado' }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Revisão da OS</dt><dd>{{ $event->requires_revision ? 'Necessária' : 'Dispensada' }}</dd></div>
            </dl>
            <p class="whitespace-pre-line wrap-anywhere"><strong>Justificativa</strong><br>{{ $event->reason }}</p>
            @if($event->scope === 'items')
                <div><p class="font-medium">Execuções afetadas</p>
                    @foreach($event->affected_items_snapshot as $item)
                        <p class="text-gray-600 dark:text-gray-300 wrap-anywhere">#{{ $item['id'] }} · {{ $item['asset'] ?? 'Sem equipamento' }} · {{ $item['service'] }}</p>
                    @endforeach
                </div>
            @endif
            @if($event->matchedPlan)
                <p><strong>Item planejado relacionado</strong><br>Item {{ $event->matchedPlan->line_no }} · {{ $event->matchedPlan->planning_snapshot['service']['name'] }}</p>
            @endif
            @if($event->reconciledRevision)
                <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $difference->work_order_id, 'revision' => $event->reconciledRevision->id, 'tab' => 'comparison'])">Resolução fundamentada na revisão {{ $event->reconciledRevision->displayNumber() }}</x-filament::link>
            @endif
            @if($authorization = $event->authorization)
                <div class="rounded-lg bg-gray-50 dark:bg-white/5 p-3 space-y-2">
                    <p class="font-medium">Autorização de escopo</p>
                    <p>{{ ['authorized' => 'Autorizada', 'refused' => 'Recusada', 'acknowledged' => 'Ciência registrada'][$authorization->decision] }} · {{ $authorization->authorized_by_name }}</p>
                    <p class="text-gray-600 dark:text-gray-300">{{ $authorization->occurred_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ (\App\Actions\WorkOrders\ReleaseWorkOrder::METHODS + ['verbal' => 'Registro verbal'])[$authorization->method] }}</p>
                    @if($timing = $event->authorizationTiming($timezone))<p class="text-xs text-gray-500 dark:text-gray-400">{{ $timing }}</p>@endif
                    <p class="whitespace-pre-line wrap-anywhere">{{ $authorization->scope }}</p>
                    <p class="wrap-anywhere">Referência {{ $authorization->reference }}</p>
                </div>
            @endif
            @if($event->evidence)
                <x-filament::link :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $event->evidence->identifier])" icon="heroicon-o-paper-clip">{{ $event->evidence->original_name }}</x-filament::link>
            @endif
        </article>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma decisão registrada.</p>
    @endforelse
</div>
