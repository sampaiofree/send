@php $context = app(\App\Services\Tenancy\TenantContext::class); @endphp
@if ($context->isOwner() && $context->actingRoleId() !== null && filament()->getTenant()?->is($context->tenant()))
    @php $available = \App\Models\Role::where('active', true)->whereKey($context->actingRoleId())->exists(); @endphp
    <div class="send-acting-notice" role="status">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5 shrink-0" />
        <span>{{ $available ? 'As ações são reais e ficam registradas em seu nome.' : 'Este perfil não está mais disponível.' }}</span>
        <button type="submit" form="acting-mode" name="mode" value="full" class="font-semibold underline underline-offset-2 focus-visible:outline-2">
            Voltar ao acesso total
        </button>
    </div>
@endif
