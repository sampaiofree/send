<ul aria-label="Perfis selecionados" class="max-h-48 list-disc space-y-1 overflow-y-auto ps-5 text-sm wrap-anywhere">
    @foreach ($names as $name)
        <li>{{ $name }}</li>
    @endforeach
</ul>
