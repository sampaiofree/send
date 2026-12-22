<div class="space-y-3 text-sm">
    @forelse($request->files as $file)
        <div class="break-all"><x-filament::link icon="heroicon-o-arrow-down-tray" :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $file->identifier])">{{ $file->original_name }}</x-filament::link></div>
    @empty
        <p class="text-gray-500 dark:text-gray-400">Nenhum arquivo anexado.</p>
    @endforelse
</div>
