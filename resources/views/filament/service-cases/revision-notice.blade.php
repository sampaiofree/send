<div class="space-y-3 text-sm">
    @if($delete ?? false)
        <p>O item será retirado da ficha e os totais serão atualizados.</p>
    @endif
    @if($proposal)
        <p>A alteração ficará pendente até a emissão de uma nova revisão da proposta. A versão emitida será preservada.</p>
    @endif
    @if($order)
        <p>{{ $proposal ? 'A mudança de escopo exige novo aceite do cliente e revisão da OS.' : 'O planejamento impresso exige uma nova revisão da OS.' }} A equipe continua seguindo a OS já liberada.</p>
    @endif
    @if($changes)
        <div class="max-h-56 overflow-y-auto text-left">
            <strong>Diferenças em relação à versão oficial</strong>
            @foreach($changes as [$label, $before, $after])
                <p class="mt-2 wrap-anywhere">{{ $label }} · {{ filled($before) ? $before : '—' }} → <strong>{{ filled($after) ? $after : '—' }}</strong></p>
            @endforeach
        </div>
    @endif
</div>
