    <nav class="case-tabs" aria-label="Áreas do atendimento">
        @foreach($tabs as $key=>$label)
            <a @if($active===$key) aria-current="page" @endif href="{{ \App\Filament\Resources\ServiceCaseResource::getUrl('view',['record'=>$case,'aba'=>$key]) }}">{{ $label }}</a>
        @endforeach
    </nav>
