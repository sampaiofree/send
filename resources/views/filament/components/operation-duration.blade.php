<span class="metric-value">{{ $duration ?? 'Sem histórico' }}</span>
<span class="metric-value-short" aria-hidden="true" title="{{ $duration ?? 'Sem histórico' }}">
    {{ $duration === null ? '—' : strtr($duration, ['Menos de 1 min' => '<1min', ' dias' => 'd', ' dia' => 'd', ' e ' => ' ', 'min' => 'm']) }}
</span>
