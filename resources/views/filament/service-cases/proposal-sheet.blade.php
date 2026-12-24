    <div class="proposal-view proposal-scroll" tabindex="0" aria-label="Folhas da proposta">
        <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
            @include('pdf.proposal-page-v7')
        </div></div>
    </div>

@script
<script>
    @include('filament.service-cases.sheet-layout', ['proposalTemplate' => $sheet['template']])
</script>
@endscript
