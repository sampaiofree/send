<form id="batch-form" method="post" action="{{ route('portal.batch.prepare', ['tenant' => $company->slug]) }}"
      class="sticky bottom-0 border-t border-[#becfdf] bg-[#f0f4f8] px-4 py-3 text-sm text-[#203b56]"
      data-submit-label="Preparando ZIP…">
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <strong id="selected-count" role="status" class="font-semibold"></strong>
            <span class="text-xs text-[#36546e]">ZIP de até 15 certificados e 20 MiB</span>
        </div>
        <button type="submit" class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-lg bg-[#203B56] px-4 font-medium text-white hover:bg-[#192f46] disabled:opacity-70 sm:w-auto">
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4"/> Baixar selecionados
        </button>
    </div>
</form>
<script>
    (() => {
        const form = document.getElementById('batch-form');
        const select = document.getElementById('select-page');
        select.closest('label').hidden = false;
        const boxes = [...document.querySelectorAll('input[form="batch-form"]')];
        const button = form.querySelector('button[type=submit]');
        const count = document.getElementById('selected-count');

        function update(event) {
            const total = boxes.filter(box => box.checked).length;
            select.checked = total === boxes.length;
            select.indeterminate = total > 0 && total < boxes.length;
            form.hidden = total === 0;
            button.disabled = total === 0 || form.hasAttribute('aria-busy');
            count.textContent = `${total} selecionado${total === 1 ? '' : 's'}`;
            if (total && event?.type === 'change' && event.target.getBoundingClientRect().bottom > form.getBoundingClientRect().top) {
                event.target.scrollIntoView({block: 'center'});
            }
        }

        boxes.forEach(box => box.addEventListener('change', update));
        select.addEventListener('change', event => {
            boxes.forEach(box => box.checked = select.checked);
            update(event);
        });
        window.addEventListener('pageshow', update);
        update();
    })();
</script>
