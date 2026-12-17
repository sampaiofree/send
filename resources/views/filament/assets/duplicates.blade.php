<p>Confira os registros com TAG ou série coincidentes deste cliente.</p>
<ul class="mt-2 space-y-1">
    @foreach ($matches as $match)
        <li>
            <a class="font-medium underline" target="_blank" rel="noopener" href="{{ \App\Filament\Resources\AssetResource::getUrl('view', ['record' => $match]) }}">
                {{ $match->internal_code }} — {{ $match->name ?? 'Equipamento' }}
            </a>
            <span> · TAG: {{ $match->tag ?? '—' }} · Série: {{ $match->serial_number ?? '—' }}</span>
        </li>
    @endforeach
</ul>
