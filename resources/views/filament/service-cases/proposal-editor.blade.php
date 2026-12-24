<div class="grid min-w-0 gap-5 scroll-mt-44" data-proposal-editor id="case-proposal-form" tabindex="-1">
    @if($this instanceof \App\Filament\Resources\ProposalResource\Pages\EditCaseProposal)
        <x-filament::callout color="warning" icon="heroicon-o-document-text"
            heading="Proposta emitida" :description="$this->getSubheading()" />
    @elseif($this->getRecord()->draftRevision && Gate::allows('issue', $this->getRecord()))
        @include('filament.service-cases.proposal-readiness')
    @endif
    @foreach(['customer_id', 'customer_contact_id', 'customer_location_id', 'default_mode'] as $field)
        @error("data.$field")
            <p data-validation-error class="text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $message }} Confira os dados em Atendimento.</p>
        @enderror
    @endforeach
    {{ $this->content }}
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['proposalPreview' => true, 'caseAdvance' => true])
</div>
