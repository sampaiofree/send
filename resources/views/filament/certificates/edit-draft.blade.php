<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ $revision->certificate->number?->display_number ?? $revision->template->name }}</x-slot>
        <x-slot name="afterHeader"><x-filament::badge :color="\App\Enums\CertificateStatus::from($revision->status)->color()">{{ $revision->statusLabel() }} · Rev. {{ str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT) }}</x-filament::badge></x-slot>
        <div class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div><p class="text-gray-500 dark:text-gray-400">Cliente</p><p class="font-medium">{{ $revision->customer_snapshot['legal_name'] }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Equipamento</p><p class="font-medium">{{ $revision->asset_snapshot['tag'] ?? $revision->asset_snapshot['internal_code'] }} · {{ $revision->asset_snapshot['name'] ?? 'Manômetro' }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Serviço</p><p class="font-medium">{{ $revision->service_snapshot['name'] }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Data real</p><p class="font-medium">{{ $revision->performed_on->format('d/m/Y') }}</p></div>
        </div>
        <div class="mt-4 flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
            <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 size-5 shrink-0"/>
            <span>Modelo de demonstração. O fluxo técnico permanece restrito à homologação.</span>
        </div>
    </x-filament::section>
    @if($missingIdentification)
        <div role="status" class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">O candidato anterior precisa de numeração e QR. Reabra o rascunho para nova conferência e aprovação.</div>
    @endif
    @if($revision->status === 'approved' && $publication)
        <div @if($publication->status === 'queued') wire:poll.3s @endif role="status" class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm dark:border-white/10 dark:bg-white/5">
            @if($publication->status === 'failed')
                <p class="font-medium text-danger-600 dark:text-danger-400">Publicação pendente de nova tentativa</p>
                <p class="mt-1">{{ $publication->failure_message }}</p>
            @elseif($publication->isProcessing())
                <p class="flex items-center gap-2"><x-filament::loading-indicator class="size-4"/> Publicação solicitada. Aguarde a verificação do PDF.</p>
            @else
                <p class="font-medium text-warning-700 dark:text-warning-300">Publicação ainda sem confirmação</p>
                <p class="mt-1">O processamento pode ter sido interrompido. Tente publicar novamente.</p>
            @endif
        </div>
    @endif
    @if($revision->status === 'published')
        <x-filament::section heading="Publicação de demonstração">
            <div class="grid gap-3 text-sm sm:grid-cols-2">
                <div><p class="text-gray-500 dark:text-gray-400">Publicado em</p><p class="font-medium">{{ $revision->published_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                <div><p class="text-gray-500 dark:text-gray-400">PDF final</p><p class="font-medium">Integridade registrada · SHA-256</p></div>
            </div>
        </x-filament::section>
    @endif
    @if($revision->checkedEvent || $revision->approvedEvent)
        <x-filament::section heading="Conferência e aprovação">
            <div class="grid gap-4 text-sm sm:grid-cols-2">
                @if($revision->checkedEvent)
                    <div><p class="text-gray-500 dark:text-gray-400">Conferido por</p><p class="font-medium">{{ $revision->checkedEvent->actor->user->name }}</p>
                        <p class="text-xs text-gray-500">{{ $revision->checkedEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                @endif
                @if($revision->approvedEvent)
                    <div><p class="text-gray-500 dark:text-gray-400">Aprovado por</p><p class="font-medium">{{ $revision->approvedEvent->actor->user->name }}</p>
                        <p class="text-xs text-gray-500">{{ $revision->approvedEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                @endif
            </div>
        </x-filament::section>
    @endif
    @if($returnEvent)
        <x-filament::section heading="Correções solicitadas">
            <div class="space-y-2 text-sm">
                <p class="text-gray-500 dark:text-gray-400">{{ $returnEvent->actor->user->name }} · {{ $returnEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p>
                <p class="whitespace-pre-wrap break-words">{{ $returnEvent->reason }}</p>
            </div>
        </x-filament::section>
    @endif
    @if($missingAuthorization)
        <div role="status" class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">A aprovação exige autorização técnica vigente para este serviço e classificação.</div>
    @endif
    @if($issues !== [])
        <x-filament::section :heading="'Pendências do certificado salvo ('.count($issues).')'" collapsible collapsed icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <ul class="list-disc space-y-1 pl-5 text-sm">
                @foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach
            </ul>
        </x-filament::section>
    @endif
    <form novalidate wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            @can('update', $this->record)
                <x-filament::button type="submit" wire:target="save">Salvar rascunho</x-filament::button>
            @endcan
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\CertificateResource::getUrl('index')">Voltar aos certificados</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
