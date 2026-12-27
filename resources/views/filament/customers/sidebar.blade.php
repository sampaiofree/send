<span class="block">Cliente</span>
<span class="my-1.5 block text-sm tracking-normal text-gray-950 normal-case dark:text-white">{{ $customer->legal_name }}</span>
<x-filament::badge :color="$customer->active ? 'success' : 'gray'" class="w-fit tracking-normal normal-case">
    {{ $customer->active ? 'Ativo' : 'Inativo' }}
</x-filament::badge>
