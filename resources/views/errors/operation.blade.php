<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Operação indisponível — SEND</title>
    @vite('resources/css/filament/app/theme.css')
</head>
<body class="fi-body min-h-screen">
    <main class="mx-auto max-w-lg px-5 py-16">
        <x-filament::callout color="danger" icon="heroicon-o-x-circle" heading="Não foi possível concluir" description="Verifique a operação antes de tentar novamente." role="alert">
            <x-slot name="controls">
                <x-filament::button tag="a" :href="url(request()->is('admin', 'admin/*') ? '/admin' : '/app')">Voltar ao painel</x-filament::button>
            </x-slot>
        </x-filament::callout>
    </main>
</body>
</html>
