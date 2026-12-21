<span>Revisão {{ $revision->displayNumber() }} · {{ $current === $revision->id ? 'Vigente' : ($revision->status === 'draft' ? 'Em elaboração' : 'Em consulta') }}</span>
<div class="md:hidden">
    <div>{{ $number ?? 'Rascunho' }} @if($revision->valid_until) · Validade {{ $revision->valid_until->format('d/m/Y') }} @endif</div>
    <div class="font-semibold">{{ $total }}</div>
</div>
