<section class="case-proposal w-full min-w-0" aria-label="Informações da proposta" data-proposal-view="informacoes"
    x-data x-on:proposal-destination.window="$store.sidebar.isOpenMobile && $store.sidebar.close()">
    @livewire($edit['proposal'], ['proposalCaseId' => $case->id, 'record' => $proposal->id], key($edit['proposal'].'-proposal-'.$case->id))
</section>
