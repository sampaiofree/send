@php
    $schema = \App\Services\Certificates\PressureGaugeTemplate::schema(true);
    $measurements = $technical['document']['technical'] ?? [];
@endphp
<div class="mt-3 space-y-3 text-sm wrap-anywhere">
    <dl class="grid gap-3 md:grid-cols-2">
        @foreach(\App\Actions\Executions\RecordExecutionItem::TECHNICAL_FIELDS as $field => $label)
            @if(filled($technical[$field] ?? null))
                <div><dt class="font-medium">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $technical[$field] }}</dd></div>
            @endif
        @endforeach
        @foreach($schema['fields'] as $field => $label)
            @if(filled($measurements[$field] ?? null))
                <div><dt class="font-medium">{{ $label }}</dt><dd>{{ $measurements[$field] }}</dd></div>
            @endif
        @endforeach
    </dl>
    @foreach(['standards' => 'Padrão', 'rows' => 'Ponto de medição'] as $group => $title)
        @foreach($measurements[$group] ?? [] as $row)
            <details>
                <summary class="cursor-pointer font-medium">{{ $title }} {{ $loop->iteration }}</summary>
                <dl class="grid gap-2 py-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($schema[$group] as $field => $label)
                        @if(filled($row[$field] ?? null))
                            <div><dt>{{ $label }}</dt><dd>{{ $row[$field] }}</dd></div>
                        @endif
                    @endforeach
                </dl>
            </details>
        @endforeach
    @endforeach
    @if(isset($technical['next_intervention']))
        <p class="font-medium">Próxima intervenção</p>
        @include('filament.assets.intervention-definition', ['definition' => $technical['next_intervention']])
    @endif
    @if(empty($technical))
        <p>Nenhum dado técnico registrado.</p>
    @endif
</div>
