@if($responsibilities)
    <x-filament::section heading="Responsabilidades das partes">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            @foreach(['supplier_responsibilities' => 'Responsabilidades da empresa', 'customer_responsibilities' => 'Responsabilidades do cliente'] as $key => $label)
                @if(filled($responsibilities[$key] ?? null))
                    <div class="min-w-0">
                        <dt class="font-medium">{{ $label }}</dt>
                        <dd class="mt-1 whitespace-pre-line wrap-anywhere">{{ $responsibilities[$key] }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    </x-filament::section>
@endif
