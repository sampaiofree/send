<script>
    // Filament registers its own unload listeners when Livewire initializes.
    // The shared discard modal owns that protection for dedicated forms.
    for (const name of [
        'setUpFilamentUnsavedDataChangesAlert',
        'setUpFilamentSpaModeUnsavedDataChangesAlert',
        'setUpFilamentUnsavedActionChangesAlert',
    ]) {
        const original = window[name];

        window[name] = (options) => {
            const root = options.$wire.$el;
            const modal = root.querySelector('[data-discard-changes]');
            if (modal?.closest('[wire\\:id]') === root) return;

            original(options);
        };
    }
</script>
