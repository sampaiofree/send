<div class="min-w-0 space-y-3 text-sm">
    <p class="font-medium">Inserir na mensagem</p>
    <div class="flex flex-wrap gap-2">
        @foreach(array_keys(\App\Services\Proposals\ProposalMessage::SAMPLE) as $key)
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
        <div class="rounded-xl bg-gray-50 p-4 break-words dark:bg-white/5">
            @if($preview['subject'])<p class="mb-3 font-semibold">{{ $preview['subject'] }}</p>@endif
            <p class="whitespace-pre-wrap">{{ $preview['body'] }}</p>
        </div>
    @endisset
</div>
