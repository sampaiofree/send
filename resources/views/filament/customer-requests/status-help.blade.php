<div class="space-y-4 text-sm text-gray-700 dark:text-gray-200">
    <dl class="space-y-4">
        @foreach ($statuses as $status)
            <div>
                <dt>
                    <x-filament::badge class="w-fit" :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
                </dt>
                <dd class="mt-1">{{ $status->getDescription() }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="border-t border-gray-200 pt-3 dark:border-white/10">
        A aba <strong>Pendentes</strong> reúne as solicitações em <strong>Rascunho</strong> e <strong>Aguardando proposta</strong>.
    </p>
</div>
