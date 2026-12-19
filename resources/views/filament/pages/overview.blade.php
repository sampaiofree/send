<x-filament-panels::page>
    <div class="space-y-2">
        <h2 class="text-xl font-semibold text-gray-950 dark:text-white">Olá, {{ filament()->auth()->user()->name }}.</h2>
        <p class="text-sm text-gray-600 dark:text-gray-400">Consulte as atividades disponíveis conforme suas permissões.</p>
    </div>
    @php($indicators = $this->indicators())
    @if($indicators !== [])
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach($indicators as $indicator)
                <a href="{{ $indicator['url'] }}" class="group block rounded-xl border border-gray-200 bg-white p-5 shadow-sm hover:border-primary-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center justify-between gap-3"><x-filament::icon :icon="$indicator['icon']" class="size-6 text-primary-600 dark:text-primary-400"/><x-filament::icon icon="heroicon-o-arrow-right" class="size-4 text-gray-400 group-hover:text-primary-600"/></div>
                    <p class="mt-4 text-3xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $indicator['count'] }}</p>
                    <p class="mt-1 text-sm font-medium text-gray-600 dark:text-gray-300">{{ $indicator['label'] }}</p>
                </a>
            @endforeach
        </div>
    @else
        <x-filament::section><p class="text-sm text-gray-600 dark:text-gray-400">Nenhuma atividade operacional disponível para o seu perfil. Utilize os módulos autorizados no menu.</p></x-filament::section>
    @endif
    @php($shortcuts = $this->shortcuts())
    @if($shortcuts !== [])
        <x-filament::section heading="Atalhos">
            <div class="flex flex-wrap gap-3">
                @foreach($shortcuts as $shortcut)<x-filament::button tag="a" :href="$shortcut['url']" color="gray" icon="heroicon-o-arrow-up-right" icon-position="after">{{ $shortcut['label'] }}</x-filament::button>@endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
