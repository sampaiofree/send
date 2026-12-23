<x-filament-panels::page>
    <x-filament::section compact icon="heroicon-o-document-check">
        <x-slot name="heading">{{ $revision->certificate->number?->display_number ?? $revision->template?->name ?? ($revision->certificate->document_kind === 'report' ? 'Laudo importado' : 'Certificado importado') }}</x-slot>
        <x-slot name="afterHeader"><x-filament::badge :color="\App\Enums\CertificateStatus::from($revision->status)->color()">{{ $revision->statusLabel() }} · Revisão {{ str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT) }}</x-filament::badge>
            @if($revision->id === $currentPublishedId)
                <x-filament::badge color="success">Vigente</x-filament::badge>
            @elseif($currentPublishedId)
                <x-filament::badge color="gray">Em consulta · Outra revisão vigente</x-filament::badge>
            @endif
        </x-slot>
        <div class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div><p class="text-gray-500 dark:text-gray-400">Cliente</p><p class="font-medium">{{ $revision->customer_snapshot['legal_name'] }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Equipamento</p><p class="font-medium">{{ implode(' · ', array_filter([$revision->asset_snapshot['internal_code'] ?? null, $revision->asset_snapshot['tag'] ?? null, $revision->asset_snapshot['name'] ?? null], fn ($value) => filled($value))) ?: 'Sem equipamento' }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Serviço</p><p class="font-medium">{{ $revision->service_snapshot['name'] }}</p></div>
            <div><p class="text-gray-500 dark:text-gray-400">Data de execução do serviço</p><p class="font-medium">{{ $revision->performed_on->format('d/m/Y') }}</p></div>
            @if(! empty($revision->asset_snapshot['id']) && ($revision->generation_mode === 'imported' || \App\Services\Certificates\PressureGaugeTemplate::supportsLocation($revision->template)))
                <div><p class="text-gray-500 dark:text-gray-400">{{ ($revision->asset_snapshot['installation']['type'] ?? null) === 'vessel' ? 'Navio' : 'Unidade' }}</p><p class="font-medium">{{ $revision->asset_snapshot['installation']['name'] ?? '-----' }}</p></div>
                <div><p class="text-gray-500 dark:text-gray-400">Setor e local do equipamento</p><p class="font-medium">{{ implode(' – ', array_filter([$revision->asset_snapshot['sector']['name'] ?? null, $revision->asset_snapshot['location_detail'] ?? null])) ?: '-----' }}</p></div>
            @endif
        </div>
        <div class="mt-4 flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
            <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 size-5 shrink-0"/>
            <span>O fluxo técnico permanece restrito à homologação.</span>
        </div>
    </x-filament::section>
    @if($cancellationEvent)
        <x-filament::section compact heading="Cancelamento da revisão">
            <div class="text-sm space-y-2">
                <p class="text-gray-500 dark:text-gray-400">{{ $cancellationEvent->actor->user->name }} · {{ $cancellationEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p>
                <p class="whitespace-pre-wrap break-words">{{ $cancellationEvent->reason }}</p>
            </div>
        </x-filament::section>
    @endif
    @if($returnEvent)
        <x-filament::section compact heading="Correções solicitadas" icon="heroicon-o-arrow-uturn-left" icon-color="warning">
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
        <section aria-labelledby="certificate-pending" class="rounded-xl border border-warning-300 bg-warning-50 p-4 text-sm text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-200">
            <h2 id="certificate-pending" class="flex items-center gap-2 font-semibold">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5 shrink-0"/>
                Pendências do certificado salvo ({{ count($issues) }})
            </h2>
            <p class="mt-2 wrap-anywhere">{{ head($issues) }}</p>
            @if(count($issues) > 1)
                <details class="mt-1">
                    <summary class="cursor-pointer py-2 font-medium">Ver demais pendências ({{ count($issues) - 1 }})</summary>
                    <ul class="list-disc space-y-1 ps-5">
                        @foreach(array_slice($issues, 1) as $issue)<li class="wrap-anywhere">{{ $issue }}</li>@endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif
    @if($revisions->count() > 1)
        <x-filament::section heading="Revisões do documento" icon="heroicon-o-clock" collapsible collapsed>
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach($revisions as $version)
                    <div class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                        <div>
                            <div class="flex flex-wrap items-center gap-2"><p class="font-medium">Revisão {{ str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) }}</p>
                                <x-filament::badge :color="\App\Enums\CertificateStatus::from($version->status)->color()">{{ $version->statusLabel() }}</x-filament::badge>
                                @if($version->id === $currentPublishedId)<x-filament::badge color="success">Vigente</x-filament::badge>@endif
                                @if($version->id === $revision->id)<x-filament::badge color="primary">Em consulta</x-filament::badge>@endif
                            </div>
                            @if($version->change_reason)<p class="mt-1 text-gray-500 dark:text-gray-400">{{ $version->change_reason }}</p>@endif
                        </div>
                        @if($version->id !== $revision->id)<x-filament::link :href="\App\Filament\Resources\CertificateResource::getUrl('revision', ['record' => $this->record, 'revision' => $version->revision_no, 'origem' => $this->caseTab])">Consultar revisão</x-filament::link>@endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
    @if($revision->generation_mode === 'imported')
        <x-filament::section heading="PDF externo">
            <div class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Identificação</p>
                    <p class="font-medium">{{ $revision->certificate->number?->display_number ?? 'A preparar' }} · Revisão {{ str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT) }}</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Arquivo original</p>
                    @if($revision->sourcePdf)
                        <x-filament::link :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $revision->sourcePdf->identifier])">Baixar original preservado</x-filament::link>
                        <p class="mt-1 {{ $revision->import_status === 'ready' ? 'text-success-600 dark:text-success-300' : 'text-warning-600 dark:text-warning-300' }}">{{ $revision->import_status === 'ready' ? 'PDF importado e identidade informada' : 'Aguardando tratamento ou conferência' }}</p>
                    @else
                        <p>Aguardando importação</p>
                    @endif
                </div>
            </div>
            @if($revision->status === 'draft')
                <ol class="mt-4 list-decimal space-y-1 border-t border-gray-200 ps-5 pt-3 text-sm text-gray-700 dark:border-white/10 dark:text-gray-200">
                    <li>Se o QR Code desta revisão ainda não estiver disponível, use <strong>Preparar número e QR Code</strong>.</li>
                    <li>Use <strong>Baixar QR Code</strong> e insira a imagem no PDF externo. Não altere arquivos já assinados.</li>
                    <li>Confira o número e a revisão no arquivo e use <strong>Importar PDF</strong>.</li>
                </ol>
            @endif
        </x-filament::section>
    @endif
    @if($missingIdentification)
        <div role="status" class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">O PDF anterior precisa de número e QR Code. Reabra o rascunho para nova conferência e aprovação.</div>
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
    @if(in_array($revision->status, ['published', 'superseded', 'cancelled'], true))
        <x-filament::section heading="Publicação">
            <div class="grid gap-3 text-sm sm:grid-cols-2">
                <div><p class="text-gray-500 dark:text-gray-400">Publicado em</p><p class="font-medium">{{ $revision->published_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                <div><p class="text-gray-500 dark:text-gray-400">PDF final</p><p class="font-medium">Integridade registrada · SHA-256</p></div>
            </div>
        </x-filament::section>
    @endif
    @if($revision->checkedEvent || $revision->approvedEvent)
        <x-filament::section heading="Conferência e aprovação" icon="heroicon-o-check-badge">
            <div class="grid gap-4 text-sm sm:grid-cols-2">
                @if($revision->checkedEvent)
                    <div><p class="text-gray-500 dark:text-gray-400">Conferido por</p><p class="font-medium">{{ $revision->checkedEvent->actor->user->name }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $revision->checkedEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                @endif
                @if($revision->approvedEvent)
                    <div><p class="text-gray-500 dark:text-gray-400">Aprovado por</p><p class="font-medium">{{ $revision->approvedEvent->actor->user->name }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $revision->approvedEvent->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</p></div>
                @endif
            </div>
        </x-filament::section>
    @endif
    <form novalidate wire:submit="save" class="send-certificate-form space-y-6">
        {{ $this->form }}
        <div class="send-form-actions flex flex-wrap gap-3">
            @if($this->canEditRevision())
                <x-filament::button type="submit" wire:target="save">Salvar rascunho</x-filament::button>
            @endif
            <x-filament::button tag="a" color="gray" :href="$caseUrl ?? \App\Filament\Resources\CertificateResource::getUrl('index')">{{ $caseUrl ? 'Voltar ao atendimento' : 'Voltar aos certificados' }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
