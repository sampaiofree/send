<table class="portal-documents" role="table" aria-label="Certificados disponíveis">
    <thead role="rowgroup">
        <tr role="row">
            <th scope="col" role="columnheader" class="selection">
                <label title="Selecionar página atual" hidden>
                    <input type="checkbox" id="select-page" aria-label="Selecionar página atual">
                    <span class="field-label">Selecionar página atual</span>
                </label>
            </th>
            <th scope="col" role="columnheader" class="certificate">Certificado</th>
            <th scope="col" role="columnheader">Equipamento</th>
            <th scope="col" role="columnheader" class="service">Serviço</th>
            <th scope="col" role="columnheader" class="issued">Emissão</th>
            <th scope="col" role="columnheader" class="actions">Arquivo</th>
        </tr>
    </thead>
    <tbody role="rowgroup">
        @foreach($documents as $document)
            @php
                $routeParams = ['tenant' => $company->slug, 'revision' => $document->id];
                $preview = route('portal.certificate-detail', $routeParams);
                $revision = filled($document->original_revision)
                    ? $document->original_revision
                    : str_pad((string) $document->revision_no, 2, '0', STR_PAD_LEFT);
                $order = trim((string) $document->work_order_number);
                $equipment = array_filter([$document->asset_code, $document->asset_name], 'filled');
                $identifiers = array_filter([
                    filled($document->tag) ? 'TAG '.$document->tag : null,
                    filled($document->serial_number) ? 'Série '.$document->serial_number : null,
                ]);
            @endphp
            <tr role="row">
                <td role="cell" class="selection">
                    <label>
                        <input type="checkbox" form="batch-form" name="revisions[]" value="{{ $document->id }}"
                               aria-label="Selecionar {{ $document->number }}">
                    </label>
                </td>
                <th role="rowheader" scope="row" class="certificate">
                    <a href="{{ $preview }}" target="_blank" rel="noopener" aria-label="{{ $document->number }} — visualizar PDF em nova aba">
                        {{ $document->number }}
                    </a>
                    <span class="metadata">
                        Rev. {{ $revision }}
                        @if(filled($order))
                            · {{ str_starts_with($order, 'OS') ? $order : 'OS '.$order }}
                        @endif
                    </span>
                </th>
                <td role="cell" class="equipment">
                    <span class="field-label" aria-hidden="true">Equipamento</span>
                    @if($equipment)
                        <span class="font-medium">{{ implode(' · ', $equipment) }}</span>
                    @elseif(!$identifiers)
                        <span>Não informado</span>
                    @endif
                    @if($identifiers)
                        <span @class(['metadata' => count($equipment) > 0])>{{ implode(' · ', $identifiers) }}</span>
                    @endif
                </td>
                <td role="cell" class="service">
                    <span class="field-label" aria-hidden="true">Serviço</span>
                    <span>{{ filled($document->service_name) ? $document->service_name : 'Não informado' }}</span>
                </td>
                <td role="cell" class="issued">
                    <span class="field-label" aria-hidden="true">Emissão</span>
                    @if(filled($document->issue_date))
                        <time datetime="{{ $document->issue_date }}">{{ \Illuminate\Support\Carbon::parse($document->issue_date)->format('d/m/Y') }}</time>
                    @else
                        —
                    @endif
                </td>
                <td role="cell" class="actions">
                    <div>
                        <a href="{{ $preview }}" target="_blank" rel="noopener" aria-label="Visualizar PDF {{ $document->number }} em nova aba">
                            <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="size-4 shrink-0"/>
                            Visualizar
                        </a>
                        <a href="{{ route('portal.download', $routeParams) }}" aria-label="Baixar PDF {{ $document->number }}" class="download">
                            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4 shrink-0"/>
                            Baixar PDF
                        </a>
                    </div>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
