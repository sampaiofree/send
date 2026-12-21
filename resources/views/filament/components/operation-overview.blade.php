@php
    // Reuse the authorized segments. A subset such as discrepancies is never added to a total.
    $cards = [];
    $queues = [];
    $published = null;
    foreach ($indicators as $indicator) {
        if (isset($indicator['segments']['recent_publications'])) {
            $published = $indicator;
            continue;
        }
        $cards[] = $indicator;
        foreach ($indicator['segments'] as $key => $segment) {
            $queues[] = $segment + ['key' => $key, 'group' => $indicator['label'], 'icon' => $indicator['icon']];
        }
    }
    $priority = ['returned', 'pending_discrepancies', 'my_approval', 'to_check', 'approved'];
    if ($canConvert) {
        $priority[] = 'awaiting_proposal';
    }
    $priority[] = 'awaiting_approval';
    $priority[] = 'not_started';
    $pending = collect($queues)->filter(fn ($row) => $row['count'] > 0 && in_array($row['key'], $priority, true))
        ->sortBy(fn ($row) => array_search($row['key'], $priority, true))->take(3);
@endphp

@if ($indicators === [])
    <x-filament::section>
        <p class="text-sm text-gray-600">Nenhuma atividade operacional disponível para o seu perfil. Utilize os módulos autorizados no menu.</p>
    </x-filament::section>
@else
    @if ($queues)
        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white" aria-labelledby="send-tasks">
            <h2 id="send-tasks" class="px-5 py-4 text-lg font-semibold tracking-tight">Pendências</h2>
            @forelse ($pending as $row)
                @php
                    $single = $row['count'] === 1;
                    [$message, $action] = match ($row['key']) {
                        'returned' => [$single ? 'certificado devolvido para correção' : 'certificados devolvidos para correção', 'Corrigir'],
                        'pending_discrepancies' => ['OS com divergência pendente', 'Analisar'],
                        'my_approval' => [$single ? 'documento para aprovar' : 'documentos para aprovar', 'Conferir fila'],
                        'to_check' => [$single ? 'documento para conferir' : 'documentos para conferir', 'Conferir fila'],
                        'approved' => [$single ? 'documento aprovado' : 'documentos aprovados', 'Ver aprovados'],
                        'awaiting_proposal' => [$single ? 'solicitação aguardando proposta' : 'solicitações aguardando proposta', 'Ver solicitações'],
                        'awaiting_approval' => [$single ? 'proposta aguardando aceite' : 'propostas aguardando aceite', 'Ver propostas'],
                        'not_started' => [$single ? 'certificado a elaborar' : 'certificados a elaborar', 'Ver fila'],
                    };
                    [$icon, $color] = match ($row['key']) {
                        'returned' => ['heroicon-o-arrow-uturn-left', 'bg-danger-50 text-danger-700'],
                        'pending_discrepancies' => ['heroicon-o-exclamation-triangle', 'bg-warning-50 text-warning-700'],
                        default => [$row['icon'], 'bg-primary-50 text-primary-600'],
                    };
                @endphp
                <a href="{{ $row['url'] }}" aria-label="{{ $row['count'] }} {{ $message }} · {{ $action }} · {{ $row['label'] }}" class="flex items-center gap-3 border-t border-gray-100 px-3 py-4 sm:px-5 hover:bg-gray-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-600">
                    <span class="shrink-0 rounded-lg p-2.5 {{ $color }}"><x-filament::icon :icon="$icon" class="size-5" /></span>
                    <span class="min-w-0 grow text-sm sm:text-base"><strong class="tabular-nums">{{ $row['count'] }}</strong> {{ $message }}</span>
                    <span class="flex items-center gap-1 text-sm font-semibold text-primary-600">{{ $action }} <x-filament::icon icon="heroicon-o-arrow-right" class="size-4 shrink-0" /></span>
                </a>
            @empty
                <p class="px-5 pb-4 text-sm text-gray-600">Nenhuma pendência em destaque. Consulte as demais filas abaixo.</p>
            @endforelse
            <details class="border-t border-gray-200" wire:key="send-all-queues">
                <summary class="cursor-pointer px-5 py-3 text-sm font-medium text-primary-600 hover:bg-primary-50">Ver todas as filas</summary>
                <div class="grid gap-x-6 px-5 pb-4 md:grid-cols-2">
                    @foreach ($queues as $row)
                        <a href="{{ $row['url'] }}" aria-label="{{ $row['group'] }} — {{ $row['label'] }} ({{ $row['count'] }})" class="flex min-h-11 items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm hover:underline">
                            <span><span class="text-gray-600">{{ $row['group'] }} · </span>{{ $row['label'] }}</span>
                            <strong class="tabular-nums">{{ $row['count'] }}</strong>
                        </a>
                    @endforeach
                </div>
            </details>
        </section>
    @endif
    @if ($cards)
        <section aria-labelledby="send-summary">
            <h2 id="send-summary" class="mb-3 text-lg font-semibold tracking-tight">Resumo da operação</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($cards as $card)
                    <a href="{{ $card['url'] }}" aria-label="{{ $card['label'] }} ({{ $card['count'] }})" class="rounded-xl border border-gray-200 bg-white p-4 hover:border-primary-400 focus-visible:outline-2 focus-visible:outline-primary-600">
                        <div class="mb-3 flex justify-between text-primary-600">
                            <x-filament::icon :icon="$card['icon']" class="size-6" />
                            <x-filament::icon icon="heroicon-o-arrow-up-right" class="size-4 text-gray-500" />
                        </div>
                        <strong class="block text-3xl font-semibold tabular-nums">{{ $card['count'] }}</strong>
                        <span class="text-sm text-gray-700">{{ $card['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @if ($published)
        @php($recent = $published['segments']['recent_publications'])
        <div class="flex flex-wrap items-center justify-between gap-x-4 rounded-xl border border-gray-200 bg-white px-5 py-2 text-sm">
            <a href="{{ $published['url'] }}" class="flex min-h-11 items-center gap-2 font-medium hover:underline">
                <x-filament::icon :icon="$published['icon']" class="size-5 shrink-0 text-success-700" />
                {{ $published['label'] }} · {{ $published['count'] }}
            </a>
            <a href="{{ $recent['url'] }}" class="flex min-h-11 items-center gap-2 text-primary-600 hover:underline">
                {{ $recent['label'] }} · {{ $recent['count'] }}
                <x-filament::icon icon="heroicon-o-chevron-right" class="size-4" />
            </a>
        </div>
    @endif
@endif
