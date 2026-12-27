@if ($certificate->origin === 'archive')
    <span class="block">Acervo importado · Revisão {{ $revision?->original_revision }}</span>
    <span class="block">Emissão em {{ $revision?->issue_date?->format('d/m/Y') }}</span>
@else
    <span class="block">
        @if (filled($revision?->service_snapshot['work_order_number'] ?? null))
            {{ $revision->service_snapshot['work_order_number'] }} ·
        @endif
        Revisão {{ str_pad((string) $revision?->revision_no, 2, '0', STR_PAD_LEFT) }}
    </span>
    @if ($published)
        <span class="block">Publicação em {{ $revision?->published_at?->timezone($timezone)->format('d/m/Y') }}</span>
    @elseif ($revision?->performed_on)
        <span class="block">Execução em {{ $revision->performed_on->format('d/m/Y') }}</span>
    @else
        <span class="block">Execução sem data</span>
    @endif
@endif
