<span class="block">{{ $case ? 'Atendimento' : 'Ordem de serviço' }}</span>
<span class="block tracking-normal">{{ $case?->display_number ?? $revision->service_snapshot['work_order_number'] }}</span>
<span class="my-1.5 block text-sm tracking-normal text-gray-950 normal-case dark:text-white">{{ $revision->service_snapshot['name'] }}</span>
<span class="block tracking-normal normal-case">{{ $revision->asset_snapshot['tag'] ?? $revision->asset_snapshot['internal_code'] ?? $revision->asset_snapshot['name'] ?? 'Sem equipamento' }} · Rev. {{ str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT) }}</span>
