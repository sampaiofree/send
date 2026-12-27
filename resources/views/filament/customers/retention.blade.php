@use('App\Filament\Resources\CustomerResource')
@php
    $tag = $demo ? 'div' : 'a';
    $number = static fn (int $value) => number_format($value, 0, ',', '.');
@endphp
<x-filament-panels::page>
    @if ($demo)
        @include('filament.components.demonstration')
    @endif
    <div class="customer-retention" wire:key="retention-{{ $demo ? 'demo' : 'live' }}">
        <x-filament::section aria-labelledby="retention-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="retention-heading" class="text-lg font-semibold tracking-tight">Tempo desde o último serviço</h2>
                @if ($counts['served'])
                    <p class="retention-summary">
                        <strong>{{ $number($inactive) }}</strong> sem serviço há 6 meses ou mais
                    </p>
                @endif
            </div>
            @if (! $counts['total'])
                <p class="retention-hint">Nenhum cliente cadastrado nesta empresa.</p>
            @elseif (! $counts['served'])
                <p class="retention-hint">Ainda não há serviços realizados para calcular os percentuais.</p>
            @elseif (! $demo)
                <p class="retention-hint">Selecione uma faixa para consultar os clientes e planejar o próximo contato.</p>
            @endif
            <div class="my-4 grid gap-2.5">
                @foreach ($bands as $key => $label)
                    @php($share = $counts['served'] ? 100 * $counts[$key] / $counts['served'] : null)
                    <{{ $tag }} class="retention-band" data-segment="{{ $key }}" @unless($demo) href="{{ $urls[$key] }}" @endunless>
                        <span class="font-semibold">{{ $label }}</span>
                        <span class="retention-track" aria-hidden="true">
                            <span style="width: {{ $share ?? 0 }}%"></span>
                        </span>
                        <strong>
                            {{ $number($counts[$key]) }}
                            <span class="sr-only">{{ $counts[$key] === 1 ? 'cliente' : 'clientes' }}</span>
                        </strong>
                        <span class="retention-share">
                            {{ $share === null ? '—' : number_format($share, 1, ',', '.').'%' }}
                            <span class="sr-only">dos clientes atendidos</span>
                        </span>
                        @unless ($demo)
                            <x-filament::icon icon="heroicon-m-chevron-right" class="size-5" aria-hidden="true" />
                        @endunless
                    </{{ $tag }}>
                @endforeach
            </div>
            <p class="retention-hint">
                Cada cliente aparece em no máximo uma faixa. Os percentuais consideram todos os clientes atendidos,
                inclusive nos últimos 6 meses. Certificados importados ficam fora do cálculo.
            </p>
        </x-filament::section>

        <section aria-labelledby="retention-relationship">
            <h2 id="retention-relationship" class="text-lg font-semibold tracking-tight">Relacionamento</h2>
            <p class="retention-hint">Um cliente já atendido pode ter um novo pedido em andamento.</p>
            <div class="retention-cards">
                @foreach ($cards as $key => [$icon, $description])
                    <{{ $tag }} class="retention-card" data-segment="{{ $key }}" @unless($demo) href="{{ $urls[$key] }}" @endunless>
                        <x-filament::icon :icon="$icon" class="size-5" aria-hidden="true" />
                        <span class="font-semibold">{{ $key === 'total' ? 'Clientes cadastrados' : CustomerResource::SEGMENTS[$key] }}</span>
                        <strong>{{ $number($counts[$key]) }}</strong>
                        <span class="retention-description">{{ $description }}</span>
                        @unless ($demo)
                            <x-filament::icon icon="heroicon-m-chevron-right" class="size-4" aria-hidden="true" />
                        @endunless
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>
    </div>
</x-filament-panels::page>
