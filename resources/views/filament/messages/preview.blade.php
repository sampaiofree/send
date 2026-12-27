<div class="min-w-0 space-y-3 text-sm">
    <p class="font-medium">Inserir na mensagem</p>
    <div class="flex flex-wrap gap-2">
        @foreach($variables as $key)
            <x-filament::button size="xs" color="gray" x-on:click="
                const input = $el.closest('form').querySelector('[data-template-body]');
                input.setRangeText('{{ $key }}', input.selectionStart, input.selectionEnd, 'end');
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus()
            ">{{ $key }}</x-filament::button>
        @endforeach
    </div>
    <p class="font-medium">Prévia com dados fictícios</p>
    @isset($error)
        <p class="text-danger-600 dark:text-danger-300" role="alert">{{ $error }}</p>
    @else
        @include('filament.messages.email')
        <details class="rounded-xl border border-gray-200 p-3 dark:border-white/10">
            <summary class="cursor-pointer font-medium">Mensagem em texto simples</summary>
            <p class="mt-2 whitespace-pre-wrap break-words">{{ $preview['body'] }}</p>
        </details>
    @endisset
</div>
