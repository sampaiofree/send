    <div class="proposal-view proposal-scroll" tabindex="0" aria-label="Folhas da proposta">
        <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
            @include(($sheet['legacy_sheet'] ?? false) ? 'pdf.proposal-page' : 'pdf.proposal-page-v4')
        </div></div>
    </div>

@script
<script>
    @include('filament.service-cases.sheet-layout')
</script>
@endscript
