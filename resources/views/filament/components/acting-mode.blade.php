@php $context = app(\App\Services\Tenancy\TenantContext::class); @endphp
@if ($context->isOwner() && filament()->getTenant()?->is($context->tenant()))
    @php
        $profiles = \App\Models\Role::where('active', true)->orderBy('name')->pluck('name', 'id');
        $active = $context->actingRoleId();
        $label = $active === null ? 'Acesso total' : (isset($profiles[$active]) ? 'Atuando como '.$profiles[$active] : 'Perfil indisponível');
    @endphp
    <form id="acting-mode" method="post" action="{{ route('acting.switch', ['tenant' => $context->tenant()->slug]) }}">
        @csrf
        <input type="hidden" name="stamp" value="{{ $context->modeStamp() }}">
        <input type="hidden" name="return_to" value="{{ parse_url(\Livewire\Livewire::originalUrl(), PHP_URL_PATH) }}">
        <x-filament::dropdown placement="bottom-end" width="xs" max-height="60vh" teleport shift>
            <x-slot name="trigger">
                <x-filament::button outlined size="sm" :color="$active === null ? 'primary' : 'warning'"
                    icon="heroicon-m-chevron-down" icon-position="after" :aria-label="$label" :title="$label">
                    <span class="block max-w-[38vw] truncate sm:max-w-52">
                        @if ($active && isset($profiles[$active]))
                            <span class="block text-xs leading-4 sm:inline sm:text-sm">Atuando como</span> {{ $profiles[$active] }}
                        @else
                            {{ $label }}
                        @endif
                    </span>
                </x-filament::button>
            </x-slot>
            <x-filament::dropdown.list>
                <x-filament::dropdown.list.item type="submit" form="acting-mode" name="mode" value="full"
                    :icon="$active === null ? 'heroicon-m-check' : 'heroicon-o-key'">Acesso total</x-filament::dropdown.list.item>
                @foreach ($profiles as $id => $name)
                    <x-filament::dropdown.list.item type="submit" form="acting-mode" name="mode" :value="$id"
                        :icon="$active === $id ? 'heroicon-m-check' : 'heroicon-o-user-group'">
                        <span class="block wrap-anywhere">{{ $name }}</span>
                    </x-filament::dropdown.list.item>
                @endforeach
            </x-filament::dropdown.list>
        </x-filament::dropdown>
    </form>
@endif
