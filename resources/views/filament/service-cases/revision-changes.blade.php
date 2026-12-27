<details class="text-sm" data-revision-changes>
    <summary class="cursor-pointer font-semibold text-primary-700 dark:text-primary-300">Ver alterações</summary>
    @foreach([['Proposta', $issued, $commercial], ['OS', $released, $operational]] as [$title, $base, $diff])
        @if($diff)
            <h3 class="mt-3 font-semibold">{{ $title }} · revisão {{ $base->displayNumber() }}</h3>
            @foreach($diff as [$field, $before, $after])
                <p class="mt-1 wrap-anywhere">{{ $field }} · {{ filled($before) ? $before : '—' }} → <strong>{{ filled($after) ? $after : '—' }}</strong></p>
            @endforeach
        @endif
    @endforeach
</details>
