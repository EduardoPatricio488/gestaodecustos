<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#10b981">
    <meta name="robots" content="noindex,nofollow">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=20261114-5">
    <title>{{ config('app.name', 'Finance Pro AI') }} — Novidades</title>
    @include('partials.theme')
    @vite('resources/css/app.css')
</head>
<body class="min-h-[100dvh] bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-white">
    <main class="mx-auto max-w-xl px-4 pb-8 pt-6 sm:px-6" style="padding-top: max(1.5rem, env(safe-area-inset-top)); padding-bottom: max(2rem, env(safe-area-inset-bottom))">
        <header class="overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-900 p-6 text-white shadow-xl shadow-emerald-950/15">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Atualização concluída</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight">O que há de novo</h1>
            <p class="mt-2 text-sm leading-relaxed text-emerald-50/85">A aplicação está atualizada. Descobre as melhorias recentes feitas para ti.</p>
        </header>

        <section class="mt-6 space-y-3" aria-labelledby="updates-title">
            <h2 id="updates-title" class="px-1 text-lg font-bold">Novidades recentes</h2>
            <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Atualizações</p>
                <h3 class="mt-1 font-bold">Novidades depois de atualizar</h3>
                <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">Esta página mostra as melhorias recentes quando atualizas a aplicação. O aviso de uma nova versão é agora verificado mais rapidamente enquanto o mobile está aberto.</p>
            </article>
            <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">Registo rápido</p>
                <h3 class="mt-1 font-bold">Nova assinatura no mobile</h3>
                <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">Cria uma assinatura ou um passe mensal sem sair da aplicação móvel.</p>
            </article>
            <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <p class="text-xs font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400">Contas bancárias</p>
                <h3 class="mt-1 font-bold">Banco mais acessível</h3>
                <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">Cria ou edita uma conta bancária no mobile e importa um comprovativo de IBAN.</p>
            </article>
        </section>

        <a href="{{ route('mobile.home') }}" class="mt-6 flex min-h-12 items-center justify-center rounded-2xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500">
            Continuar para a aplicação
        </a>
    </main>
</body>
</html>
