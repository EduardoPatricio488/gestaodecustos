<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    @include('partials.clear-mobile-startup-marker')
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#10b981">
    <link rel="manifest" href="/manifest.json">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <link rel="apple-touch-icon" href="/icon-192x192.png?v=20261114-1">
    @include('partials.theme')
    <script>
        (() => {
            const syncThemeColor = () => {
                const dark = document.documentElement.classList.contains('dark');
                document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#09090b' : '#10b981');
            };
            syncThemeColor();
            window.addEventListener('finance-pro-theme-changed', syncThemeColor);
        })();
    </script>
    <title>{{ config('app.name', 'Finance Pro AI') }} — Registo rápido</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=20261114-5">
    @vite(['resources/css/app.css', 'resources/js/modal-loading.js', 'resources/js/mobile-update.js', 'resources/js/mobile-daily-push.js'])
    <link rel="stylesheet" href="/flux/flux.css">
    @livewireStyles
    <style>
        html { overscroll-behavior-y: contain; }
        [x-cloak] { display: none !important; }

        .mobile-main {
            padding-top: max(.75rem, env(safe-area-inset-top));
            padding-right: max(1rem, env(safe-area-inset-right));
            padding-bottom: calc(2rem + env(safe-area-inset-bottom));
            padding-left: max(1rem, env(safe-area-inset-left));
        }

        .mobile-page :is(button, a, input, select, textarea):focus-visible {
            outline: 2px solid #059669;
            outline-offset: 2px;
        }

        .mobile-page :is([class~="max-h-[88vh]"], [class~="max-h-[90vh]"]) {
            max-height: calc(100dvh - 2rem - env(safe-area-inset-top) - env(safe-area-inset-bottom));
        }

        .mobile-page dialog::backdrop { background: rgb(0 0 0 / .58); }
        .mobile-page:has(dialog[open]) { overflow: hidden; }

        .mobile-update-spinner:not([hidden]) {
            display: inline-block;
            animation: mobile-update-spin .8s linear infinite;
        }
        .mobile-update-fill::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, transparent, rgb(255 255 255 / .4), transparent);
            animation: mobile-update-shine 1.4s ease-in-out infinite;
        }
        @keyframes mobile-update-spin { to { transform: rotate(360deg); } }
        @keyframes mobile-update-shine { from { transform: translateX(-100%); } to { transform: translateX(100%); } }

        .mobile-page {
            background-image: radial-gradient(ellipse at 12% 0%, rgb(167 243 208 / .24), transparent 32rem);
            background-attachment: fixed;
        }

        .dark .mobile-page {
            background-image: radial-gradient(ellipse at 12% 0%, rgb(6 78 59 / .24), transparent 32rem);
        }

        .mobile-hero {
            background: linear-gradient(125deg, #062a25 0%, #0b493a 55%, #123a3b 100%);
            box-shadow: 0 20px 38px -22px rgb(6 78 59 / .75);
        }

        .mobile-hero-decoration {
            background: radial-gradient(circle at 90% 5%, rgb(110 231 183 / .25), transparent 48%);
        }

        .mobile-hero-decoration::after {
            content: '';
            position: absolute;
            right: -3rem;
            bottom: -7rem;
            width: 15rem;
            height: 15rem;
            border: 1px solid rgb(167 243 208 / .12);
            border-radius: 50%;
            box-shadow: 0 0 0 2rem rgb(167 243 208 / .035), 0 0 0 4rem rgb(167 243 208 / .025);
        }

        .mobile-shortcut {
            box-shadow: 0 4px 18px -12px rgb(15 23 42 / .3);
        }

        .mobile-shortcut:not(:disabled):hover {
            box-shadow: 0 12px 25px -16px rgb(5 150 105 / .5);
        }

        @media (max-width: 40rem) {
            .mobile-page :is(input:not([type=checkbox], [type=radio], [type=file]), select, textarea) {
                font-size: 1rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .mobile-page *, .mobile-page *::before, .mobile-page *::after {
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>
<body class="mobile-page min-h-[100dvh] bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-white">
    @php
        $user = auth()->user();
        $shortcuts = \App\Livewire\MobileShortcutSettings::preferences($user->mobile_shortcuts);
        $divider = $shortcuts['_divider'];
        unset($shortcuts['_divider']);
        $dividerOrder = $divider['order'] ?? (($shortcuts[$divider['after']]['order'] ?? 4) + 0.5);
        $shortcutDetails = [
            'expense' => ['action' => 'expense', 'icon' => 'minus', 'detail' => 'Registar um gasto', 'color' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200'],
            'income' => ['action' => 'income', 'icon' => 'plus', 'detail' => 'Adicionar rendimento', 'color' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
            'movements' => ['action' => 'statement', 'icon' => 'arrow-path', 'detail' => 'Carregar extrato', 'color' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
            'investments' => ['action' => 'investments', 'icon' => 'chart-bar-square', 'detail' => 'Registar ou importar', 'color' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200'],
            'bank' => ['action' => 'bank', 'icon' => 'building-library', 'detail' => 'Criar ou editar conta', 'color' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
            'goal' => ['action' => 'goal', 'icon' => 'flag', 'detail' => 'Definir meta', 'color' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200'],
            'reminder' => ['action' => 'reminder', 'icon' => 'bell', 'detail' => 'Marcar aviso', 'color' => 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'],
            'subscription' => ['action' => 'subscription', 'icon' => 'credit-card', 'detail' => 'Registar custo recorrente', 'color' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
            'fitness' => ['route' => 'hub.fitness', 'icon' => 'heart', 'detail' => 'Ver atividade física', 'color' => 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200'],
            'calendar' => ['route' => 'mobile.calendar', 'icon' => 'calendar-days', 'detail' => 'Ver agenda', 'color' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
            'connect' => ['route' => 'social.hub', 'icon' => 'users', 'detail' => 'Comunidade e partilha', 'color' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
        ];
        $disabledShortcuts = ['fitness', 'connect'];
        $visibleShortcuts = collect($shortcuts)
            ->filter(fn ($shortcut, $key) => $shortcut['enabled'] && (! $user->isViewer() || isset($shortcutDetails[$key]['route'])))
            ->sortBy('order');
        if ($divider['enabled'] && $visibleShortcuts->contains(fn ($item) => $item['order'] < $dividerOrder)
            && $visibleShortcuts->contains(fn ($item) => $item['order'] > $dividerOrder)) {
            $visibleShortcuts->put('_divider', ['order' => $dividerOrder]);
            $visibleShortcuts = $visibleShortcuts->sortBy('order');
        }
        $cardClass = 'mobile-shortcut group relative flex min-h-36 min-w-0 flex-col items-start rounded-3xl border border-zinc-200/80 bg-white p-4 text-left transition duration-200 enabled:active:scale-[.98] enabled:hover:border-emerald-400 dark:border-zinc-800 dark:bg-zinc-900 sm:min-h-32';
    @endphp

    <main class="mobile-main mx-auto w-full max-w-2xl space-y-5" x-data="{ tab: 'quick' }">
        <header class="mobile-hero relative min-w-0 rounded-[1.75rem] border border-emerald-700/40 px-5 py-4 text-white sm:px-6">
            <div class="mobile-hero-decoration pointer-events-none absolute inset-0 overflow-hidden rounded-[inherit]" aria-hidden="true"></div>
            <div class="relative flex items-center justify-between gap-3">
                <p class="inline-flex min-w-0 items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-100">
                    <flux:icon name="sparkles" class="size-3.5 shrink-0 text-emerald-300" />
                    <span class="truncate">{{ config('app.name', 'Finance Pro AI') }}</span>
                </p>
                <div
                    class="relative shrink-0"
                    x-data="{ open: false, dark: document.documentElement.classList.contains('dark') }"
                    x-on:finance-pro-theme-changed.window="dark = $event.detail.dark"
                    x-on:click.outside="open = false"
                    x-on:keydown.escape.stop="if (open) { open = false; $refs.account.focus() }"
                >
                    <button type="button" x-ref="account" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="mobile-account" aria-label="Conta e apresentação" class="flex size-12 shrink-0 items-center justify-center rounded-2xl border border-white/20 bg-white/10 transition hover:bg-white/20 active:scale-95">
                        <flux:icon name="user-circle" class="size-6" />
                    </button>
                    <div id="mobile-account" x-cloak x-show="open" class="absolute right-0 top-full z-50 mt-2 w-64 max-w-[calc(100vw-2.5rem)] rounded-2xl border border-zinc-200 bg-white p-2 text-zinc-900 shadow-xl dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                        <p class="break-words px-3 py-2 text-sm font-semibold">{{ $user->name }}</p>
                        <button type="button" x-on:click="window.FinanceProTheme.toggleTheme()" class="min-h-11 w-full rounded-xl px-3 py-2 text-left text-sm font-semibold hover:bg-zinc-100 dark:hover:bg-zinc-800" x-text="dark ? 'Mudar para tema claro' : 'Mudar para tema escuro'"></button>
                        <section data-daily-push data-public-key="{{ config('webpush.vapid.public_key') }}"
                            data-configured="{{ config('webpush.vapid.public_key') && config('webpush.vapid.private_key') ? '1' : '0' }}"
                            data-store-url="{{ route('push-subscriptions.store') }}"
                            data-status-url="{{ route('push-subscriptions.daily-status') }}"
                            data-disable-url="{{ route('push-subscriptions.disable-daily') }}"
                            data-send-url="{{ route('push-subscriptions.send-daily') }}"
                            class="border-t border-zinc-200 px-3 py-2 dark:border-zinc-700">
                            <p class="text-sm font-semibold">Balanço diário · 18h</p>
                            <div class="mt-1 flex flex-wrap gap-2">
                                <button type="button" data-daily-push-toggle disabled class="min-h-11 rounded-lg px-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-60 dark:text-emerald-300 dark:hover:bg-zinc-800">A preparar…</button>
                                <button type="button" data-daily-push-send disabled class="min-h-11 rounded-lg px-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-60 dark:text-emerald-300 dark:hover:bg-zinc-800">Enviar agora</button>
                            </div>
                            <p data-daily-push-status role="status" class="text-xs text-zinc-600 dark:text-zinc-300">A verificar as notificações…</p>
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Não inclui pagamentos salariais guardados separadamente.</p>
                        </section>
                        <form method="POST" action="{{ route('device.mode') }}">
                            @csrf
                            <input type="hidden" name="mode" value="full">
                            <button type="submit" class="min-h-11 w-full rounded-xl px-3 py-2 text-left text-sm font-semibold hover:bg-zinc-100 dark:hover:bg-zinc-800">Entrar no site completo</button>
                        </form>
                        <form method="POST" action="{{ route('logout') }}" onsubmit="return confirm('Tens a certeza de que pretendes terminar a sessão?')">
                            @csrf
                            <button type="submit" class="min-h-11 w-full rounded-xl px-3 py-2 text-left text-sm font-semibold text-rose-700 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-950">Terminar sessão</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="relative mt-2">
                <p class="break-words text-xl font-black tracking-tight sm:text-2xl">Olá, {{ $user->name }}!</p>
            </div>
            <div class="relative mt-3 flex items-center gap-2.5 border-t border-white/15 pt-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-300/15 text-emerald-200"><flux:icon name="sparkles" class="size-4" /></span>
                <div class="min-w-0">
                    <h1 x-text="tab === 'summary' ? 'Resumo da conta' : 'Registo rápido'" class="text-sm font-bold">Registo rápido</h1>
                    <p x-text="tab === 'summary' ? 'As tuas finanças, num só lugar.' : 'Tudo o que precisas, a um toque.'" class="text-xs leading-relaxed text-emerald-50/75">Tudo o que precisas, a um toque.</p>
                </div>
            </div>
        </header>

        @php
            $versionFile = public_path('build/version.txt');
            $appVersion = is_file($versionFile) ? trim(file_get_contents($versionFile)) : '';
        @endphp
        <div data-mobile-update data-version="{{ $appVersion }}" data-version-url="{{ asset('build/version.txt') }}" data-updates-url="{{ route('mobile.updates') }}" hidden role="status" class="rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-950 shadow-sm dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <p data-mobile-update-title class="text-sm font-bold">Nova versão disponível</p>
                    <p data-mobile-update-message class="mt-1 text-xs">Atualiza o site para veres as novidades.</p>
                </div>
                <button type="button" data-mobile-update-reload class="min-h-11 shrink-0 rounded-xl bg-emerald-700 px-3 text-xs font-bold text-white transition hover:bg-emerald-800 sm:px-4 sm:text-sm">Atualizar site</button>
            </div>
            <div data-mobile-update-progress hidden class="mt-3">
                <div class="mb-1 flex justify-between text-xs font-semibold">
                    <span class="flex items-center gap-2"><span data-mobile-update-spinner hidden aria-hidden="true" class="mobile-update-spinner size-3 rounded-full border-2 border-emerald-300 border-t-emerald-700 dark:border-emerald-800 dark:border-t-emerald-300"></span>Etapas da atualização</span>
                    <span data-mobile-update-percent aria-hidden="true" class="tabular-nums">0%</span>
                </div>
                <div data-mobile-update-bar role="progressbar" aria-label="Etapas da atualização" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" class="h-2 overflow-hidden rounded-full bg-emerald-200 dark:bg-emerald-900">
                    <div data-mobile-update-fill class="mobile-update-fill relative h-full overflow-hidden rounded-full bg-emerald-600" style="width: 0%"></div>
                </div>
            </div>
        </div>

        <nav class="grid grid-cols-2 gap-1 rounded-2xl border border-zinc-200/70 bg-white/75 p-1 shadow-sm dark:border-zinc-800 dark:bg-zinc-900" aria-label="Navegação móvel">
            <button type="button" x-on:click="tab = 'quick'" x-bind:aria-current="tab === 'quick' ? 'page' : null" x-bind:class="tab === 'quick' ? 'bg-emerald-700 text-white shadow-sm dark:bg-emerald-600' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800'" class="flex min-h-12 items-center justify-center gap-2 rounded-xl px-2 py-2 text-xs font-bold transition sm:text-sm"><flux:icon name="bolt" class="size-4 shrink-0" /> Registo rápido</button>
            <button type="button" x-on:click="tab = 'summary'; $dispatch('mobile-summary-requested')" x-bind:aria-current="tab === 'summary' ? 'page' : null" x-bind:class="tab === 'summary' ? 'bg-emerald-700 text-white shadow-sm dark:bg-emerald-600' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800'" class="flex min-h-12 items-center justify-center gap-2 rounded-xl px-2 py-2 text-xs font-bold transition sm:text-sm"><flux:icon name="chart-bar-square" class="size-4 shrink-0" /> Resumo da conta</button>
        </nav>

        <div x-show="tab === 'quick'" class="space-y-5">
        <section class="space-y-3" aria-labelledby="mobile-shortcuts-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">Começa aqui</p>
                    <h2 id="mobile-shortcuts-title" class="mt-0.5 text-xl font-black tracking-tight">Atalhos</h2>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">O que precisas, a um toque.</p>
                </div>
                <livewire:mobile-shortcut-settings />
            </div>

            <div class="grid grid-cols-2 gap-2 sm:gap-3" x-data>
                @forelse($visibleShortcuts as $key => $shortcut)
                    @if($key === '_divider')
                        <hr class="col-span-2 my-2 border-zinc-200 dark:border-zinc-800">
                        @continue
                    @endif
                    @php($detail = $shortcutDetails[$key])
                    @if(in_array($key, $disabledShortcuts, true))
                        <button type="button" data-shortcut="{{ $key }}" disabled class="{{ $cardClass }} cursor-not-allowed opacity-60">
                    @elseif(isset($detail['route']))
                        <a href="{{ route($detail['route']) }}" @if($key === 'calendar') x-data="{ openingCalendar: false }" x-on:click="openingCalendar = true" @endif class="{{ $cardClass }}">
                    @else
                        <button
                            type="button"
                            @if($detail['action'] === 'investments')
                                x-on:click="$dispatch('open-mobile-investment-actions')"
                            @else
                                x-on:click="$dispatch('mobile-request-action', { action: @js($detail['action']), label: @js($shortcut['label']) })"
                            @endif
                            aria-haspopup="dialog"
                            class="{{ $cardClass }}"
                        >
                    @endif
                        <span class="flex w-full items-start justify-between gap-2" aria-hidden="true">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl {{ $detail['color'] }}">
                                <flux:icon :name="$detail['icon']" class="size-5" />
                            </span>
                            @unless(in_array($key, $disabledShortcuts, true))
                                <flux:icon name="arrow-up-right" class="size-4 text-zinc-400 transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 dark:text-zinc-500" />
                            @endunless
                        </span>
                        <span class="mt-4 min-w-0 break-words">
                            <span class="block text-sm font-bold leading-snug">{{ $shortcut['label'] }}</span>
                            <span class="mt-1 block text-xs leading-snug text-zinc-600 dark:text-zinc-400">{{ in_array($key, $disabledShortcuts, true) ? 'Indisponível no acesso móvel' : $detail['detail'] }}</span>
                            @if($key === 'calendar')
                                <span x-cloak x-show="openingCalendar" role="status" class="mt-2 block text-xs font-bold text-emerald-700 dark:text-emerald-400">A abrir calendário…</span>
                            @endif
                        </span>
                    @if(isset($detail['route']) && ! in_array($key, $disabledShortcuts, true))
                        </a>
                    @else
                        </button>
                    @endif
                @empty
                    <p class="col-span-2 rounded-2xl border border-dashed border-zinc-300 p-4 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">Usa «Personalizar» para escolher os atalhos a mostrar.</p>
                @endforelse
            </div>
        </section>

        <livewire:mobile-recent-records />
        </div>

        <div x-cloak x-show="tab === 'summary'">
            <livewire:mobile-account-summary />
        </div>
    </main>

    <dialog
        x-data
        x-on:open-mobile-investment-actions.window="$el.showModal()"
        x-on:click.self="$el.close()"
        aria-labelledby="mobile-investment-title"
        class="m-auto w-[calc(100%_-_2rem)] max-w-md rounded-3xl bg-white p-0 text-zinc-900 shadow-xl dark:bg-zinc-900 dark:text-white"
    >
        <div class="space-y-2 p-4">
            <div class="flex items-center justify-between gap-2">
                <h2 id="mobile-investment-title" class="text-xl font-bold">Investimentos</h2>
                <button type="button" x-on:click="$el.closest('dialog').close()" class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800" aria-label="Fechar"><flux:icon name="x-mark" class="size-5" /></button>
            </div>
            <button type="button" x-on:click="$el.closest('dialog').close(); $dispatch('mobile-request-action', { action: 'investment-create', label: 'Novo investimento' })" class="flex min-h-12 w-full items-center gap-3 rounded-xl bg-violet-700 px-4 py-3 text-left text-sm font-bold text-white">
                <flux:icon name="plus" class="size-5 shrink-0" /> Novo investimento
            </button>
            <button type="button" x-on:click="$el.closest('dialog').close(); $dispatch('mobile-request-action', { action: 'investment-upload', label: 'Importar relatório' })" class="flex min-h-12 w-full items-center gap-3 rounded-xl border border-zinc-200 px-4 py-3 text-left text-sm font-semibold dark:border-zinc-700">
                <flux:icon name="arrow-up-tray" class="size-5 shrink-0" /> Importar relatório
            </button>
        </div>
    </dialog>

    <livewire:mobile-quick-actions />

    <script>
        (() => {
            let startY = 0, startX = 0, tracking = false, pullDistance = 0, refreshing = false;
            const threshold = 120;
            const pageIsAtTop = () => {
                const root = document.scrollingElement || document.documentElement;
                return Math.max(window.scrollY || 0, root.scrollTop || 0) <= 1;
            };
            window.addEventListener('touchstart', (event) => {
                if (refreshing || (window.__financeProExpenseModalOpen || document.querySelector?.('dialog[open], [aria-modal="true"]:not([x-cloak]):not([style*="display: none"])')) || event.touches.length !== 1 || !pageIsAtTop() || event.touches[0].clientY > 28) {
                    tracking = false;
                    return;
                }
                startY = event.touches[0].clientY;
                startX = event.touches[0].clientX;
                pullDistance = 0;
                tracking = true;
            }, { passive: true, capture: true });
            window.addEventListener('touchmove', (event) => {
                if (!tracking || event.touches.length !== 1) return;
                const touch = event.touches[0];
                if (Math.abs(touch.clientX - startX) > 55) { tracking = false; return; }
                pullDistance = touch.clientY - startY;
                if (pullDistance < 0 || !pageIsAtTop()) tracking = false;
            }, { passive: true, capture: true });
            window.addEventListener('touchend', () => {
                if (!tracking || refreshing) return;
                tracking = false;
                if ((window.__financeProExpenseModalOpen || document.querySelector?.('dialog[open], [aria-modal="true"]:not([x-cloak]):not([style*="display: none"])')) || pullDistance < threshold || !pageIsAtTop()) return;
                refreshing = true;
                window.location.reload();
            }, { passive: true, capture: true });
            window.addEventListener('touchcancel', () => { tracking = false; pullDistance = 0; }, { passive: true, capture: true });
        })();
    </script>

    <dialog data-mobile-updates aria-labelledby="mobile-updates-title" class="m-0 h-[100dvh] max-h-none w-full max-w-none overflow-y-auto border-0 bg-zinc-50 p-0 text-zinc-900 dark:bg-zinc-950 dark:text-white">
        @include('partials.mobile-updates-content', ['embedded' => true])
    </dialog>

    @livewireScripts
    @fluxScripts
    @include('partials.action-toast')
</body>
</html>
