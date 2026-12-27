<x-filament-panels::page>
    <x-filament::link :href="$back[0]" icon="heroicon-o-arrow-left" class="justify-self-start">
        {{ $back[1] }}
    </x-filament::link>
    @isset($failure)
        <x-filament::callout color="danger" heading="Etiqueta indisponível" :description="$failure" />
    @else
        <x-filament::section>
            <x-slot name="heading">
                Certificado {{ $label['number'] }} · Revisão {{ $label['revision'] }} publicada
            </x-slot>
            <x-slot name="description">
                {{ $label['issuer'] }} · {{ $label['classification'] === 'accredited' ? 'Acreditado' : 'Não acreditado' }}
            </x-slot>
            <div class="grid min-w-0 items-center gap-6 lg:grid-cols-2">
                <div class="rounded-xl bg-gray-100 p-4 dark:bg-white/5">
                    <div class="relative mx-auto max-w-md overflow-hidden rounded bg-white shadow-sm"
                         style="aspect-ratio: {{ $label['width_mm'] }} / {{ $label['height_mm'] }}"
                         x-data="{ scale: 1 }" x-resize="scale = $width / $refs.preview.offsetWidth">
                        <iframe sandbox title="Prévia da etiqueta de calibração" srcdoc="{{ $label['html'] }}"
                                class="absolute top-0 left-0 origin-top-left border-0"
                                x-ref="preview" x-bind:style="{ transform: 'scale(' + scale + ')' }"
                                style="width: {{ $label['width_mm'] }}mm; height: {{ $label['height_mm'] }}mm; max-width: none"></iframe>
                    </div>
                </div>
                <div class="space-y-4 text-sm">
                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach (['tag' => 'Nº do instrumento', 'number' => 'Nº do certificado', 'performed_on' => 'Data da calibração', 'next_due_date' => 'Próxima calibração'] as $key => $title)
                            <div>
                                <dt class="text-gray-500 dark:text-gray-400">{{ $title }}</dt>
                                <dd class="font-semibold wrap-anywhere">{{ $key === 'tag' ? 'Em branco' : $label[$key] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($label['proof'])
                        <x-filament::callout color="warning" heading="Prova sem validade técnica"
                            description="Use somente para conferir o tamanho e testar a leitura do QR. O modelo ainda aguarda homologação." />
                    @endif
                    <p>Papel de <strong>{{ $label['width_mm'] }} × {{ $label['height_mm'] }} mm</strong>.
                        Abra o PDF e imprima em <strong>Tamanho real (100%)</strong>, sem ajustar à página.</p>
                </div>
            </div>
        </x-filament::section>
    @endisset
</x-filament-panels::page>
