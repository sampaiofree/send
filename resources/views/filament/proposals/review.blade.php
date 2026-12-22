<div class="min-w-0 space-y-3 text-sm" tabindex="-1" x-on:proposal-reviewed.window="$nextTick(() => $el.focus())">
    @forelse ($rows as $row)
        @if ($loop->first)
            <p class="font-semibold">{{ count($rows) }} {{ count($rows) === 1 ? 'destino' : 'destinos' }} · Confira cada mensagem antes de enviar.</p>
        @endif
        @php $p = $row['payload']; @endphp
        <details class="rounded-lg bg-gray-50 p-4 break-words dark:bg-white/5" @if($loop->first) open @endif>
            <summary class="cursor-pointer font-medium">
                {{ $row['channel'] === 'smtp' ? 'E-mail' : 'WhatsApp' }} · {{ $p['name'] }} · {{ $p['address'] }}
                <span class="block text-xs text-gray-600 dark:text-gray-300">{{ $p['source'] }} {{ $p['kind']==='cc' ? ' · Cópia visível' : '' }}</span>
            </summary>
            @if($p['cc']) <p class="mt-2 text-amber-800 dark:text-amber-200">Para {{ $p['to'] }} · CC visível a todos {{ implode(', ', $p['cc']) }}</p> @endif
            @if($p['subject']) <p class="mt-3 font-semibold">{{ $p['subject'] }}</p> @endif
            <p class="mt-3 whitespace-pre-wrap">{{ $p['body'] }}</p>
        </details>
    @empty
        <p>Confira a prévia por destinatário antes de confirmar. Nenhuma mensagem será enviada nesta etapa.</p>
    @endforelse
</div>
