<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Portal do cliente') — SEND</title>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <style>body { font-family: "Inter Variable", ui-sans-serif, sans-serif; }</style>
</head>
<body class="send-portal min-h-screen bg-[#F5F8FB] text-[#172B3A] antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4 sm:px-8">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><span class="text-xl font-bold tracking-tight text-[#203B56]">SEND</span><span class="text-sm text-slate-600">{{ ($employee ?? false) ? 'Acesso da equipe' : 'Portal do cliente' }}</span></div>
                @isset($company)
                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-slate-600">
                        <span>{{ $company->getFilamentName() }}</span>
                        @isset($link)
                            <strong class="inline-flex items-center gap-1.5 font-semibold text-[#203B56]">
                                <x-filament::icon icon="heroicon-o-building-office-2" class="size-4 shrink-0"/> {{ $link->customer_name }}
                            </strong>
                        @endisset
                    </div>
                @endisset
            </div>
            @isset($actor)
                <form class="shrink-0" method="post" action="{{ route('portal.logout', ['tenant' => $company->slug]) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-[#203B56] hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#203B56]">
                        <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="size-4"/> Sair
                    </button>
                </form>
            @endisset
        </div>
        @isset($link)
            <nav aria-label="Navegação do portal" class="mx-auto flex max-w-6xl flex-wrap gap-1 px-5 sm:px-8">
                <a href="{{ route('portal.certificates', ['tenant' => $company->slug]) }}" class="inline-flex items-center gap-1.5 border-b-2 px-2 py-3 text-sm font-medium sm:px-4 {{ request()->routeIs('portal.certificates', 'portal.documents', 'portal.certificate-detail') ? 'border-[#203B56] text-[#203B56]' : 'border-transparent text-slate-600 hover:text-[#203B56]' }}"><x-filament::icon icon="heroicon-o-document-check" class="size-4 shrink-0"/> Certificados</a>
                <a href="{{ route('portal.assets', ['tenant' => $company->slug]) }}" class="inline-flex items-center gap-1.5 border-b-2 px-2 py-3 text-sm font-medium sm:px-4 {{ request()->routeIs('portal.assets', 'portal.asset-detail') ? 'border-[#203B56] text-[#203B56]' : 'border-transparent text-slate-600 hover:text-[#203B56]' }}"><x-filament::icon icon="heroicon-o-cube" class="size-4 shrink-0"/> Equipamentos</a>
                <a href="{{ route('portal.account', ['tenant' => $company->slug]) }}" class="inline-flex items-center gap-1.5 border-b-2 px-2 py-3 text-sm font-medium sm:px-4 {{ request()->routeIs('portal.account') ? 'border-[#203B56] text-[#203B56]' : 'border-transparent text-slate-600 hover:text-[#203B56]' }}"><x-filament::icon icon="heroicon-o-user-circle" class="size-4 shrink-0"/> Minha conta</a>
            </nav>
        @endisset
    </header>
    @yield('content')
    <script>
        document.querySelectorAll('form[data-submit-label]').forEach(form => {
            form.addEventListener('submit', () => {
                const button = form.querySelector('button[type="submit"]');
                if (!button) return;
                button.disabled = true;
                button.textContent = form.dataset.submitLabel;
            });
        });
    </script>
</body>
</html>
