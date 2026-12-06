<div class="mx-auto max-w-xl px-4 pb-8 pt-6 sm:px-6" style="padding-top: max(1.5rem, env(safe-area-inset-top)); padding-bottom: max(2rem, env(safe-area-inset-bottom))">
    <header class="overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-900 p-6 text-white shadow-xl shadow-emerald-950/15">
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Atualização concluída</p>
        <h1 id="mobile-updates-title" @if($embedded) tabindex="-1" autofocus @endif class="mt-3 text-3xl font-black tracking-tight">O que há de novo</h1>
        <p class="mt-2 text-sm leading-relaxed text-emerald-50/85">A aplicação está atualizada. Descobre as melhorias recentes feitas para ti.</p>
    </header>

    <section class="mt-6 space-y-3" aria-labelledby="updates-title">
        <h2 id="updates-title" class="px-1 text-lg font-bold">Novidades recentes</h2>
        <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Mobile</p>
            <h3 class="mt-1 font-bold">Um arranque mais claro</h3>
            <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">Ao reabrir a aplicação, um ecrã de carregamento acompanha a preparação da tua conta.</p>
        </article>
        <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Notificações</p>
            <h3 class="mt-1 font-bold">Balanço diário no telemóvel</h3>
            <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">No menu do perfil, ativa o aviso das 18h ou envia o balanço de hoje para o teu telemóvel.</p>
        </article>
        <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Mobile</p>
            <h3 class="mt-1 font-bold">Regresso mais rápido à aplicação</h3>
            <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">Depois de veres as novidades, continua para a aplicação sem voltar a carregar a página.</p>
        </article>
        <article class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Atualizações</p>
            <h3 class="mt-1 font-bold">Atualização mais dinâmica</h3>
            <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">A barra e a percentagem avançam em conjunto nas etapas da atualização. Esta página mostra as melhorias recentes depois de atualizar.</p>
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

    @if($embedded)
        <button type="button" data-mobile-updates-close class="mt-6 flex min-h-12 w-full items-center justify-center rounded-2xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500">
            Continuar para a aplicação
        </button>
    @else
        <a href="{{ route('mobile.home') }}" data-mobile-updates-link class="mt-6 flex min-h-12 items-center justify-center rounded-2xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500">
            Continuar para a aplicação
        </a>
        <p data-mobile-updates-status role="status" class="mt-3 text-center text-sm text-zinc-600 dark:text-zinc-300"></p>
    @endif
</div>
