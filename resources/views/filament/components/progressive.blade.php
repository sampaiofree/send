<script>
    document.addEventListener('alpine:init', () => {
        const waiting = new WeakMap();
        const filled = value => Array.isArray(value) ? value.length > 0 : value != null && String(value).trim() !== '';

        Alpine.directive('send-after', (element, { expression }, { evaluate, effect, cleanup }) => {
            const column = element.closest('.fi-sc-component')?.parentElement;
            if (!column || !expression) return;

            const wire = evaluate('$wire');
            if (typeof wire?.$get !== 'function') return;

            const paths = expression.split(',');
            const ready = () => paths.some(path => filled(wire.$get(path)));
            if (ready() || column.querySelector('[data-validation-error]')) return;

            // Filament can patch just the modal or schema, outside a full Livewire page morph.
            const observer = new MutationObserver(() => {
                if (!column.hasAttribute('data-send-waiting')) column.setAttribute('data-send-waiting', '');
            });
            const reveal = () => {
                observer.disconnect();
                column.removeAttribute('data-send-waiting');
                waiting.delete(column);
            };

            waiting.set(column, reveal);
            column.setAttribute('data-send-waiting', '');
            observer.observe(column, { attributeFilter: ['data-send-waiting'] });
            cleanup(reveal);
            effect(() => {
                if (!waiting.has(column)) return;
                if (ready()) reveal();
            });
        });

        function revealParents(field) {
            for (let node = field; node; node = node.parentElement) waiting.get(node)?.();
        }

        // Native constraints run before a Livewire submission. Reveal synchronously for browser focus.
        document.addEventListener('invalid', event => revealParents(event.target), true);
        window.addEventListener('form-validation-error', ({ detail }) => {
            if (!detail?.livewireId) return;
            const root = document.querySelector(`[wire\\:id="${CSS.escape(detail.livewireId)}"]`);
            root?.querySelectorAll('[data-validation-error]').forEach(revealParents);
        }, true);
    });
</script>
