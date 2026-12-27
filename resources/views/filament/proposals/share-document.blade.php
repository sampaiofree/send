<div @class(['text-sm', 'delivery-link' => $inline ?? false, 'space-y-3' => !($inline ?? false)]) data-share-document x-data="{ url: '', copied: false, loading: false }">
    <div @class(['space-y-3' => !($inline ?? false)])>
        @if($inline ?? false)
            <h3><x-filament::icon icon="heroicon-o-link" />Link público</h3>
        @else
            <p class="font-semibold">{{ $revision->snapshot['number'] }} · Revisão {{ $revision->displayNumber() }} · {{ \App\Services\Proposals\ProposalMessage::company($revision->snapshot['customer']) }}</p>
            <p>{{ $revision->statusLabel() }} · Válida até {{ $revision->valid_until->format('d/m/Y') }}</p>
        @endif
        <p @class(['rounded-lg bg-warning-50 px-3 py-2 dark:bg-warning-500/10' => !($inline ?? false), 'text-warning-900 dark:text-warning-200'])>Qualquer pessoa com este link pode consultar ou baixar o PDF até o vencimento. O link pode ser encaminhado. Abrir o documento não registra aceite.</p>
        @unless($active)
            <p class="text-gray-600 dark:text-gray-300">Ao copiar ou confirmar o envio, você criará um novo link para esta revisão.</p>
        @endunless
    </div>
    @if($prior)
        <p class="delivery-retry rounded-lg bg-amber-50 p-3 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Reenvio individual · {{ $prior->status->label() }}. O envio anterior {{ $prior->customized ? 'foi personalizado' : 'usou o modelo da empresa' }}. Confira o modelo atual e o destino para evitar duplicidade.
            @if($this->composition['changed'] ?? false) O cadastro mudou. Selecione o destino atualizado. @endif
        </p>
    @endif
    <div class="delivery-link-actions flex flex-wrap items-center gap-3">
        @unless($inline ?? false)
        <x-filament::link :href="route('proposals.document', ['tenant'=>filament()->getTenant()->slug,'proposal'=>$revision->proposal_id,'revision'=>$revision->id])" target="_blank" icon="heroicon-o-document-text">Visualizar PDF</x-filament::link>
        @endunless
        <x-filament::button color="gray" size="sm" icon="heroicon-o-clipboard" x-bind:disabled="loading" x-on:click="
            loading = true; url = ''; copied = false;
            try {
                const link = await $wire.copyProposalLink();
                if (link) {
                    try { await navigator.clipboard.writeText(link); copied = true }
                    catch { url = link; $nextTick(() => $refs.url.select()) }
                }
            } finally { loading = false }
        ">Copiar link público</x-filament::button>
        @if($active)
            <x-filament::dropdown placement="bottom-end">
                <x-slot name="trigger"><x-filament::icon-button label="Outras ações do link" icon="heroicon-m-ellipsis-vertical" color="gray" /></x-slot>
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item color="danger" wire:click="mountAction('revokeLink')" x-on:click="url = ''; copied = false">Revogar link</x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @endif
    </div>
    <p x-show="loading" x-cloak role="status">Preparando link…</p>
    <p x-show="copied" x-cloak role="status" class="text-success-700 dark:text-success-300">Link copiado.</p>
    <label x-show="url" x-cloak>Selecione e copie o link
        <input x-ref="url" readonly x-bind:value="url" class="w-full rounded-lg border p-2" x-on:focus="$el.select()">
    </label>
</div>
