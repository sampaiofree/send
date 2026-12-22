<x-filament::section heading="Histórico de revisões" description="Consulte o planejamento de cada versão da ordem de serviço e compare as alterações registradas.">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @foreach($revisions as $revision)
            @php($diff = app(\App\Services\Executions\WorkOrderRevisionDiff::class)->compare($revision->baseRevision?->snapshot, $revision->snapshot ?? $revision->preview_snapshot ?? []))
            <article class="py-4 first:pt-0 last:pb-0 space-y-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2"><h3 class="font-semibold">Revisão {{ $revision->displayNumber() }}</h3><x-filament::badge :color="$revision->state()->getColor()">{{ $revision->state()->getLabel() }}</x-filament::badge></div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->id])">{{ $revision->status === 'draft' && auth()->user()->can('revise', $this->record) ? 'Continuar revisão' : 'Visualizar' }}</x-filament::button>
                        <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->id, 'tab' => 'comparison'])">Comparar</x-filament::button>
                    </div>
                </div>
                <dl class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs text-gray-500 dark:text-gray-400">Criada por</dt><dd>{{ $revision->creator->user->name }} · {{ $revision->created_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>
                    @if($revision->released_at)<div><dt class="text-xs text-gray-500 dark:text-gray-400">Liberada por</dt><dd>{{ $revision->releaser->user->name }} · {{ $revision->released_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>@endif
                    @if($revision->abandoned_at)<div><dt class="text-xs text-gray-500 dark:text-gray-400">Abandonada por</dt><dd>{{ $revision->abandoner->user->name }} · {{ $revision->abandoned_at->setTimezone($timezone)->format('d/m/Y H:i') }}</dd></div>@endif
                    <div><dt class="text-xs text-gray-500 dark:text-gray-400">Alterações</dt><dd>{{ count($diff['items']) }} item(ns) · {{ count($diff['general']) }} campo(s) gerais</dd></div>
                    <div><dt class="text-xs text-gray-500 dark:text-gray-400">Divergências vinculadas</dt><dd>{{ $revision->discrepancyLinks->count() }}</dd></div>
                    @if($authorization = $revision->authorizations->whereIn('kind', ['direct_order','revision_release'])->first())<div><dt class="text-xs text-gray-500 dark:text-gray-400">Autorização</dt><dd>{{ $authorization->reference }} · {{ $authorization->authorized_by_name }}</dd></div>@endif
                </dl>
                @if($revision->change_reason)<p class="whitespace-pre-line wrap-anywhere">{{ $revision->change_reason }}</p>@endif
                @if($revision->abandon_reason)<p class="whitespace-pre-line wrap-anywhere text-gray-500 dark:text-gray-400">Abandono: {{ $revision->abandon_reason }}</p>@endif
            </article>
        @endforeach
    </div>
    {{ $revisions->links() }}
</x-filament::section>
