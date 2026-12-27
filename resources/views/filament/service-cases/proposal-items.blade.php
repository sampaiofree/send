@php
    use App\Filament\Support\CaseItemRows;
    use App\Services\Proposals\ProposalTotals;
@endphp
@if($this->proposalCaseId)
    @php
        $lines = $this->proposalBaseline['items'];
        $count = count($lines);
        $serviceTotals = CaseItemRows::totals($lines, $this->getRecord(), $this->editingCase());
        $showPrices = $serviceTotals['label'] !== null;
        $draft = $this->getRecord()->draftRevision;
        $summary = CaseItemRows::summaries(
            $this->getRecord()->customer, array_slice($lines, 0, 3, true), $this->proposalBaseline['default_mode'] ?? null,
        );
    @endphp
    <section class="case-editable proposal-items-summary" data-proposal-items aria-label="Serviços da proposta">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-3">
            <x-filament::icon icon="heroicon-o-queue-list" class="size-5 text-[#365c81] dark:text-sky-300"/>
            <h2 class="text-base font-semibold text-[#203b56] dark:text-primary-100">Serviços da proposta</h2>
            <x-filament::button tag="a" class="ms-auto" :href="$this->proposalTabUrl('itens')" color="gray" size="sm"
                icon="heroicon-o-pencil-square" data-proposal-destination="itens">Editar serviços</x-filament::button>
        </div>
        @if($draft?->hasIncompleteItems())
            <p class="mt-3 text-sm text-amber-800 dark:text-amber-200">{{ $draft->reviewWarning() }}</p>
        @endif
        @if($count)
            <table class="proposal-services" aria-label="Resumo dos serviços">
                <thead>
                    <tr>
                        <th scope="col">Serviço</th>
                        <th scope="col">Qtd.</th>
                        @if($showPrices)
                            <th scope="col">Valor total</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($summary as $i => $item)
                        <tr>
                            <th scope="row">{{ $item['label'] }}</th>
                            <td>{{ str_replace('.', ',', rtrim(rtrim(bcadd($lines[$i]['quantity'], '0', 3), '0'), '.')) }}</td>
                            @if($showPrices)
                                @php($total = $serviceTotals['rows'][$i]['total'])
                                <td>{{ $total !== null ? ProposalTotals::format($total) : 'A definir' }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if($count > 3)
                <x-filament::link :href="$this->proposalTabUrl('itens')" size="sm" data-proposal-destination="itens">Ver todos os {{ $count }} itens</x-filament::link>
            @endif
            @include('filament.service-cases.items-totals', ['proposalItemCount' => $count])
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
