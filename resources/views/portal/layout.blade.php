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
        <div class="mx-auto flex max-w-[76rem] flex-wrap items-center gap-x-5 px-4 sm:px-8">
            <div class="min-w-0 flex-1 py-3">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="text-xl font-bold tracking-tight text-[#203B56]">SEND</span>
                    <span class="border-l border-slate-300 pl-3 text-sm font-medium text-slate-600">{{ ($employee ?? false) ? 'Acesso da equipe' : 'Portal do cliente' }}</span>
                </div>
                @isset($company)
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-sm text-slate-600">
                        <span>{{ $company->getFilamentName() }}</span>
                        @if(isset($link) && !isset($hasOtherCustomers))
                            <strong class="inline-flex min-w-0 items-center gap-1.5 font-semibold text-[#203B56]">
                                <x-filament::icon icon="heroicon-o-building-office-2" class="size-4 shrink-0"/> {{ $link->customer_name }}
                            </strong>
                        @endif
                    </div>
                @endisset
            </div>
            @isset($link)
                <nav aria-label="Navegação do portal" class="order-last flex w-full items-stretch gap-2 self-stretch md:order-none md:w-auto md:gap-4">
                    @foreach([
                        'certificates' => ['Certificados', 'heroicon-o-document-check', request()->routeIs('portal.certificates', 'portal.documents', 'portal.certificate-detail', 'portal.batch.*')],
                        'account' => ['Minha conta', 'heroicon-o-user-circle', request()->routeIs('portal.account*')],
                    ] as $path => [$title, $icon, $current])
                        <a href="{{ route('portal.'.$path, ['tenant' => $company->slug]) }}" @if($current) aria-current="page" @endif
                           class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 border-b-2 border-transparent px-2 text-sm font-medium whitespace-nowrap text-slate-600 hover:text-[#203B56] aria-[current=page]:border-[#203B56] aria-[current=page]:text-[#203B56]">
                            <x-filament::icon :icon="$icon" class="size-[1.125rem] shrink-0"/> {{ $title }}
                        </a>
                    @endforeach
                </nav>
            @endisset
            @isset($actor)
                <form class="shrink-0" method="post" action="{{ route('portal.logout', ['tenant' => $company->slug]) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-[#203B56] hover:bg-slate-50">
                        <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="size-4"/> Sair
                    </button>
                </form>
            @endisset
        </div>
    </header>
    @yield('content')
    <script>
        document.querySelectorAll('form[data-submit-label]').forEach(form => {
            const button = form.querySelector('button[type="submit"]');
            if (!button) return;
            const label = [...button.childNodes];
            form.addEventListener('submit', event => {
                if (event.defaultPrevented) return;
                if (button.disabled) return event.preventDefault();
                form.setAttribute('aria-busy', 'true');
                button.disabled = true;
                button.textContent = form.dataset.submitLabel;
            });
            window.addEventListener('pageshow', event => {
                if (!event.persisted) return;
                form.removeAttribute('aria-busy');
                button.replaceChildren(...label);
                button.disabled = form.hidden;
            });
        });
    </script>
</body>
</html>
