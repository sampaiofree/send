<div data-case-delivery class="grid min-w-0 grid-cols-1 gap-5" x-data="{ showDeliveryFilters: false }" x-on:open-modal.window="if ($event.detail.id === 'discard-changes' && $store.sidebar.isOpenMobile) $store.sidebar.close()">
    @if($canSend)
        <x-filament::section compact heading="Enviar ao cliente" icon="heroicon-o-paper-airplane">
            <div class="grid min-w-0 grid-cols-1 gap-4">
                @include('filament.proposals.share-document', ['inline' => true])
                <form novalidate wire:submit="review" class="delivery-compose min-w-0 space-y-4">
                    <div class="space-y-1 text-sm">
                        <h3 class="font-semibold">Canais e destinatários</h3>
                        @unless($prior)
                            <p class="text-gray-600 dark:text-gray-400">Selecione um canal ou ambos, conforme a disponibilidade.</p>
                        @endunless
                    </div>
                    {{ $this->form }}
                    @error('delivery')<p role="alert" class="text-sm text-danger-600 dark:text-danger-300">{{ $message }}</p>@enderror
                    <div class="delivery-actions">
                        <p>{{ $editable ? 'Personalize a mensagem deste envio mantendo {link_proposta} no texto.' : 'A mensagem segue o modelo da empresa. Confira o texto por destinatário antes de enviar.' }}</p>
                        @if($prior)
                            <x-filament::button tag="a" color="gray" :href="$this->deliveryUrl()">Cancelar reenvio</x-filament::button>
                        @else
                            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\ServiceCaseResource::getUrl('view', ['record'=>$this->caseId,'aba'=>'proposta','subaba'=>'visualizar'])">Cancelar</x-filament::button>
                        @endif
                        <x-filament::button type="submit" :disabled="empty($data['smtp']) && empty($data['chait'])" wire:target="review" wire:loading.attr="disabled" icon="heroicon-o-clipboard-document-check">Conferir envio</x-filament::button>
                    </div>
                </form>
            </div>
        </x-filament::section>
    @elseif($unavailable || $active || !$canRead)
        <x-filament::section compact heading="Enviar ao cliente" icon="heroicon-o-paper-airplane">
            <p class="text-sm">{{ $unavailable ?? 'Somente a revisão vigente, válida e aguardando aprovação pode ser enviada.' }}</p>
            @if($active)<div class="mt-3">{{ $this->revokeLinkAction }}</div>@endif
        </x-filament::section>
    @endif
    @if($canRead)
        @include('filament.proposals.history', ['inline' => true])
    @endif
    <x-filament-actions::modals />
    @include('filament.components.discard-changes')
</div>
