@php
    use App\Filament\Support\IssueProposalAction;
    use App\Services\Tenancy\TenantContext;
    $draft = $this->getRecord()->draftRevision;
    $review = $draft->reviewWarning();
    $responsibilities = $review && $review === $draft->responsibilityWarning();
    $today = now(app(TenantContext::class)->tenant()->timezone)->toDateString();
@endphp
<div class="case-advance case-advance-bar proposal-readiness" data-proposal-readiness
    wire:loading.attr="inert" wire:target="save,saveAndPreview,saveAndContinue"
    x-data="{
        fields: @js(IssueProposalAction::REQUIRED_FIELDS),
        today: @js($today),
        get pending() {
            return Object.keys(this.fields).filter(field => {
                const value = String($wire.data[field] ?? '').trim()
                return !value || (field === 'issue_date' && value > this.today) || (field === 'valid_until' && value < this.today)
            })
        },
        get count() { return this.pending.length + {{ (int) filled($review) }} },
        label(field) {
            if (field === 'issue_date' && $wire.data.issue_date > this.today) return 'Data da proposta futura'
            if (field === 'valid_until' && $wire.data.valid_until && $wire.data.valid_until < this.today) return 'Validade vencida'
            return { delivery_terms: 'Entrega', payment_terms: 'Pagamento', valid_until: 'Validade',
                technical_scope: 'Condições técnicas' }[field] ?? this.fields[field]
        },
        goTo(field) {
            const input = document.getElementById('form.' + field)
            if (!input) return
            input.dispatchEvent(new CustomEvent('expand', {bubbles: true}))
            $nextTick(() => {
                input.focus({preventScroll:true})
                input.scrollIntoView({block:'center'})
            })
        }
    }"
    x-init="const target = location.hash.slice(6); if (location.hash.startsWith('#form.') && Object.hasOwn(fields, target)) $nextTick(() => goTo(target))"
    x-bind:data-tone="count ? 'warning' : 'done'">
    <div class="min-w-0 flex-1">
        <h2 aria-live="polite" x-text="count === 0 ? 'Proposta pronta para conferência' :
            (count === 1 ? '1 pendência para gerar a proposta' : count + ' pendências para gerar a proposta')">Proposta em elaboração</h2>
        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm" data-proposal-pending x-show="count" x-cloak>
            <template x-for="field in pending" :key="field">
                <button type="button" x-bind:data-pending-field="field" x-text="label(field)" x-on:click="goTo(field)"></button>
            </template>
            @if($review)
                @if($responsibilities)
                    <button type="button" x-on:click="goTo('supplier_responsibilities')">Responsabilidades</button>
                @else
                    <a href="{{ $this->proposalTabUrl('itens') }}" data-proposal-destination="itens">{{ $draft->hasIncompleteItems() || $draft->locationWarning() ? 'Revisar serviços' : $review }}</a>
                @endif
            @endif
        </div>
    </div>
    <div class="proposal-actions">
        {{ $getChildSchema() }}
        <div class="case-advance-button" x-bind:inert="count > 0">
            <x-filament::button tag="a" :href="$this->proposalTabUrl('visualizar')" data-proposal-preview
                icon="heroicon-m-arrow-right" icon-position="after">Conferir proposta</x-filament::button>
        </div>
    </div>
</div>
