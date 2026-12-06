<div class="rounded-3xl border border-amber-100 bg-white p-5 shadow-sm dark:border-amber-900/50 dark:bg-zinc-900">
    <div class="flex items-center gap-3">
        <div class="rounded-2xl bg-amber-500/10 p-3 text-amber-600 dark:text-amber-400">
            <flux:icon name="scale" class="size-5" />
        </div>
        <div class="min-w-0">
            <h4 class="text-[10px] font-black uppercase tracking-widest text-zinc-400">Balanço do ano {{ $year }}</h4>
            <p class="mt-1 text-xl font-black tabular-nums {{ $annualFinanceInsights['balance'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($annualFinanceInsights['balance'] < 0 ? 'text-red-500' : 'text-zinc-400') }}">{{ number_format($annualFinanceInsights['balance'], 2, ',', '.') }} €</p>
        </div>
    </div>
    <p class="mt-3 text-[10px] font-semibold text-zinc-400">Entradas menos saídas de janeiro a dezembro, incluindo previsões</p>
    @if($annualFinanceInsights['has_unknown_subscriptions'])
        <p class="mt-1 text-[10px] font-semibold text-amber-700 dark:text-amber-400">Assinaturas sem ciclo ou data definidos não entram na previsão.</p>
    @endif
</div>
