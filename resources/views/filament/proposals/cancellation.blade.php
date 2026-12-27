@if($proposal->isCancelled())
    <x-filament::section compact heading="Dados do cancelamento" icon="heroicon-o-x-circle" data-proposal-cancellation>
        <dl class="case-client-data grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2">
            <div><dt>Cancelada por</dt><dd class="wrap-anywhere">{{ $proposal->cancelledBy->user->name }}</dd></div>
            <div><dt>Data e hora</dt><dd>{{ $proposal->cancelled_at->timezone(filament()->getTenant()->timezone)->format('d/m/Y H:i') }}</dd></div>
            <div class="col-span-full"><dt>Justificativa</dt><dd class="whitespace-pre-line wrap-anywhere">{{ $proposal->cancellation_reason }}</dd></div>
        </dl>
    </x-filament::section>
@endif
