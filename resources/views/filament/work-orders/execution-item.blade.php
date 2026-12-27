<x-filament-panels::page>
    @if ($executionItem)
        <x-filament::section compact>
            <x-slot name="heading">{{ $executionItem->service_snapshot['name'] }}</x-slot>
            <x-slot name="afterHeader"><x-filament::badge :color="$executionItem->status->getColor()">{{ $executionItem->queued?'Na fila':$executionItem->status->getLabel() }}</x-filament::badge></x-slot>
            <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><dt class="text-gray-500 dark:text-gray-400">Equipamento</dt><dd class="font-medium">{{ $executionItem->asset_snapshot ? implode(' · ', array_filter(\Illuminate\Support\Arr::only($executionItem->asset_snapshot, ['internal_code', 'name', 'tag', 'serial_number']))) : 'Sem equipamento identificado' }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Local previsto para este item</dt><dd>{{ $executionItem->plannedItem?->planning_snapshot['location']['name'] ?? 'Não definido' }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Modalidade e local de atendimento registrados</dt><dd>{{ $executionItem->execution->mode->getLabel() }} · {{ $executionItem->location_snapshot['name'] }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Técnico</dt><dd>{{ $executionItem->queued?'Aguardando responsável':$executionItem->responsible->user->name }}</dd></div>
                @php
                    $locationParts = array_filter([
                        $executionItem->asset_snapshot['installation']['name'] ?? null,
                        \App\Services\Locations\AssetLocation::detail($executionItem->asset_snapshot ?? []),
                    ], filled(...));
                @endphp
                <div><dt class="text-gray-500 dark:text-gray-400">Localização permanente registrada</dt><dd>{{ $locationParts ? implode(' · ', $locationParts) : 'Não informada' }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Registrado em</dt><dd>{{ $executionItem->created_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Registrado por</dt><dd>{{ $executionItem->registeredBy->user->name }}</dd></div>
                <div><dt>Documento previsto</dt><dd>{{ $executionItem->requires_document ? 'Sim' : 'Dispensado' }}</dd></div>
                <div><dt>Classificação prevista</dt><dd>{{ \App\Enums\ServiceClassification::tryFrom($executionItem->plannedItem?->classification_hint??'')?->getLabel() ?? 'A definir' }}</dd></div>
            </dl>
            @if ($custody || ($executionItem->asset_id && $executionItem->execution->mode === \App\Enums\ServiceExecutionMode::Laboratory))
                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-gray-500 dark:text-gray-400">Situação do recebimento e da devolução</span>
                    <x-filament::badge :color="$custody?->event_type->getColor() ?? 'gray'">{{ $custody?->event_type->getLabel() ?? 'Sem registro físico' }}</x-filament::badge>
                    @if($custodyUrl)<a class="font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ $custodyUrl }}">Consultar recebimento</a>@endif
                </div>
            @endif
            @foreach($executionItem->discrepancies as $difference)
                <div class="mt-3 rounded-lg border border-warning-200 bg-warning-50 p-3 text-sm text-warning-900 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-200">
                    <p class="font-medium">{{ $difference->label() }} · {{ $difference->statusLabel() }}</p>
                    <p class="mt-1 whitespace-pre-line">{{ $difference->description }}</p>
                </div>
            @endforeach
        </x-filament::section>
        @if($correctionReason)
            <x-filament::callout color="warning" heading="Correção técnica solicitada" :description="$correctionReason" />
        @endif
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button :color="$this->previewing?'gray':'primary'" wire:click="editInformation">Informações</x-filament::button>
            <x-filament::button :color="$this->previewing?'primary':'gray'" wire:click="showPreview" :disabled="$this->previewing">Visualizar</x-filament::button>
            <span role="status" wire:loading.delay wire:target="showPreview">Preparando a prévia…</span>
        </div>
        @if($this->previewing)
            <x-filament::section heading="Resumo técnico" description="Última versão salva do serviço">
                @include('filament.work-orders.technical-summary', ['technical' => $executionItem->currentTechnicalRecord?->data ?? []])
            </x-filament::section>
        @endif
        @if(!$this->previewing)
        @if($technicalHistory->isNotEmpty())
            <x-filament::section heading="Versões do registro técnico" collapsible collapsed>
                @foreach($technicalHistory as $version)
                    <details class="py-2 text-sm"><summary class="font-medium cursor-pointer">Versão {{ $version->version_no }} · {{ $version->created_at->format('d/m/Y H:i') }}</summary>
                        @if($version->change_reason)<p class="text-gray-500 mt-2 dark:text-gray-400">{{ $version->change_reason }}</p>@endif
                        @if($executionItem->asset_id && ! isset($version->data['next_intervention']))
                            <p class="mt-2 text-gray-500 dark:text-gray-400">Próxima intervenção não definida.</p>
                        @endif
                        @include('filament.work-orders.technical-summary', ['technical' => $version->data])
                    </details>
                @endforeach
            </x-filament::section>
        @endif
        <x-filament::section heading="Anexos">
            @forelse($executionItem->attachments as $attachment)
                <div class="py-2 text-sm"><a class="font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $attachment->file->identifier]) }}">{{ $attachment->file->original_name }}</a> {{ $attachment->description }}</div>
            @empty
                <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum arquivo anexado.</p>
            @endforelse
        </x-filament::section>
        @endif
    @endif
    @if(!$this->previewing)
    @if (filled($technicalInstructions))
        <x-filament::section heading="Instruções técnicas" icon="heroicon-o-clipboard-document-list" icon-color="primary" compact>
            <p class="text-sm whitespace-pre-line wrap-anywhere">{{ $technicalInstructions }}</p>
        </x-filament::section>
    @endif
    @unless($executionItem)
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle"
            heading="Registre o serviço efetivamente realizado"
            description="Registrar uma diferença ou um serviço adicional não autoriza a execução. Solicite a autorização antes de executar um serviço extra." />
    @endunless
    <form novalidate wire:submit="save" class="space-y-6">
        @foreach(['document','technical','template','repeated_from_item_id'] as $key)
            @foreach($errors->get('data.'.$key) as $error)
                <p role="alert" class="text-danger-600">{{ $error }}</p>
            @endforeach
        @endforeach
        {{ $this->form }}
        <div class="send-form-actions flex flex-wrap items-center gap-3">
            @if (!$executionItem || auth()->user()->can('record', $executionItem))
                @php
                    $submit = match (true) {
                        $executionItem?->status->final() => 'Salvar nova versão técnica',
                        ($this->data['status'] ?? null) === 'performed' => 'Concluir serviço',
                        $executionItem && ($this->data['status'] ?? null) === 'in_progress' => 'Salvar rascunho',
                        default => 'Salvar execução',
                    };
                @endphp
                <x-filament::button type="submit" wire:target="save">{{ $submit }}</x-filament::button>
            @endif
            <x-filament::button tag="a" color="gray" :href="$caseUrl ?? \App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'executions'])">{{ $caseUrl ? 'Voltar à execução' : 'Voltar à OS' }}</x-filament::button>
        </div>
    </form>
    @endif
</x-filament-panels::page>
