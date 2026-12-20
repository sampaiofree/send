@if (isset($this->savedDataHash))
    <x-filament::modal
        id="discard-changes"
        data-discard-changes
        alert
        alignment="center"
        footer-actions-alignment="center"
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
        heading="Descartar alterações?"
        description="Se você sair agora, perderá as alterações que ainda não salvou."
        :close-button="false"
        :close-by-clicking-away="false"
    >
        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="close()">Continuar editando</x-filament::button>
            <x-filament::button color="danger" x-on:click="$dispatch('discard-form-changes')">Descartar e sair</x-filament::button>
        </x-slot>
    </x-filament::modal>

    @script
    <script>
        const modal = $wire.$el.querySelector('[data-discard-changes]');
        const controller = new AbortController();
        const { signal } = controller;
        $wire.__instance.addCleanup(() => controller.abort());

        let pending = null;
        let leaving = false;

        function hasUnsavedChanges() {
            if ($wire.__instance.effects.redirect) return false;

            const drawer = $wire.$el.querySelector('[data-local-credential]');
            if (drawer) return drawer.dataset.pending === 'yes';

            return window.jsMd5(JSON.stringify($wire.data).replace(/\\/g, '')) !== $wire.savedDataHash ||
                ($wire.mountedActions ?? []).some(action => action.hasUnsavedChangesAlert ?? true);
        }

        function guard(event, proceed) {
            if (leaving || event.defaultPrevented || !hasUnsavedChanges()) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (pending) return;

            pending = proceed;
            window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: modal.id } }));
        }

        document.addEventListener('click', (event) => {
            const target = event.target.closest('a[href], [data-cancel-form]');
            if (!target) return;

            if (target instanceof HTMLAnchorElement) {
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ||
                    (target.target && target.target !== '_self') || target.hasAttribute('download') ||
                    !['http:', 'https:'].includes(target.protocol) || target.getAttribute('href').startsWith('#')) return;
            }

            guard(event, () => target.click());
        }, { capture: true, signal });

        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (form.matches('form[action]') && !form.target) {
                guard(event, () => form.requestSubmit(event.submitter));
            }
        }, { signal });

        document.addEventListener('livewire:navigate', (event) => {
            guard(event, () => Livewire.navigate(event.detail.url.href));
        }, { signal });

        // Only the browser itself needs this fallback. An approved departure
        // remains approved even when history navigation or a request is slow.
        window.addEventListener('beforeunload', (event) => {
            if (leaving || !hasUnsavedChanges()) return;

            event.preventDefault();
            event.returnValue = true;
        }, { signal });

        // If navigation was interrupted or the browser restores this page,
        // protect the form again when the user resumes interacting with it.
        for (const name of ['pointerdown', 'keydown', 'input']) {
            document.addEventListener(name, (event) => {
                if (event.isTrusted) leaving = false;
            }, { capture: true, signal });
        }
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) leaving = false;
        }, { signal });

        modal.addEventListener('modal-closed', () => pending = null, { signal });
        modal.addEventListener('discard-form-changes', () => {
            if (!pending || leaving) return;

            const proceed = pending;
            leaving = true;
            window.dispatchEvent(new CustomEvent('close-modal', { detail: { id: modal.id } }));

            proceed();
        }, { signal });
    </script>
    @endscript
@endif
