@php
    $p = $delivery->payload;
    $r = $delivery->batch->document->revision;
    $timezone = app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone;
@endphp
<div class="min-w-0 space-y-4 text-sm break-words">
    <p class="font-semibold">{{ \App\Services\Proposals\ProposalMessage::company($r->snapshot['customer']) }} · {{ $r->snapshot['number'] }} · Rev. {{ $r->displayNumber() }}</p>
    <p>{{ $delivery->batch->operator->user->name }} · {{ $delivery->created_at->timezone($timezone)->format('d/m/Y H:i:s') }}</p>
    <p>{{ $delivery->channel->label() }} · {{ $p['source'] }} · {{ $p['name'] }} · {{ $p['address'] }}</p>
    @if($p['cc']) <p>Para {{ $p['to'] }} · CC {{ implode(', ', $p['cc']) }}</p> @endif
    <p>Modelo v{{ $delivery->template_version }} · {{ $delivery->customized ? 'Texto personalizado' : 'Texto do modelo' }}</p>
    @if($delivery->resent_from)<p>Reenvio da solicitação #{{ $delivery->resent_from }}</p>@endif
    <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
        @if($p['subject'])<p class="mb-3 font-semibold">{{ $p['subject'] }}</p>@endif
        <p class="whitespace-pre-wrap">{{ $p['body'] }}</p>
    </div>
    <x-filament::badge class="w-fit" :color="$delivery->status->color()">{{ $delivery->status->label() }}</x-filament::badge>
    <p>{{ \App\Services\Proposals\DeliveryOutcome::guidance($delivery->reason) }}</p>
    @foreach($delivery->attempts as $attempt)
        <p>Tentativa {{ $attempt->sequence }} · {{ $attempt->created_at->timezone($timezone)->format('d/m/Y H:i:s') }} – {{ $attempt->finished_at?->timezone($timezone)->format('d/m/Y H:i:s') ?? 'Em andamento' }}</p>
    @endforeach
</div>
