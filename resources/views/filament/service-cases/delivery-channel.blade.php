@php
    [$name, $provider] = explode(' · ', $channel->label(), 2);
@endphp
<x-filament::icon :icon="$channel === \App\Enums\IntegrationChannel::Smtp ? 'heroicon-o-envelope' : 'heroicon-o-chat-bubble-left-right'" />
<span>
    <strong>{{ $name }}</strong>
    <span>{{ $provider }}</span>
</span>
