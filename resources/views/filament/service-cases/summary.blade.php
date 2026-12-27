@php
    use App\Filament\Resources\ServiceCaseResource;
    use App\Services\PlannedMode;

    $area = fn (string $tab, array $params = []) => $tab === 'recebimento' ? ServiceCaseResource::itemsUrl($case, 'recebimento') : ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $tab] + $params);
    $mode = $working ? ($workingData['default_mode'] ?? null) : ($request?->default_mode ?? $plan?->default_mode);
    $execution = $flow['execution'] ?? null;
    $publications = $flow['certificates'] ?? null;
    $custody = $flow['equipment'] ?? null;
    $toReturn = $custody ? $custody['received'] - $custody['returned'] : 0;
    $canEditNotes = !$edit['contact'] && $this->editRequestAction->isVisible();
@endphp
<div data-case-summary class="grid min-w-0 grid-cols-1 gap-4 max-sm:[&_.fi-section-header>.fi-icon]:hidden">
    <x-filament::section compact class="case-editable" heading="Informações do atendimento" icon="heroicon-o-clipboard-document-list">
        <x-slot name="afterHeader">
            <div class="case-customer-actions flex items-center sm:gap-2">
                @if($edit['contact'])
                    <x-filament::button tag="a" :href="$edit['contact']" color="gray" size="sm" wire:click.prevent="editProposalContact" icon="heroicon-o-pencil-square" aria-label="Editar solicitante e local">Editar</x-filament::button>
                @else
                    {{ $this->editRequestAction }}
                @endif
                @if($request && Gate::allows('cancel', $request))
                    <div x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail" x-bind:inert="editing" class="inert:opacity-50">
                        <x-filament-actions::group :actions="[$this->cancelRequestAction]" label="Mais opções do atendimento" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
                    </div>
                @endif
            </div>
        </x-slot>
        <dl class="case-client-data grid grid-cols-2 gap-4 sm:grid-cols-3">
            @if($request || $working || $contactName)
                <div><dt>Solicitante</dt><dd>{{ $contactName ?? 'Não informado' }}</dd></div>
            @endif
            @if($locationName)
                <div><dt>Unidade ou instalação</dt><dd>{{ $locationName }}</dd></div>
            @endif
            @if(isset(PlannedMode::OPTIONS[$mode]))
                <div><dt>Modalidade padrão</dt><dd>{{ PlannedMode::OPTIONS[$mode] }}</dd></div>
            @endif
            <div><dt>Aberto em</dt><dd>{{ $date($case->created_at) }}</dd></div>
            <div><dt>Aberto por</dt><dd>{{ $case->owner->user->name }}</dd></div>
            @if($case->allowsChanges() && $request?->cancellation_reason)
                <div class="col-span-full"><dt>Justificativa do cancelamento</dt><dd class="whitespace-pre-line">{{ $request->cancellation_reason }}</dd></div>
            @endif
        </dl>
        @if($request && Gate::allows('cancel', $request) && $blocker = $this->cancelRequestAction->getTooltip())
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300" role="status">{{ $blocker }}</p>
        @endif
    </x-filament::section>

    @if($lines || $edit['items'])
        @php
            $items = collect($lines);
            $identified = $items->pluck('asset_id')->filter()->unique()->count();
            $byType = $items->whereNull('asset_id')->whereNotNull('asset_type_id')->sum('quantity');
        @endphp
        <x-filament::section compact :heading="\App\Filament\Support\CaseItemsSection::TITLE" icon="heroicon-o-queue-list">
            <x-slot name="afterHeader">
                <x-filament::button tag="a" :href="ServiceCaseResource::itemsUrl($case, 'servicos')" size="sm" color="gray"
                    :icon="$edit['items'] ? 'heroicon-o-pencil-square' : 'heroicon-o-eye'">
                    {{ $edit['items'] ? ($lines ? 'Editar serviços' : 'Gerenciar serviços') : 'Ver serviços' }}
                </x-filament::button>
            </x-slot>
            <dl class="case-client-data grid grid-cols-2 gap-4 sm:grid-cols-3">
                @if($identified)
                    <div><dt>Equipamentos identificados</dt><dd>{{ $identified }}</dd></div>
                @endif
                @if($byType)
                    <div><dt>Equipamentos por tipo</dt><dd>{{ $quantity($byType) }}</dd></div>
                @endif
                <div><dt>{{ $items->contains('service_id', null) ? 'Quantidade solicitada' : 'Serviços solicitados' }}</dt><dd>{{ $quantity($items->sum('quantity')) }}</dd></div>
                @if(!$identified && !$byType)
                    @if($items->count() > 1)
                        <div><dt>Itens do pedido</dt><dd>{{ $items->count() }}</dd></div>
                    @elseif(blank($items->first()['service_id'] ?? null) && filled($items->first()['description'] ?? null))
                        <div class="col-span-full sm:col-span-2"><dt>Pedido do cliente</dt><dd class="line-clamp-2">{{ $items->first()['description'] }}</dd></div>
                    @endif
                @endif
            </dl>
        </x-filament::section>
    @endif

    @if($working)
        @php($preparing = $case->commercial_changes || $proposal->draftRevision)
        <x-filament::section compact heading="Proposta comercial" icon="heroicon-o-document-text">
            <x-slot name="afterHeader">
                <x-filament::link :href="$area('proposta', ['subaba' => 'visualizar'])" size="sm" aria-label="Visualizar proposta">Visualizar</x-filament::link>
            </x-slot>
            <dl class="case-client-data grid grid-cols-2 gap-4 sm:grid-cols-3">
                <div><dt>Situação</dt><dd>{{ $case->commercial_changes ? 'Revisão em elaboração' : $working->statusLabel().' · Rev. '.$working->displayNumber() }}</dd></div>
                @if(filled($workingData['valid_until'] ?? null))
                    <div><dt>Válida até</dt><dd>{{ $day($workingData['valid_until']) }}</dd></div>
                @endif
                <div><dt>{{ $preparing ? 'Total em elaboração' : 'Valor total' }}</dt><dd>{{ $working->hasPendingPrices() ? 'A definir' : $money($workingData['grand_total'] ?? $working->grand_total) }}</dd></div>
                @if($approved && (!$approved->is($working) || $preparing))
                    <div class="col-span-full"><dt>Último aceite · Rev. {{ $approved->displayNumber() }}</dt><dd>{{ $money($approved->grand_total) }}</dd></div>
                @endif
            </dl>
        </x-filament::section>
    @endif

    @if($order)
        @php($delivery = ($released ?? $plan)?->expected_delivery_date)
        <x-filament::section compact heading="Ordem de serviço" icon="heroicon-o-clipboard-document-check">
            <x-slot name="afterHeader">
                <x-filament::link :href="ServiceCaseResource::orderUrl($case, 'visualizar')" size="sm" aria-label="Visualizar ordem de serviço">Visualizar</x-filament::link>
            </x-slot>
            <dl class="case-client-data grid grid-cols-2 gap-4 sm:grid-cols-3">
                <div><dt>Situação</dt><dd>{{ $order->operational_status->getLabel() }}</dd></div>
                <div><dt>Responsável pela OS</dt><dd>{{ $order->coordinator?->user->name ?? 'A definir' }}</dd></div>
                @if($delivery)
                    <div><dt>Previsão de entrega</dt><dd>{{ $day($delivery) }}</dd></div>
                @endif
                @if($execution && $execution['planned'] > 0)
                    <div><dt>Serviços executados</dt><dd><a href="{{ $area('execucao') }}">{{ $quantity($execution['executed']) }} de {{ $quantity($execution['planned']) }}</a></dd></div>
                @endif
                @if($publications)
                    <div><dt>Certificados publicados</dt><dd><a href="{{ $area('certificados') }}">{{ $publications['published'] }} de {{ $publications['total'] }}</a></dd></div>
                @endif
                @if($toReturn)
                    <div><dt>Equipamentos a devolver</dt><dd><a href="{{ $area('recebimento') }}">{{ $toReturn }}</a></dd></div>
                @endif
            </dl>
        </x-filament::section>
    @endif

    @if($canEditNotes || filled($request?->notes))
        <x-filament::section compact heading="Observações gerais" icon="heroicon-o-chat-bubble-left-ellipsis">
            @if($canEditNotes)
                <x-slot name="afterHeader">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" aria-label="Editar observações gerais"
                        wire:click="mountAction('editRequest', { focusNotes: true })" wire:loading.attr="disabled">Editar</x-filament::button>
                </x-slot>
            @endif
            @if(filled($request->notes))
                <p class="text-sm whitespace-pre-line wrap-anywhere">{{ $request->notes }}</p>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Nenhuma observação registrada.</p>
            @endif
        </x-filament::section>
    @endif
</div>
@if($edit['request'])
    @livewire(\App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest::class, [
        'record' => $request->id, 'caseDetailsOnly' => true, 'focusNotes' => $this->focusNotes,
    ], key('request-details-'.$request->id.'-'.$request->version))
@elseif($edit['contact'] && $this->editingRequest)
    @livewire($edit['items'], [
        'record' => $proposal->id, 'contactDrawer' => true, 'returnToProposal' => $this->returnTo === 'proposta',
    ], key('proposal-contact-'.$proposal->id.'-'.$case->version))
@endif
