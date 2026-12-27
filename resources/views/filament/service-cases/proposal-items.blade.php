@if($this->proposalCaseId)
    @php
        $lines = $this->proposalBaseline['items'];
        $count = count($lines);
        $summary = \App\Filament\Support\CaseItemRows::summaries(
            $this->getRecord()->customer, array_slice($lines, 0, 3), $this->proposalBaseline['default_mode'] ?? null,
        );
    @endphp
    <section class="proposal-items-summary" data-proposal-items aria-label="{{ \App\Filament\Support\CaseItemsSection::TITLE }}">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <x-filament::icon icon="heroicon-o-queue-list" class="size-5 text-gray-500"/>
            <h2 class="font-semibold text-gray-950 dark:text-white">{{ \App\Filament\Support\CaseItemsSection::TITLE }}</h2>
            <span class="text-sm text-gray-600 dark:text-gray-400">{{ $count === 1 ? '1 item' : $count.' itens' }}</span>
            <x-filament::link class="ms-auto" :href="$this->proposalTabUrl('itens')" color="gray" size="sm" icon="heroicon-o-pencil-square"
                aria-label="Editar serviços" data-proposal-destination="itens">Editar</x-filament::link>
        </div>
        @if($count)
            <ul class="mt-2 grid grid-cols-1 gap-1 text-sm">
                @foreach($summary as $i => $item)
                    @php
                        $line = $lines[$i];
                        $amount = \App\Services\Proposals\ProposalTotals::previewLine($line);
                    @endphp
                    <li class="flex min-w-0 items-baseline justify-between gap-3">
                        <span class="min-w-0 truncate" title="{{ $item['label'] }}">{{ str_replace('.', ',', rtrim(rtrim(bcadd($line['quantity'], '0', 3), '0'), '.')) }} × {{ $item['label'] }}</span>
                        <span class="shrink-0 tabular-nums">{{ $amount ? \App\Services\Proposals\ProposalTotals::format($amount['line_total']) : 'A definir' }}</span>
                    </li>
                @endforeach
            </ul>
            @if($count > 3)
                <x-filament::link :href="$this->proposalTabUrl('itens')" size="sm" data-proposal-destination="itens">Ver todos os {{ $count }} itens</x-filament::link>
            @endif
        @else
            <p class="mt-2 text-sm">Nenhum item cadastrado.</p>
        @endif
        @if($errors->hasAny(['data.items', 'data.items.*']))
            <p data-validation-error class="mt-2 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $errors->first('data.items') ?: $errors->first('data.items.*') }}</p>
        @endif
    </section>
@elseif($errors->hasAny(['data.items', 'data.items.*']))
    @include('filament.service-cases.item-errors', ['url' => $this->caseItemsUrl()])
@endif
