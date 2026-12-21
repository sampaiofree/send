@unless(request()->is('app/*/preview/*'))
<script>
    // Filament expands the ancestors and scrolls. Focus only the submitted form's first error.
    window.addEventListener('form-validation-error', ({ detail }) => {
        Alpine.nextTick(() => requestAnimationFrame(() => {
            if (!detail?.livewireId) return;

            const root = document.querySelector(`[wire\\:id="${CSS.escape(detail.livewireId)}"]`);
            const scope = Array.from(root?.querySelectorAll('.fi-modal-open .fi-modal-window') ?? []).at(-1) ?? root;
            const field = scope?.querySelector('[data-validation-error]')?.closest('[data-field-wrapper]');
            const control = field?.querySelector('input:not([type=hidden],[disabled]), textarea:not([disabled]), select:not([disabled]), [role=combobox], button:not([disabled])');
            control?.focus({ preventScroll: true });
        }));
    });
</script>
@endunless
