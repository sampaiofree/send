<x-filament-panels::page>
    <div class="space-y-2">
        <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Olá, {{ filament()->auth()->user()->name }}.</h2>
        <p class="text-sm text-gray-600 dark:text-gray-400">Consulte as atividades disponíveis conforme suas permissões.</p>
    </div>
    @php($indicators = $this->indicators())
    @if($indicators !== [])
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5 xl:gap-3">
            @foreach($indicators as $indicator)
                <div class="relative rounded-xl border border-gray-200 bg-white p-5 shadow-sm hover:border-primary-400 xl:px-3 2xl:px-4 dark:border-gray-700 dark:bg-gray-900">
                    <a href="{{ $indicator['url'] }}" aria-label="{{ $indicator['label'] }} ({{ $indicator['count'] }})"
                       class="group block after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-primary-600">
                        <div class="flex items-center justify-between gap-3">
                            <x-filament::icon :icon="$indicator['icon']" class="size-6 text-primary-600 dark:text-primary-400"/>
                            <x-filament::icon icon="heroicon-o-arrow-right" class="size-4 text-gray-400 group-hover:text-primary-600"/>
                        </div>
                        <p class="mt-4 text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $indicator['count'] }}</p>
                        <p class="mt-1 text-sm font-medium text-gray-600 xl:min-h-10 min-[90rem]:min-h-0 dark:text-gray-300">{{ $indicator['label'] }}</p>
                    </a>
                    @if(isset($indicator['segments']))
                        <div class="mt-3 border-t border-gray-100 pt-2 dark:border-gray-700">
                            @foreach($indicator['segments'] as $segment)
                                @php($priority = ($segment['priority'] ?? false) && $segment['count'])
                                <a href="{{ $segment['url'] }}"
                                   aria-label="{{ $indicator['label'] }} — {{ $segment['label'] }} ({{ $segment['count'] }})"
                                   @class([
                                       'relative z-10 -mx-2 flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm focus-visible:outline-2 focus-visible:outline-primary-600 sm:min-h-9 xl:min-h-8 xl:gap-1 xl:py-1 xl:text-xs 2xl:gap-1.5 2xl:text-sm',
                                       'font-medium text-danger-700 hover:bg-danger-50 dark:text-danger-400 dark:hover:bg-danger-950' => $priority,
                                       'text-gray-600 hover:bg-primary-50 hover:text-primary-700 dark:text-gray-300 dark:hover:bg-gray-800' => ! $priority,
                                   ])>
                                    @if($segment['subset'] ?? false)
                                        <x-filament::icon icon="heroicon-m-arrow-turn-down-right" class="size-4 shrink-0 text-gray-400"/>
                                    @endif
                                    <span class="min-w-4 font-semibold tabular-nums">{{ $segment['count'] }}</span>
                                    <span>{{ $segment['label'] }}</span>
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="ms-auto size-4 shrink-0 opacity-60"/>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <x-filament::section><p class="text-sm text-gray-600 dark:text-gray-400">Nenhuma atividade operacional disponível para o seu perfil. Utilize os módulos autorizados no menu.</p></x-filament::section>
    @endif
</x-filament-panels::page>
