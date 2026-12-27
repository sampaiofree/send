<x-filament-panels::page>
    @php
        $money = fn ($amount) => \App\Services\Proposals\ProposalTotals::format($amount);
    @endphp
    @include('filament.proposals.cancellation')
    @if($snapshot === null)
        @if($proposal->isCancelled())
            <x-filament::badge class="w-fit" color="gray">Proposta cancelada · Revisão {{ $revision->displayNumber() }}</x-filament::badge>
        @else
            <x-filament::callout color="warning" heading="Proposta em rascunho" :description="$revision->reviewWarning()" />
        @endif
    @else
    @php
        $quantity = fn ($value) => str_replace('.', ',', rtrim(rtrim($value, '0'), '.'));
        $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : 'A definir';
        $terms = \App\Models\ProposalRevision::snapshotTerms($snapshot);
        $draft = $revision->status === 'draft';
        $fields = ['reviewer_name' => 'Analisado criticamente por', 'purchase_order_reference' => 'Ordem de compra do cliente']
            + \App\Filament\Support\ProposalCondition::LABELS
            + ($terms['model_type'] === 'technical' ? ['supplier_responsibilities' => 'Responsabilidades da empresa', 'customer_responsibilities' => 'Responsabilidades do cliente'] : [])
            + ['notes' => 'Observações'];
        $sections = [
            'Escopo e condições' => ['heroicon-o-clipboard-document-list', $fields],
            'Condições comerciais' => ['heroicon-o-banknotes', \App\Filament\Support\ProposalCondition::COMMERCIAL_LABELS],
        ];
    @endphp
    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 bg-white px-5 py-4 dark:border-white/10 dark:bg-gray-900">
        <strong class="wrap-anywhere">{{ $snapshot['customer']['legal_name'] }}</strong>
        <strong class="ms-auto tabular-nums text-primary-600 dark:text-primary-300">{{ $money($snapshot['totals']['grand_total']) }}</strong>
        @if($proposal->isCancelled())
            <x-filament::badge color="gray">Proposta cancelada</x-filament::badge>
        @else
            <x-filament::badge :color="$revision->statusColor()">{{ $revision->statusLabel() }}</x-filament::badge>
        @endif
        <span class="text-sm text-gray-500 dark:text-gray-400">{{ \App\Enums\ProposalModelType::from($terms['model_type'])->getLabel() }} · Revisão {{ $revision->displayNumber() }}</span>
        @if($proposal->isCancelled())
            <x-filament::badge color="gray">{{ $draft ? 'Rascunho arquivado' : 'Revisão arquivada' }}</x-filament::badge>
        @elseif($proposal->current_revision_id === $revision->id)
            <x-filament::badge color="success">Revisão vigente</x-filament::badge>
        @elseif(!$draft)
            <x-filament::badge color="gray">Revisão anterior</x-filament::badge>
        @endif
    </div>
    @if(!$proposal->isCancelled() && ($warning = $revision->reviewWarning()))
        <div role="alert" class="rounded-lg border border-warning-200 bg-warning-50 p-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
            {{ $warning }}
        </div>
    @elseif($draft && $this->issueAction->isVisible() && $this->issueAction->isDisabled())
        <x-filament::callout color="warning" heading="Dados obrigatórios pendentes" :description="$this->issueAction->getTooltip()" />
    @endif
    @if(!$proposal->isCancelled() && $draft && $proposal->current_revision_id)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning-200 bg-warning-50 p-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
            <div><p class="font-medium">Revisão {{ $revision->displayNumber() }} em elaboração</p><p class="text-gray-600 dark:text-gray-300">{{ $revision->change_reason }}</p></div>
            <x-filament::link :href="\App\Filament\Resources\ProposalResource::getUrl('view', ['record' => $proposal, 'revision' => $proposal->current_revision_id])">Consultar revisão vigente</x-filament::link>
        </div>
    @endif
    @if($linkedOrder)
        <x-filament::section>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Ordem de serviço vinculada</p>
                    <p class="mt-1 font-semibold">{{ $linkedOrder->number?->display_number ?? 'OS sem número' }} · {{ $linkedOrder->operational_status->getLabel() }}</p>
                </div>
                @can('view', $linkedOrder)
                    <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $linkedOrder])">Consultar OS</x-filament::button>
                @endcan
            </div>
        </x-filament::section>
    @endif
    @if($decision = $revision->decision)
        <x-filament::section heading="Resposta do cliente">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><p class="text-sm text-gray-500 dark:text-gray-400">Decisão</p><p class="font-semibold">{{ $revision->statusLabel() }}</p><p class="text-sm">{{ $decision->authorized_by_name }}</p></div>
                <div><p class="text-sm text-gray-500 dark:text-gray-400">Data e hora da resposta ({{ app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone }})</p><p class="font-medium">{{ $decision->decided_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                <div><p class="text-sm text-gray-500 dark:text-gray-400">Registrada por</p><p class="font-medium">{{ $decision->actor->user->name }}</p></div>
                <div><p class="text-sm text-gray-500 dark:text-gray-400">Meio e referência da resposta</p><p>{{ \App\Actions\Proposals\RecordProposalDecision::METHODS[$decision->method] }}{{ $decision->reference ? ' · '.$decision->reference : '' }}</p>
                    @if($decision->evidence)<x-filament::link icon="heroicon-o-paper-clip" :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $decision->evidence->identifier])">Baixar comprovante</x-filament::link>@endif
                </div>
                @if($decision->notes)<div class="sm:col-span-2"><p class="text-sm text-gray-500 dark:text-gray-400">Observações</p><p>{{ $decision->notes }}</p></div>@endif
            </div>
        </x-filament::section>
    @endif
    <x-filament::section>
        <div class="grid gap-5 md:grid-cols-2">
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Cliente</p>
                <p class="mt-1 text-lg font-semibold">{{ $snapshot['customer']['legal_name'] }}</p>
                @if($snapshot['contact'])<p class="mt-1 text-sm">{{ $snapshot['contact']['name'] }}</p>@endif
                @if($snapshot['location'])<p class="text-sm text-gray-500 dark:text-gray-400">{{ $snapshot['location']['name'] }}</p>@endif
            </div>
            <div class="md:text-right">
                <div><p class="text-sm text-gray-500 dark:text-gray-400">Data</p><p class="mt-1 font-medium">{{ $date($terms['issue_date']) }}</p></div>
            </div>
        </div>
    </x-filament::section>
    <x-filament::section heading="Itens da proposta" icon="heroicon-o-queue-list">
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach($snapshot['items'] as $item)
                <div class="grid gap-3 py-4 md:grid-cols-5">
                    <div class="min-w-0 md:col-span-2">
                        <p class="font-semibold break-words">{{ $item['description'] }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ implode(' · ', array_filter([$item['service']['name'], $item['asset']['tag'] ?? $item['asset']['internal_code'] ?? $item['type']['name'] ?? 'Sem equipamento', \App\Enums\ServiceExecutionMode::from($item['planned_mode'])->getLabel(), $item['location']['name'] ?? null])) }}</p>
                        @if(filled($item['technical_instructions'] ?? null))<p class="mt-2 text-sm whitespace-pre-line wrap-anywhere"><strong>Instruções técnicas</strong><br>{{ $item['technical_instructions'] }}</p>@endif
                        @if(filled($item['notes']))<p class="mt-2 text-sm whitespace-pre-line wrap-anywhere"><strong>{{ array_key_exists('technical_instructions', $item) ? 'Observações comerciais' : 'Observações do item' }}</strong><br>{{ $item['notes'] }}</p>@endif
                    </div>
                    <div class="text-sm"><span class="text-gray-500 dark:text-gray-400">Quantidade</span><p class="font-medium">{{ $quantity($item['quantity']) }} · {{ $item['service']['billing_unit'] }}</p></div>
                    <div class="text-sm"><span class="text-gray-500 dark:text-gray-400">Preço unitário</span><p class="font-medium">{{ $money($item['unit_price']) }}</p>@if(bccomp($item['discount'],'0',2)>0)<p class="text-gray-500 dark:text-gray-400">Desconto {{ $money($item['discount']) }}</p>@endif</div>
                    <div class="md:text-right text-sm"><span class="text-gray-500 dark:text-gray-400">Total do item</span><p class="font-semibold">{{ $money($item['line_total']) }}</p></div>
                </div>
            @endforeach
        </div>
        <div class="grid gap-3 rounded-lg bg-gray-50 p-4 sm:grid-cols-3 dark:bg-white/5">
            <div><p class="text-sm text-gray-500 dark:text-gray-400">Subtotal</p><p class="font-semibold">{{ $money($snapshot['totals']['subtotal']) }}</p></div>
            <div><p class="text-sm text-gray-500 dark:text-gray-400">Descontos</p><p class="font-semibold">{{ $money($snapshot['totals']['discount_total']) }}</p></div>
            <div class="sm:text-right"><p class="text-sm text-gray-500 dark:text-gray-400">Valor total</p><p class="text-xl font-semibold text-primary-600 dark:text-primary-300">{{ $money($snapshot['totals']['grand_total']) }}</p></div>
        </div>
    </x-filament::section>
    @foreach($sections as $heading => [$icon, $labels])
        <x-filament::section :heading="$heading" :icon="$icon">
            <div class="grid gap-5 sm:grid-cols-2">
                @forelse(array_filter($labels, fn ($key) => filled($terms[$key] ?? null) || $key === 'valid_until', ARRAY_FILTER_USE_KEY) as $key => $label)
                    <div class="min-w-0 {{ in_array($key, ['technical_scope', 'general_conditions', 'notes'], true) ? 'sm:col-span-2' : '' }}">
                        <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-1 whitespace-pre-line break-words">{{ $key === 'valid_until' ? $date($terms[$key] ?? null) : $terms[$key] }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Condições ainda não preenchidas.</p>
                @endforelse
            </div>
        </x-filament::section>
    @endforeach
    @endif
    <x-filament::section heading="Histórico de revisões" icon="heroicon-o-clock" collapsible collapsed>
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach($revisions as $version)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <strong>Revisão {{ $version->displayNumber() }}</strong>
                            <span class="text-gray-500 dark:text-gray-400">{{ $version->model_type->getLabel() }}</span>
                            @if($version->decision)<x-filament::badge :color="$version->statusColor()">{{ $version->statusLabel() }}</x-filament::badge>@endif
                            @if($version->id === $revision->id)<x-filament::badge color="primary">Em consulta</x-filament::badge>@endif
                            @if($proposal->isCancelled())
                                <x-filament::badge color="gray">{{ $version->status === 'draft' ? 'Rascunho arquivado' : 'Arquivada' }}</x-filament::badge>
                            @else
                                <x-filament::badge :color="$version->status === 'draft' ? 'warning' : ($proposal->current_revision_id === $version->id ? 'success' : 'gray')">{{ $version->status === 'draft' ? 'Rascunho' : ($proposal->current_revision_id === $version->id ? 'Vigente' : 'Anterior') }}</x-filament::badge>
                            @endif
                        </div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $money($version->grand_total) }} · {{ $version->formalized_at?->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') ?? $version->created_at->format('d/m/Y') }} · {{ $version->formalizer?->user->name ?? $version->creator->user->name }}</p>
                        @if($version->change_reason)<p class="text-sm mt-1">{{ $version->change_reason }}</p>@endif
                    </div>
                    <div class="flex items-center flex-wrap gap-3">
                        @if($version->id !== $revision->id)
                            <x-filament::link :href="\App\Filament\Resources\ProposalResource::getUrl('view', ['record' => $proposal, 'revision' => $version->id])">Consultar revisão</x-filament::link>
                        @endif
                        @if($version->pdfFile)
                            <x-filament::link icon="heroicon-o-arrow-down-tray" :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $version->pdfFile->identifier])">Baixar PDF</x-filament::link>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
    @can('share', $proposal)
        @if(! $this->canSend() && $this->activeLink())
            <div class="flex justify-end">{{ $this->revokeLinkAction }}</div>
        @endif
    @endcan
    @can('deliveryHistory', $proposal)
        @include('filament.proposals.history')
    @endcan
</x-filament-panels::page>
