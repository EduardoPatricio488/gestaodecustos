<div x-data x-on:calendar-risk-refresh.window="$wire.$refresh()">
    @if($risk)
        <div class="p-4 rounded-2xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/50">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-3">
                        <div class="size-2.5 rounded-full shrink-0 bg-indigo-600"></div>
                        <span class="text-sm font-bold text-indigo-700 dark:text-indigo-300">Dia de risco</span>
                    </div>
                    <span class="ml-5 mt-1 block text-[10px] font-medium text-indigo-600 dark:text-indigo-400">Saldo projetado acumulado negativo</span>
                </div>
                <span class="text-sm font-black tabular-nums text-indigo-700 dark:text-indigo-300">
                    −{{ number_format(abs($risk['projected_balance']), 2, ',', '.') }}€
                </span>
            </div>
        </div>
    @endif
</div>
