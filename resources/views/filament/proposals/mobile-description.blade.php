<span>Revisão {{ $revision->displayNumber() }} @unless($cancelled) · {{ $current === $revision->id ? 'Vigente' : ($revision->status === 'draft' ? 'Em elaboração' : 'Em consulta') }} @endunless</span>
<div class="md:hidden">
    <div>{{ $number ?? ($cancelled ? 'Sem emissão' : 'Rascunho') }} @if($revision->valid_until) · Validade {{ $revision->valid_until->format('d/m/Y') }} @endif</div>
    <div class="font-semibold">{{ $total }}</div>
</div>
