<x-filament-panels::page>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="$revision->state()->getColor()">{{ $revision->state()->getLabel() }}</x-filament::badge>
            <span class="text-sm text-gray-500 dark:text-gray-400">Vigente {{ $this->record->releasedRevision?->displayNumber() ?? '—' }} · {{ $this->record->customer->legal_name }}</span>
        </div>
        <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'revisions'])" icon="heroicon-o-arrow-left">Voltar à OS</x-filament::link>
    </div>
    <x-filament::tabs label="Revisão da OS" class="flex-wrap justify-center gap-y-1">
        <x-filament::tabs.item :active="$tab === 'planning'" wire:click="$set('tab', 'planning')">Planejamento</x-filament::tabs.item>
        <x-filament::tabs.item :active="$tab === 'comparison'" wire:click="$set('tab', 'comparison')">Comparar revisões</x-filament::tabs.item>
    </x-filament::tabs>
    <x-filament::section heading="Informações da revisão">
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-gray-500 dark:text-gray-400">Criada por</dt><dd>{{ $revision->creator->user->name }} · {{ $revision->created_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>
            @if(filled($snapshot['reviewer_name'] ?? null))
                <div><dt class="text-gray-500 dark:text-gray-400">Análise crítica por</dt><dd class="wrap-anywhere">{{ $snapshot['reviewer_name'] }}</dd></div>
            @endif
            @if($revision->baseRevision)<div><dt class="text-gray-500 dark:text-gray-400">Referência</dt><dd>Revisão {{ $revision->baseRevision->displayNumber() }}</dd></div>@endif
            @if($revision->released_at)<div><dt class="text-gray-500 dark:text-gray-400">Liberada por</dt><dd>{{ $revision->releaser->user->name }} · {{ $revision->released_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>@endif
            @if($revision->abandoned_at)<div><dt class="text-gray-500 dark:text-gray-400">Abandonada por</dt><dd>{{ $revision->abandoner->user->name }} · {{ $revision->abandoned_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>@endif
        </dl>
        @if($revision->change_reason)<p class="mt-3 text-sm whitespace-pre-line wrap-anywhere"><strong>Justificativa</strong><br>{{ $revision->change_reason }}</p>@endif
        @if($revision->abandon_reason)<p class="mt-3 text-sm whitespace-pre-line wrap-anywhere"><strong>Motivo do abandono</strong><br>{{ $revision->abandon_reason }}</p>@endif
    </x-filament::section>
    @if($tab === 'planning')
        @include('filament.work-orders.responsibilities', ['responsibilities' => $snapshot['responsibilities'] ?? []])
        @if($editable)
            <form novalidate wire:submit="save" class="space-y-6">
                {{ $this->form }}
                <div class="send-form-actions flex flex-wrap items-center gap-3">
                    <x-filament::button type="submit" wire:target="save">Salvar e conferir revisão</x-filament::button>
                    <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'revisions'])">Voltar à OS</x-filament::button>
                </div>
            </form>
        @elseif($snapshot)
            <x-filament::section heading="Planejamento registrado">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach(['Cliente' => $snapshot['customer']['legal_name'], 'Coordenador da OS' => $snapshot['coordinator'], 'Solicitante' => $snapshot['contact']['name'] ?? null, 'Local previsto para os serviços' => $snapshot['location']['name'] ?? null, 'Início previsto' => $snapshot['expected_start_date'], 'Entrega prevista' => $snapshot['expected_delivery_date'], 'Nº ou referência do pedido do cliente' => $snapshot['purchase_order_reference'], 'Escopo' => $snapshot['scope'], 'Observações' => $snapshot['notes']] as $label => $value)
                        <div><dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="whitespace-pre-line wrap-anywhere">{{ $value ?? '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>
            <x-filament::section heading="Itens planejados">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach($snapshot['items'] as $item)
                        <div class="py-3 text-sm"><p class="font-medium">Item {{ $item['line_no'] }} · {{ $item['service']['name'] }}</p>
                            <p>{{ $item['asset']['internal_code'] ?? $item['type']['name'] ?? 'Sem equipamento' }} {{ $item['asset']['tag'] ?? '' }} · Quantidade {{ str_replace('.', ',', rtrim(rtrim(bcadd($item['quantity'], '0', 3), '0'), '.')) }}</p>
                            <p class="text-gray-500 dark:text-gray-400">{{ \App\Services\PlannedMode::OPTIONS[$item['planned_mode']] ?? 'A definir' }} · {{ $item['location']['name'] ?? '—' }}</p>
                            <p class="whitespace-pre-line wrap-anywhere">{{ $item['description'] }}</p>
                            @if($item['notes'])<p class="text-gray-500 whitespace-pre-line wrap-anywhere dark:text-gray-400">{{ $item['notes'] }}</p>@endif
                            @if(filled($item['technical_instructions'] ?? null))<p class="mt-2 whitespace-pre-line wrap-anywhere"><strong>Instruções técnicas</strong><br>{{ $item['technical_instructions'] }}</p>@endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    @elseif($tab === 'comparison')
        <x-filament::section heading="Comparação do planejamento" description="A análise utiliza os dados registrados em cada revisão.">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div class="text-sm font-medium">{{ $base ? 'Revisão '.$base->displayNumber().' → ' : '' }}Revisão {{ $revision->displayNumber() }}</div>
                @if($revisions->isNotEmpty())
                    <div class="flex items-center gap-2 text-sm"><label for="compare-revision">Comparar com</label><x-filament::input.wrapper><x-filament::input.select id="compare-revision" wire:model.live="compare">
                        <option value="">{{ $revision->baseRevision ? 'Revisão de referência' : 'Sem referência' }}</option>
                        @foreach($revisions as $other)<option value="{{ $other->id }}">Revisão {{ $other->displayNumber() }} · {{ $other->state()->getLabel() }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper></div>
                @endif
            </div>
            @if(!$comparison['general'] && !$comparison['items'])<p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma alteração de planejamento entre estas revisões.</p>@endif
            @if($comparison['general'])
                <div class="mb-4 rounded-lg border border-gray-200 dark:border-white/10 p-3"><p class="font-medium mb-3">Dados gerais <x-filament::badge color="warning">Alteração</x-filament::badge></p>
                    @include('filament.work-orders.revision-diff-fields', ['changes' => $comparison['general']])
                </div>
            @endif
            <div class="space-y-3">
                @foreach($comparison['items'] as $item)
                    <article class="rounded-lg border border-gray-200 dark:border-white/10 p-3">
                        <div class="flex flex-wrap gap-2 items-center mb-3"><x-filament::badge :color="['added'=>'success','removed'=>'danger','changed'=>'warning'][$item['type']]">{{ ['added'=>'Incluído','removed'=>'Removido','changed'=>'Alterado'][$item['type']] }}</x-filament::badge><h3 class="text-sm font-medium wrap-anywhere">{{ $item['title'] }}</h3></div>
                        @include('filament.work-orders.revision-diff-fields', ['changes' => $item['changes']])
                    </article>
                @endforeach
            </div>
        </x-filament::section>
    @endif
    <x-filament::section heading="Divergências relacionadas">
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse($revision->discrepancyLinks as $link)
                @php($difference = $link->discrepancy)
                <div class="py-3 text-sm space-y-1">
                    <div class="flex flex-wrap gap-2 items-center"><p class="font-medium">{{ $difference->label() }} · {{ $difference->executionItem?->asset_snapshot['tag'] ?? $difference->executionItem?->asset_snapshot['internal_code'] ?? 'Ocorrência '.$difference->execution_item_id }}</p><x-filament::badge :color="$difference->blocking_status === 'non_blocking' ? 'success' : 'warning'">{{ $difference->blockingLabel() }}</x-filament::badge></div>
                    <p class="text-gray-500 dark:text-gray-400">{{ $difference->description }}</p>
                    @if($event = $difference->latestEvent)
                        <p>{{ $event->label() }} · Novo aceite comercial {{ $event->requires_commercial_acceptance ? 'necessário' : 'dispensado' }}</p>
                        <p class="text-gray-500 dark:text-gray-400">{{ $event->authorization ? ['authorized' => 'Autorização registrada', 'refused' => 'Autorização recusada', 'acknowledged' => 'Ciência registrada'][$event->authorization->decision].' · '.$event->authorization->reference : 'Autorização ainda não registrada' }}</p>
                        @if($event->reconciled_revision_id === $revision->id)<x-filament::badge color="success">Resolvida nesta revisão</x-filament::badge>@endif
                    @endif
                </div>
            @empty<p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma divergência associada.</p>@endforelse
        </div>
        @if($revision->status === 'draft')<p class="mt-3 text-sm text-gray-500 dark:text-gray-400">A OS possui {{ $blockingCount }} divergência(s) impeditiva(s). A liberação avaliará as divergências relacionadas e manterá as pendências cuja alteração ou autorização for insuficiente.</p>
            <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'comparison'])">Consultar todos os impedimentos</x-filament::link>
        @endif
    </x-filament::section>
    <x-filament::section heading="Autorizações da revisão">
        @forelse($revision->authorizations->whereIn('kind', ['direct_order','revision_release']) as $authorization)
            <div class="text-sm py-2"><p class="font-medium">{{ $authorization->authorized_by_name }} · {{ $authorization->reference }}</p><p class="text-gray-500 dark:text-gray-400">{{ $authorization->occurred_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ \App\Actions\WorkOrders\ReleaseWorkOrder::METHODS[$authorization->method] ?? $authorization->method }}</p><p class="whitespace-pre-line wrap-anywhere">{{ $authorization->scope }}</p></div>
        @empty<p class="text-sm text-gray-500 dark:text-gray-400">A autorização da revisão será registrada na liberação.</p>@endforelse
    </x-filament::section>
</x-filament-panels::page>
