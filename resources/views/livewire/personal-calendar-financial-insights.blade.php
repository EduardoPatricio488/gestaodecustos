<p class="text-sm font-bold text-zinc-500 sm:text-base dark:text-zinc-400">Previsão para todo o mês de {{ $currentMonthName }} e balanço anual</p>
<div class="calendar-financial-insights grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 !mb-0">
    <div class="rounded-3xl border border-emerald-100 bg-white p-5 shadow-sm dark:border-emerald-900/50 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <div class="rounded-2xl bg-emerald-500/10 p-3 text-emerald-600 dark:text-emerald-400">
                <flux:icon name="arrow-down-left" class="size-5" />
            </div>
            <div>
                <h4 class="text-[10px] font-black uppercase tracking-widest text-zinc-400">Entradas previstas no mês</h4>
                <p class="mt-1 text-xl font-black tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($monthlyFinanceInsights['received'], 2, ',', '.') }} €</p>
            </div>
        </div>
        <p class="mt-3 text-[10px] font-semibold text-zinc-400">Receitas, salários, subsídio e valores a receber no mês</p>
    </div>

    <div class="rounded-3xl border border-red-100 bg-white p-5 shadow-sm dark:border-red-900/50 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <div class="rounded-2xl bg-red-500/10 p-3 text-red-500">
                <flux:icon name="arrow-up-right" class="size-5" />
            </div>
            <div>
                <h4 class="text-[10px] font-black uppercase tracking-widest text-zinc-400">Saídas previstas no mês</h4>
                <p class="mt-1 text-xl font-black tabular-nums text-red-500">{{ number_format($monthlyFinanceInsights['spent'], 2, ',', '.') }} €</p>
            </div>
        </div>
        <p class="mt-3 text-[10px] font-semibold text-zinc-400">Despesas, assinaturas e parcelas do mês</p>
        @if($monthlyFinanceInsights['has_unknown_subscriptions'])
            <p class="mt-1 text-[10px] font-semibold text-amber-700 dark:text-amber-400">Assinaturas sem ciclo ou data definidos não entram na previsão.</p>
        @endif
        <p class="mt-1 text-[10px] font-semibold text-zinc-500 dark:text-zinc-400">
            Despesas registadas:
            @if($this->expenseComparison['difference'] > 0)
                +{{ number_format($this->expenseComparison['difference'], 2, ',', '.') }} € face ao mês anterior
            @elseif($this->expenseComparison['difference'] < 0)
                −{{ number_format(abs($this->expenseComparison['difference']), 2, ',', '.') }} € face ao mês anterior
            @else
                Igual ao mês anterior
            @endif
            ({{ number_format($this->expenseComparison['previous'], 2, ',', '.') }} €)
        </p>
    </div>

    <div class="rounded-3xl border border-indigo-100 bg-white p-5 shadow-sm dark:border-indigo-900/50 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <div class="rounded-2xl bg-indigo-500/10 p-3 text-indigo-600 dark:text-indigo-400">
                <flux:icon name="scale" class="size-5" />
            </div>
            <div>
                <h4 class="text-[10px] font-black uppercase tracking-widest text-zinc-400">Saldo previsto do mês</h4>
                <p class="mt-1 text-xl font-black tabular-nums {{ $monthlyFinanceInsights['balance'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : ($monthlyFinanceInsights['balance'] < 0 ? 'text-red-500' : 'text-zinc-400') }}">{{ number_format($monthlyFinanceInsights['balance'], 2, ',', '.') }} €</p>
            </div>
        </div>
        <p class="mt-3 text-[10px] font-semibold text-zinc-400">Entradas previstas menos saídas previstas</p>
    </div>

    @if($mobileCalendar)
        <livewire:personal-calendar :annual-only="true" :year="$year" lazy :key="'mobile-calendar-annual-'.$year" />
    @else
        @include('livewire.personal-calendar-annual-card')
    @endif
</div>
