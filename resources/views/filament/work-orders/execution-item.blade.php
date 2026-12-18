<x-filament-panels::page>
    @if ($executionItem)
        <x-filament::section>
            <x-slot name="heading">{{ $executionItem->service_snapshot['name'] }}</x-slot>
            <x-slot name="afterHeader"><x-filament::badge :color="$executionItem->status->getColor()">{{ $executionItem->status->getLabel() }}</x-filament::badge></x-slot>
            <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-gray-500">Equipamento</dt><dd class="font-medium">{{ $executionItem->asset_snapshot ? implode(' · ', array_filter(\Illuminate\Support\Arr::only($executionItem->asset_snapshot, ['internal_code', 'name', 'tag', 'serial_number']))) : 'Sem equipamento identificado' }}</dd></div>
                <div><dt class="text-gray-500">Técnico</dt><dd>{{ $executionItem->responsible->user->name }}</dd></div>
                <div><dt class="text-gray-500">Modalidade e local</dt><dd>{{ $executionItem->execution->mode->getLabel() }} · {{ $executionItem->location_snapshot['name'] }}</dd></div>
                <div><dt class="text-gray-500">Registrado em</dt><dd>{{ $executionItem->created_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</dd></div>
                <div><dt class="text-gray-500">Registrado por</dt><dd>{{ $executionItem->registeredBy->user->name }}</dd></div>
            </dl>
            @foreach($executionItem->discrepancies as $difference)
                <div class="mt-3 rounded-lg bg-warning-50 p-3 text-sm">Diferença pendente de avaliação · {{ $difference->description }}</div>
            @endforeach
        </x-filament::section>
        @if($technicalHistory->isNotEmpty())
            <x-filament::section heading="Versões do registro técnico" collapsible collapsed>
                @foreach($technicalHistory as $version)
                    <details class="py-2 text-sm"><summary class="font-medium cursor-pointer">Versão {{ $version->version_no }} · {{ $version->created_at->format('d/m/Y H:i') }}</summary>
                        @if($version->change_reason)<p class="text-gray-500 mt-2">{{ $version->change_reason }}</p>@endif
                        @foreach($version->data as $field => $value)
                            <p class="mt-2"><strong>{{ \App\Actions\Executions\RecordExecutionItem::TECHNICAL_FIELDS[$field] ?? $field }}</strong></p><p class="whitespace-pre-line">{{ $value }}</p>
                        @endforeach
                    </details>
                @endforeach
            </x-filament::section>
        @endif
        <x-filament::section heading="Anexos">
            @forelse($executionItem->attachments as $attachment)
                <div class="py-2 text-sm"><a class="font-medium text-primary-600 hover:underline" href="{{ route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $attachment->file->identifier]) }}">{{ $attachment->file->original_name }}</a> {{ $attachment->description }}</div>
            @empty
                <p class="text-sm text-gray-500">Nenhum arquivo anexado.</p>
            @endforelse
        </x-filament::section>
    @endif
    @unless($executionItem)<p class="text-sm text-gray-500">Registre o serviço efetivamente realizado. Diferenças e serviços adicionais serão encaminhados para avaliação da autorização aplicável.</p>@endunless
    <form novalidate wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap items-center gap-3">
            @if (!$executionItem || auth()->user()->can('record', $executionItem))
                <x-filament::button type="submit" wire:target="save">Salvar execução</x-filament::button>
            @endif
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'executions'])">Voltar à OS</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
