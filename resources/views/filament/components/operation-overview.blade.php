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
        <p class="text-sm text-gray-600 dark:text-gray-300">Nenhuma atividade operacional disponível para o seu perfil. Utilize os módulos autorizados no menu.</p>
    </x-filament::section>
@else
    @if ($queues)
        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900" aria-labelledby="send-tasks">
            <h2 id="send-tasks" class="px-5 py-4 text-lg font-semibold tracking-tight">Pendências prioritárias</h2>
            @forelse ($pending as $row)
                @php
                    $single = $row['count'] === 1;
                    [$message, $action] = match ($row['key']) {
                        'returned' => [$single ? 'certificado devolvido para correção' : 'certificados devolvidos para correção', 'Corrigir'],
                        'pending_discrepancies' => ['OS com divergência pendente', 'Analisar'],
                        'my_approval' => [$single ? 'documento para aprovar' : 'documentos para aprovar', 'Ver aprovações'],
                        'to_check' => [$single ? 'documento para conferir' : 'documentos para conferir', 'Ver conferências'],
                        'approved' => [$single ? 'documento aprovado' : 'documentos aprovados', 'Ver aprovados'],
                        'awaiting_proposal' => [$single ? 'solicitação aguardando proposta' : 'solicitações aguardando proposta', 'Ver solicitações'],
                        'awaiting_approval' => [$single ? 'proposta aguardando aceite' : 'propostas aguardando aceite', 'Ver propostas'],
                        'not_started' => [$single ? 'certificado a elaborar' : 'certificados a elaborar', 'Ver certificados'],
                    };
                    [$icon, $color] = match ($row['key']) {
                        'returned' => ['heroicon-o-arrow-uturn-left', 'bg-danger-50 text-danger-700 dark:bg-danger-500/10 dark:text-danger-300'],
                        'pending_discrepancies' => ['heroicon-o-exclamation-triangle', 'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-300'],
                        default => [$row['icon'], 'bg-primary-50 text-primary-600 dark:bg-primary-800 dark:text-primary-300'],
                    };
                @endphp
                <a href="{{ $row['url'] }}" aria-label="{{ $row['count'] }} {{ $message }} · {{ $action }} · {{ $row['label'] }}" class="flex items-center gap-3 border-t border-gray-100 px-3 py-4 sm:px-5 hover:bg-gray-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-600 dark:border-white/10 dark:hover:bg-white/5 dark:focus-visible:outline-primary-300">
                    <span class="shrink-0 rounded-lg p-2.5 {{ $color }}"><x-filament::icon :icon="$icon" class="size-5" /></span>
                    <span class="min-w-0 grow text-sm sm:text-base"><strong class="tabular-nums">{{ $row['count'] }}</strong> {{ $message }}</span>
                    <span class="flex items-center gap-1 text-sm font-semibold text-primary-700 max-sm:max-w-28 dark:text-primary-300">{{ $action }} <x-filament::icon icon="heroicon-o-arrow-right" class="size-4 shrink-0" /></span>
                </a>
            @empty
                <p class="px-5 pb-4 text-sm text-gray-600 dark:text-gray-300">Nenhuma pendência em destaque. Abra as filas abaixo para consultar o trabalho em andamento.</p>
            @endforelse
            <details class="border-t border-gray-200 dark:border-white/10" wire:key="send-all-queues">
                <summary class="cursor-pointer px-5 py-3 text-sm font-medium text-primary-600 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-800">Ver todas as filas</summary>
                <div class="grid gap-x-6 px-5 pb-4 md:grid-cols-2">
                    @foreach ($queues as $row)
                        <a href="{{ $row['url'] }}" aria-label="{{ $row['group'] }} — {{ $row['label'] }} ({{ $row['count'] }})" class="flex min-h-11 items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm hover:underline dark:border-white/10">
                            <span><span class="text-gray-600 dark:text-gray-300">{{ $row['group'] }} · </span>{{ $row['label'] }}</span>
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
            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-3">
                @foreach ($cards as $card)
                    <a href="{{ $card['url'] }}" aria-label="{{ $card['label'] }} ({{ $card['count'] }})" class="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 rounded-xl border border-gray-200 bg-white p-4 hover:border-primary-400 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary-600 sm:grid-cols-[1fr_auto] dark:border-white/10 dark:bg-gray-900 dark:hover:bg-gray-800 dark:focus-visible:outline-primary-300">
                        <div class="contents text-primary-700 sm:col-span-2 sm:mb-3 sm:flex sm:justify-between dark:text-primary-300">
                            <x-filament::icon :icon="$card['icon']" class="size-6" />
                            <x-filament::icon icon="heroicon-o-arrow-up-right" class="col-start-3 row-start-1 size-4 text-gray-500 dark:text-gray-400" />
                        </div>
                        <strong class="col-start-2 row-start-1 text-xl font-semibold tabular-nums sm:col-span-2 sm:row-auto sm:text-3xl">{{ $card['count'] }}</strong>
                        <span class="col-start-2 text-sm text-gray-700 sm:col-span-2 dark:text-gray-200">{{ $card['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @if ($published)
        @php($recent = $published['segments']['recent_publications'])
        <div class="flex flex-wrap items-center justify-between gap-x-4 rounded-xl border border-gray-200 bg-white px-5 py-2 text-sm dark:border-white/10 dark:bg-gray-900">
            <a href="{{ $published['url'] }}" class="flex min-h-11 items-center gap-2 font-medium hover:underline">
                <x-filament::icon :icon="$published['icon']" class="size-5 shrink-0 text-success-700 dark:text-success-300" />
                {{ $published['label'] }} · {{ $published['count'] }}
            </a>
            <a href="{{ $recent['url'] }}" class="flex min-h-11 items-center gap-2 text-primary-600 hover:underline dark:text-primary-300">
                {{ $recent['label'] }} · {{ $recent['count'] }}
                <x-filament::icon icon="heroicon-o-chevron-right" class="size-4" />
            </a>
        </div>
    @endif
@endif
