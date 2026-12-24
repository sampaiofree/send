<div data-case-delivery class="grid min-w-0 grid-cols-1 gap-5" x-data x-on:open-modal.window="if ($event.detail.id === 'discard-changes' && $store.sidebar.isOpenMobile) $store.sidebar.close()">
    @if($canSend)
        <x-filament::section compact heading="Enviar ao cliente" icon="heroicon-o-paper-airplane">
            <div class="grid min-w-0 grid-cols-1 gap-5">
                @include('filament.proposals.share-document', ['inline' => true])
                <form novalidate wire:submit="review" class="min-w-0 space-y-4 border-t border-gray-200 pt-4 dark:border-white/10">
                    <div class="space-y-1 text-sm">
                        <h3 class="font-semibold">Canais e destinatários</h3>
                        <p class="text-gray-600 dark:text-gray-400">{{ $editable ? 'Personalize a mensagem deste envio mantendo {link_proposta} no texto.' : 'A mensagem segue o modelo da empresa. Confira o texto por destinatário antes de enviar.' }}</p>
                    </div>
                    {{ $this->form }}
                    @error('delivery')<p role="alert" class="text-sm text-danger-600 dark:text-danger-300">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap items-center justify-end gap-3">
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
