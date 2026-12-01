<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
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
    @vite('resources/css/app.css')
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
            'bank' => ['route' => 'hub.banco', 'icon' => 'building-library', 'detail' => 'Ver contas bancárias', 'color' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
            'goal' => ['action' => 'goal', 'icon' => 'flag', 'detail' => 'Definir meta', 'color' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200'],
            'reminder' => ['action' => 'reminder', 'icon' => 'bell', 'detail' => 'Marcar aviso', 'color' => 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'],
            'subscription' => ['action' => 'subscription', 'icon' => 'credit-card', 'detail' => 'Registar custo recorrente', 'color' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
            'fitness' => ['route' => 'hub.fitness', 'icon' => 'heart', 'detail' => 'Ver atividade física', 'color' => 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200'],
            'calendar' => ['route' => 'hub.calendar', 'icon' => 'calendar-days', 'detail' => 'Ver agenda', 'color' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
            'connect' => ['route' => 'social.hub', 'icon' => 'users', 'detail' => 'Comunidade e partilha', 'color' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
        ];
        $disabledShortcuts = ['bank', 'fitness', 'calendar', 'connect', 'subscription'];
        $visibleShortcuts = collect($shortcuts)
            ->filter(fn ($shortcut, $key) => $shortcut['enabled'] && (! $user->isViewer() || isset($shortcutDetails[$key]['route'])))
            ->sortBy('order');
        if ($divider['enabled'] && $visibleShortcuts->contains(fn ($item) => $item['order'] < $dividerOrder)
            && $visibleShortcuts->contains(fn ($item) => $item['order'] > $dividerOrder)) {
            $visibleShortcuts->put('_divider', ['order' => $dividerOrder]);
            $visibleShortcuts = $visibleShortcuts->sortBy('order');
        }
        $cardClass = 'flex min-h-24 min-w-0 flex-col items-start gap-2 rounded-2xl border border-zinc-200 bg-white p-3 text-left shadow-sm transition active:scale-[.98] hover:border-emerald-500 dark:border-zinc-800 dark:bg-zinc-900 sm:flex-row sm:items-center sm:gap-3 sm:p-4';
    @endphp

    <main class="mobile-main mx-auto w-full max-w-2xl space-y-5">
        <header class="relative flex min-w-0 items-center justify-between gap-3 rounded-3xl bg-zinc-950 px-4 py-4 text-white dark:border dark:border-zinc-800 sm:px-6">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-emerald-300">{{ config('app.name', 'Finance Pro AI') }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight">Registo rápido</h1>
            </div>
            <div
                x-data="{ open: false, dark: document.documentElement.classList.contains('dark') }"
                x-on:finance-pro-theme-changed.window="dark = $event.detail.dark"
                x-on:click.outside="open = false"
                x-on:keydown.escape.stop="if (open) { open = false; $refs.account.focus() }"
            >
                <button type="button" x-ref="account" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="mobile-account" aria-label="Conta e apresentação" class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/10 hover:bg-white/20">
                    <flux:icon name="user-circle" class="size-6" />
                </button>
                <div id="mobile-account" x-cloak x-show="open" class="absolute inset-x-3 top-full z-50 mt-2 rounded-2xl border border-zinc-200 bg-white p-2 text-zinc-900 shadow-xl dark:border-zinc-700 dark:bg-zinc-900 dark:text-white sm:left-auto sm:right-4 sm:w-64">
                    <p class="break-words px-3 py-2 text-sm font-semibold">{{ $user->name }}</p>
                    <button type="button" x-on:click="window.FinanceProTheme.toggleTheme()" class="min-h-11 w-full rounded-xl px-3 py-2 text-left text-sm font-semibold hover:bg-zinc-100 dark:hover:bg-zinc-800" x-text="dark ? 'Mudar para tema claro' : 'Mudar para tema escuro'"></button>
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
        </header>

        <section class="space-y-2" aria-labelledby="mobile-shortcuts-title">
            <div class="flex flex-wrap items-center justify-between gap-1">
                <h2 id="mobile-shortcuts-title" class="text-lg font-bold">Atalhos</h2>
                <livewire:mobile-shortcut-settings />
            </div>

            <div class="grid grid-cols-2 gap-2 sm:gap-3" x-data>
                @forelse($visibleShortcuts as $key => $shortcut)
                    @if($key === '_divider')
                        <hr class="col-span-2 my-1 border-zinc-200 dark:border-zinc-800">
                        @continue
                    @endif
                    @php($detail = $shortcutDetails[$key])
                    @if(in_array($key, $disabledShortcuts, true))
                        <button type="button" data-shortcut="{{ $key }}" disabled class="{{ $cardClass }} cursor-not-allowed opacity-60">
                    @elseif(isset($detail['route']))
                        <a href="{{ route($detail['route']) }}" class="{{ $cardClass }}">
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
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl {{ $detail['color'] }}" aria-hidden="true">
                            <flux:icon :name="$detail['icon']" class="size-5" />
                        </span>
                        <span class="min-w-0 break-words">
                            <span class="block text-sm font-bold leading-snug">{{ $shortcut['label'] }}</span>
                            <span class="mt-0.5 block text-xs leading-snug text-zinc-600 dark:text-zinc-300">{{ in_array($key, $disabledShortcuts, true) ? 'Indisponível no acesso móvel' : $detail['detail'] }}</span>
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

    <div
        x-data="{ notice: null, timer: null, show(detail) {
            clearTimeout(this.timer);
            this.notice = detail;
            this.timer = setTimeout(() => this.notice = null, detail.actionUrl ? 10000 : 5000);
        }, destroy() { clearTimeout(this.timer) } }"
        x-on:toast.window="if ($event.detail?.text) show($event.detail)"
        class="pointer-events-none fixed inset-x-0 bottom-0 z-[100100] mx-auto w-full max-w-md px-4 pb-[max(1rem,env(safe-area-inset-bottom))]"
    >
        <div x-cloak x-show="notice" class="pointer-events-auto flex items-start gap-3 rounded-2xl border border-zinc-200 bg-white p-3 text-sm text-zinc-900 shadow-xl dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            <div class="min-w-0 flex-1">
                <p role="status" class="break-words font-semibold" x-text="notice?.text"></p>
                <a x-show="notice?.actionUrl" x-bind:href="notice?.actionUrl || null" class="inline-flex min-h-11 items-center font-bold text-emerald-800 underline dark:text-emerald-300" x-text="notice?.actionLabel || 'Ver registo'"></a>
            </div>
            <button type="button" x-on:click="notice = null" aria-label="Fechar aviso" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800"><flux:icon name="x-mark" class="size-5" /></button>
        </div>
    </div>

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

    @livewireScripts
    @fluxScripts
</body>
</html>
