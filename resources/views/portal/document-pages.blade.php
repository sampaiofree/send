<nav aria-label="Páginas de certificados" class="flex flex-wrap items-center justify-between gap-2 border-t border-[#dce4ed] px-4 py-3 text-sm text-[#36546e]">
    <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
    <div class="flex items-center gap-2">
        @if($paginator->previousPageUrl())
            <a rel="prev" class="flex items-center gap-1 font-medium hover:underline" href="{{ $paginator->previousPageUrl() }}"><x-filament::icon icon="heroicon-o-chevron-left" class="size-4"/> Anterior</a>
        @endif
        <div class="hidden items-center gap-1 lg:flex">
            @foreach($elements as $element)
                @if(is_string($element))
                    <span>{{ $element }}</span>
                @else
                    @foreach($element as $page => $url)
                        @if($page === $paginator->currentPage())
                            <span aria-current="page" class="rounded-lg bg-[#203b56] px-3 py-2 font-semibold text-white">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="rounded-lg px-3 py-2 hover:bg-[#edf3f9]" aria-label="Página {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </div>
        @if($paginator->nextPageUrl())
            <a rel="next" class="flex items-center gap-1 font-medium hover:underline" href="{{ $paginator->nextPageUrl() }}">Próxima <x-filament::icon icon="heroicon-o-chevron-right" class="size-4"/></a>
        @endif
    </div>
</nav>
