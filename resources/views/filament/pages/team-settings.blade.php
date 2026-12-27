<x-filament-panels::page>
    @include('filament.components.settings-callout', ['key' => 'roles'])
    <x-filament::tabs label="Equipe e permissões" class="send-team-tabs flex-wrap">
        @foreach($this->tabs() as $key => $label)
            <x-filament::tabs.item :active="$this->tab === $key" wire:click="selectTab('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    @php
        $context = app(\App\Services\Tenancy\TenantContext::class);
        $byProfile = $context->tenant()->usesProfileCertificateApproval();
    @endphp
    @if($this->tab === 'technical')
        <x-filament::section compact wire:key="approval-mode-{{ $context->tenant()->certificate_approval_mode }}">
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:gap-6">
                <div class="space-y-2 md:w-80 md:shrink-0">
                    <h2 id="approval-mode-label" class="text-sm font-semibold">Critério de aprovação de certificados</h2>
                    @if($context->hasFullAccess())
                        <x-filament::input.wrapper wire:target="mountAction">
                            <x-filament::input.select id="approval-mode" aria-labelledby="approval-mode-label"
                                aria-describedby="approval-mode-description" wire:loading.attr="disabled"
                                x-on:change="$wire.mountAction('changeApprovalMode', { mode: $el.value }); $el.selectedIndex = {{ $byProfile ? 0 : 1 }}">
                                <option value="profile" @selected($byProfile)>Por perfil de acesso</option>
                                <option value="service" @selected(! $byProfile)>Por serviço</option>
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    @else
                        <p class="text-sm">{{ $byProfile ? 'Por perfil de acesso' : 'Por serviço' }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Somente o proprietário em acesso total pode alterar o critério.</p>
                    @endif
                </div>
                <div id="approval-mode-description" class="space-y-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
                    @if($byProfile)
                        <p>Gerencie os profissionais autorizados a aprovar certificados e laudos nas permissões dos perfis de acesso.</p>
                        <p>Quem tem a permissão <strong>Aprovar certificados</strong> ou atua como proprietário em acesso total pode aprovar todos os serviços, acreditados ou não.</p>
                        @can('create', \App\Models\Role::class)
                            <x-filament::link tag="button" type="button" wire:click="selectTab('roles')" wire:loading.attr="disabled">Gerenciar perfis</x-filament::link>
                        @endcan
                    @else
                        <p>Além da permissão <strong>Aprovar certificados</strong>, cada profissional precisa de autorização técnica vigente para o serviço e a classificação do certificado ou laudo. A exigência vale também para o proprietário.</p>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @endif
    @if($this->tab !== 'technical' || ! $byProfile)
        <div wire:key="team-table-{{ $this->tab }}" class="min-w-0">
            <p class="send-scroll-hint">Deslize a tabela para ver as demais colunas e ações.</p>
            {{ $this->table }}
        </div>
    @endif
</x-filament-panels::page>
