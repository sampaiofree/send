@php($notice = app(\App\Filament\Support\SettingsNotices::class)->forNavigation()[$key] ?? null)
@if ($notice)
    <x-filament::callout
        data-settings-callout="{{ $key }}"
        :data-level="$notice['level']"
        :color="$notice['level']"
        :icon="match ($notice['level']) {
            'danger' => 'heroicon-o-x-circle',
            'warning' => 'heroicon-o-exclamation-triangle',
            default => 'heroicon-o-information-circle',
        }"
        :description="$notice['message']"
    />
@endif
