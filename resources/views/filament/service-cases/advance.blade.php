<div @class(['case-advance', 'flow-head' => $active === 'fluxo', 'case-advance-bar' => $active !== 'fluxo'])
     data-tone="{{ $current['tone'] }}" x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail">
    <div class="min-w-0 flex-1">
        @if($active === 'fluxo')
            <p class="flow-kicker">{{ $case->allowsChanges() ? 'Etapa atual' : 'Encerramento' }}
                @if($case->allowsChanges() && $current['at'])
                    · {{ $current['at']->diffInSeconds(now()) < 60 ? 'agora' : $current['at']->copy()->locale('pt_BR')->diffForHumans() }}
                @endif
            </p>
        @endif
        <h2 aria-live="polite">{{ $current['title'] }}</h2>
        @if($active === 'fluxo' && $current['detail'])<p class="flow-meta">{{ $current['detail'] }}</p>@endif
        @if($advanceDescription)
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300" data-advance-description @if(!$advance->getUrl()) x-show="!editing" @endif>{{ $advanceDescription }}</p>
        @elseif($advance?->isDisabled() && $advance->getTooltip())
            <p class="mt-1 text-sm text-gray-700 dark:text-gray-200" role="status">{{ $advance->getTooltip() }}</p>
            @if($active === 'proposta' && $edit['proposal'] && $proposal?->draftRevision)
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                    @foreach(\App\Filament\Support\IssueProposalAction::pendingFields($proposal->draftRevision) as $field => $label)
                        <x-filament::link :href="\App\Filament\Resources\ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'informacoes']).'#form.'.$field">{{ $label }}</x-filament::link>
                    @endforeach
                </div>
            @endif
        @endif
        @if($advance && !$advance->getUrl())
            <p x-cloak x-show="editing" class="mt-1 text-sm text-gray-700 dark:text-gray-200" role="status">
                Salve ou descarte as alterações antes de avançar.
            </p>
        @endif
    </div>
    @if($advance)
        <div class="case-advance-button" @if(!$advance->getUrl()) x-bind:inert="editing" @endif>
            {{ $advance }}
        </div>
    @endif
</div>
