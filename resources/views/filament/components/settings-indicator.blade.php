@if ($key === 'group')
    <x-filament::icon icon="heroicon-o-cog-6-tooth" :size="\Filament\Support\Enums\IconSize::Large" />
@else
    {{ $label }}
@endif
<span
    wire:replace.self
    role="img"
    aria-label="{{ $notice['message'] }}"
    data-settings-notice="{{ $key }}"
    data-level="{{ $notice['level'] }}"
    x-tooltip="
        @if ($key === 'group')
            ! $store.sidebar.isOpen || ! $store.sidebar.groupIsCollapsed(label) ? false :
        @endif
        {
            content: $el.getAttribute('aria-label'),
            theme: $store.theme,
            triggerTarget: $el.closest('a, .fi-sidebar-group-btn'),
            trigger: 'mouseenter focusin',
            placement: $store.sidebar.isMobile ? 'top' : 'right',
            maxWidth: $store.sidebar.isMobile ? 260 : 320,
            touch: false,
        }
    "
>
    <x-filament::icon :icon="match ($notice['level']) {
        'danger' => 'heroicon-m-x-circle',
        'warning' => 'heroicon-m-exclamation-triangle',
        default => 'heroicon-m-information-circle',
    }" :size="\Filament\Support\Enums\IconSize::Medium" />
</span>
