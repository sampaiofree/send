<div class="space-y-5">
    <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">
            <x-filament::icon icon="heroicon-o-clock" class="size-5"/>
        </div>
        <div class="min-w-0">
            <h3 class="break-words text-base font-semibold text-gray-950 dark:text-white">{{ $intervention['service'] }}</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $intervention['history']->count() }} {{ $intervention['history']->count() === 1 ? 'ocorrência registrada' : 'ocorrências registradas' }}</p>
        </div>
    </div>
    <ol class="space-y-3">
        @foreach($intervention['history'] as $item)
            @php
                $confirmed = $item->confirmedDueRecord();
                $definition = $confirmed ? $confirmed->definition() : (! $item->requires_document || $item->dueRecords->isEmpty() ? ($item->currentTechnicalRecord?->data['next_intervention'] ?? []) : []);
            @endphp
            <li class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Data de execução do serviço</p>
                        <p class="mt-0.5 text-sm font-semibold tabular-nums text-gray-950 dark:text-white">{{ $item->performed_on?->format('d/m/Y') ?? 'Não definida' }}</p>
                    </div>
                    <x-filament::badge :color="$item->status->getColor()">{{ $item->status->getLabel() }}</x-filament::badge>
                </div>
                <div class="space-y-3 px-4 py-4">
                    @if($confirmed?->next_due_date)<p class="text-sm font-medium text-success-600 dark:text-success-400">{{ $confirmed->confirmationLabel() }}</p>@endif
                    @include('filament.assets.intervention-definition', ['definition' => $definition, 'showReferenceDate' => false])
                    @can('view', $item)
                        <div class="border-t border-gray-200 pt-3 dark:border-white/10">
                            <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $item->work_order_id, 'item' => $item->id])" icon="heroicon-o-arrow-top-right-on-square" icon-position="after">
                                Abrir execução
                            </x-filament::link>
                        </div>
                    @endcan
                </div>
            </li>
        @endforeach
    </ol>
</div>
