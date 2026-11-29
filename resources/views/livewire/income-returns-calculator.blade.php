<div class="mx-auto max-w-screen-2xl space-y-7 px-4 py-6 sm:px-6 lg:px-10">
    <section class="relative overflow-hidden rounded-[2rem] bg-slate-950 p-6 text-white shadow-2xl sm:p-9">
        <div class="pointer-events-none absolute -right-20 -top-24 size-80 rounded-full bg-indigo-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-28 left-1/3 size-72 rounded-full bg-cyan-400/10 blur-3xl"></div>
        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-3xl">
                <a href="{{ $linkedIncomeId ? route('hub.incomes.fixed.show', $linkedIncomeId) : route('hub.incomes') }}" class="mb-5 inline-flex items-center gap-2 text-xs font-bold text-slate-300 transition hover:text-white">← Voltar aos rendimentos</a>
                <p class="text-[10px] font-black uppercase tracking-[.24em] text-cyan-300">Finance Pro IA · Simulação avançada</p>
                <h1 class="mt-2 text-3xl font-black tracking-tight sm:text-4xl">Calculadora Inteligente de Rendimentos</h1>
                <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">Simula rendimentos, salários, subsídios e diferentes cenários financeiros, com resultados detalhados por dia, semana, mês e ano.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="clearFields" class="rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-xs font-bold text-white transition hover:bg-white/10">Limpar campos</button>
                <button type="button" wire:click="resetDefaults" class="rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-xs font-bold text-white transition hover:bg-white/10">Repor valores</button>
                <button type="button" wire:click="saveSimulation" wire:loading.attr="disabled" class="rounded-xl bg-indigo-500 px-5 py-3 text-xs font-black text-white shadow-lg shadow-indigo-950/30 transition hover:bg-indigo-400 disabled:opacity-50">Guardar simulação</button>
            </div>
        </div>
        @if($feedback)
            <div class="relative mt-5 rounded-xl border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-xs font-semibold text-emerald-100">{{ $feedback }}</div>
        @endif
        @error('inputs.name') <p class="relative mt-2 text-xs text-rose-300">{{ $message }}</p> @enderror
    </section>

    @if($linkedIncomeId)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-900 dark:border-indigo-900/50 dark:bg-indigo-950/30 dark:text-indigo-200">
            <span>Esta simulação está associada a um rendimento fixo. Os dados originais não serão alterados.</span>
            <button type="button" wire:click="unlinkRecurringIncome" class="font-black underline underline-offset-2">Desassociar</button>
        </div>
    @endif

    @if(!empty($results['error']))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-200">Os valores introduzidos precisam de correção: {{ $results['error'] }} Os resultados apresentados abaixo são temporários e usam os valores iniciais.</div>
    @endif
    @error('inputs') <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">{{ $message }}</div> @enderror
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(330px,.65fr)]">
            <div class="space-y-6">
                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
                    <div class="mb-5 flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-2xl bg-indigo-100 text-xl dark:bg-indigo-950">💶</span>
                        <div><h2 class="text-lg font-black">1. Dados principais do rendimento</h2><p class="text-xs text-zinc-500">Define o valor de referência e o teu horário de trabalho.</p></div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500 sm:col-span-2">Nome da simulação
                            <input type="text" maxlength="120" wire:model.live.debounce.300ms="inputs.name" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 text-sm font-semibold text-zinc-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">O valor introduzido é
                            <select wire:model.live="inputs.salary_input_type" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 text-sm font-semibold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                <option value="gross">Salário bruto</option><option value="net">Salário líquido conhecido</option>
                            </select>
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Pagamentos anuais
                            <select wire:model.live="inputs.annual_payments" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 text-sm font-semibold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                <option value="14">14 pagamentos</option><option value="12">12 pagamentos</option>
                            </select>
                            <span class="mt-1 block text-[10px] font-normal text-zinc-400">14 = 12 salários + férias e Natal. 12 = 12 salários, sem subsídios adicionais.</span>
                        </label>
                        @if(($inputs['salary_input_type'] ?? 'gross') === 'gross')
                            <label class="text-xs font-bold text-zinc-500">Salário bruto mensal (€)
                                <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="inputs.salary_gross_monthly" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold tabular-nums text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            </label>
                            <label class="text-xs font-bold text-zinc-500">Salário bruto anual (€) · opcional
                                <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="inputs.salary_gross_annual" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold tabular-nums text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            </label>
                        @else
                            <label class="text-xs font-bold text-zinc-500 sm:col-span-2">Salário líquido mensal conhecido (€)
                                <input type="number" min="0" step="0.01" wire:model.live.debounce.300ms="inputs.salary_net_monthly" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold tabular-nums text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                <span class="mt-1 block text-[10px] font-normal text-zinc-400">O bruto é estimado a partir das retenções configuradas.</span>
                            </label>
                        @endif
                        <label class="text-xs font-bold text-zinc-500">Dias de trabalho por mês
                            <input type="number" min="1" max="31" step="1" wire:model.live="inputs.working_days_month" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Dias de trabalho por ano
                            <input type="number" min="1" max="366" step="1" wire:model.live="inputs.working_days_year" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Horas de trabalho por dia
                            <input type="number" min=".25" max="24" step=".25" wire:model.live="inputs.hours_day" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Horas de trabalho por semana
                            <input type="number" min=".25" max="168" step=".25" wire:model.live="inputs.hours_week" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
                    <div class="mb-5 flex items-center gap-3"><span class="flex size-10 items-center justify-center rounded-2xl bg-violet-100 text-xl dark:bg-violet-950">🧩</span><div><h2 class="text-lg font-black">2. Componentes salariais</h2><p class="text-xs text-zinc-500">Subsídios, duodécimos, prémios e outros complementos.</p></div></div>
                    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500">Valor bruto do subsídio de férias (€)
                            <input type="number" min="0" step="0.01" wire:model.live="inputs.vacation_subsidy_gross" {{ (int) ($inputs['annual_payments'] ?? 14) === 12 ? 'disabled' : '' }} class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            <span class="mt-1 block text-[10px] font-normal text-zinc-400">0 € = igual ao salário base.</span>
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Valor bruto do subsídio de Natal (€)
                            <input type="number" min="0" step="0.01" wire:model.live="inputs.christmas_subsidy_gross" {{ (int) ($inputs['annual_payments'] ?? 14) === 12 ? 'disabled' : '' }} class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                            <span class="mt-1 block text-[10px] font-normal text-zinc-400">0 € = igual ao salário base.</span>
                        </label>
                    </div>
                    <div class="rounded-2xl border border-zinc-100 p-4 dark:border-zinc-800">
                        <label class="flex items-center justify-between gap-4 text-sm font-black"><span>Ativar duodécimos</span><input type="checkbox" wire:model.live="inputs.duodecimos_enabled" {{ (int) ($inputs['annual_payments'] ?? 14) === 12 ? 'disabled' : '' }} class="size-5 rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40"></label>
                        @if((int) ($inputs['annual_payments'] ?? 14) === 12)
                            <p class="mt-2 text-[10px] text-amber-700 dark:text-amber-300">Com 12 pagamentos anuais, esta simulação não considera subsídios separados nem duodécimos. Seleciona 14 pagamentos para distribuir os subsídios.</p>
                        @endif
                        @if($inputs['duodecimos_enabled'] ?? false)
                            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <label class="text-xs font-bold text-zinc-500">Subsídio de férias em duodécimos (%)
                                    <input type="number" min="0" max="100" step="1" wire:model.live="inputs.vacation_duodecimos_percent" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                </label>
                                <label class="text-xs font-bold text-zinc-500">Subsídio de Natal em duodécimos (%)
                                    <input type="number" min="0" max="100" step="1" wire:model.live="inputs.christmas_duodecimos_percent" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                                </label>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2 text-[10px]">
                                <p class="rounded-lg bg-violet-50 p-2 text-violet-800 dark:bg-violet-950/30 dark:text-violet-200">Férias: <strong>{{ number_format($results['vacation_duodecimos_monthly'],2,',',' ') }} € / mês</strong></p>
                                <p class="rounded-lg bg-violet-50 p-2 text-violet-800 dark:bg-violet-950/30 dark:text-violet-200">Natal: <strong>{{ number_format($results['christmas_duodecimos_monthly'],2,',',' ') }} € / mês</strong></p>
                            </div>
                            <p class="mt-2 text-[11px] text-violet-700 dark:text-violet-300">Total mensal em duodécimos: {{ number_format($results['monthly_duodecimos'],2,',',' ') }} €.</p>
                            <p class="mt-2 text-[10px] text-zinc-500">Ainda pagos separadamente — Férias: {{ number_format($results['separate_vacation_subsidy'],2,',',' ') }} € · Natal: {{ number_format($results['separate_christmas_subsidy'],2,',',' ') }} €.</p>
                        @else
                            @if((int) ($inputs['annual_payments'] ?? 14) === 14)
                                <div class="mt-3 grid grid-cols-2 gap-2 text-[10px]">
                                    <p class="rounded-lg bg-zinc-50 p-2 text-zinc-600 dark:bg-zinc-950 dark:text-zinc-300">Subsídio de férias: <strong>{{ number_format($results['separate_vacation_subsidy'],2,',',' ') }} €</strong></p>
                                    <p class="rounded-lg bg-zinc-50 p-2 text-zinc-600 dark:bg-zinc-950 dark:text-zinc-300">Subsídio de Natal: <strong>{{ number_format($results['separate_christmas_subsidy'],2,',',' ') }} €</strong></p>
                                </div>
                                <p class="mt-2 text-[11px] text-zinc-400">Os subsídios são pagos separadamente.</p>
                            @else
                                <p class="mt-2 text-[11px] text-zinc-400">Com 12 pagamentos anuais, não estão configurados subsídios adicionais.</p>
                            @endif
                        @endif
                    </div>
                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500">Prémio mensal (% do salário)
                            <input type="number" min="0" max="500" step=".01" wire:model.live="inputs.bonus_percent" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Outros rendimentos mensais (€)
                            <input type="number" min="0" step=".01" wire:model.live="inputs.other_monthly_income" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
                    <div class="mb-5 flex items-center gap-3"><span class="flex size-10 items-center justify-center rounded-2xl bg-amber-100 text-xl dark:bg-amber-950">🍽️</span><div><h2 class="text-lg font-black">3. Subsídio de alimentação</h2><p class="text-xs text-zinc-500">Separado do salário base e calculado pelos dias efetivos.</p></div></div>
                    <label class="flex items-center justify-between gap-4 text-sm font-black"><span>Incluir nos totais</span><input type="checkbox" wire:model.live="inputs.meal_include" class="size-5 rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500"></label>
                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500">Valor diário (€)
                            <input type="number" min="0" step=".01" wire:model.live="inputs.meal_daily" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Método de pagamento
                            <select wire:model.live="inputs.meal_payment" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 text-sm font-semibold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white"><option value="card">Cartão de refeição</option><option value="cash">Dinheiro</option></select>
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Dias pagos por mês
                            <input type="number" min="0" max="31" wire:model.live="inputs.meal_days_month" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Dias pagos por ano
                            <input type="number" min="0" max="366" wire:model.live="inputs.meal_days_year" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        </label>
                    </div>
                    <div class="mt-4 grid grid-cols-3 gap-2">
                        <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Diário</p><p class="mt-1 text-sm font-black">{{ number_format($results['meal_daily'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Mensal</p><p class="mt-1 text-sm font-black">{{ number_format($results['meal_monthly'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Anual</p><p class="mt-1 text-sm font-black">{{ number_format($results['meal_annual'],2,',',' ') }} €</p></div>
                    </div>
                    @if($results['meal_exemption_known'])
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-950/20"><p class="text-[9px] font-bold uppercase text-emerald-700 dark:text-emerald-300">Parcela isenta / mês</p><p class="mt-1 text-sm font-black">{{ number_format($results['meal_exempt_monthly'],2,',',' ') }} €</p></div>
                            <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Parcela tributável / mês</p><p class="mt-1 text-sm font-black">{{ number_format($results['meal_taxable_monthly'],2,',',' ') }} €</p></div>
                        </div>
                        <p class="mt-2 text-[10px] text-zinc-500">Parcela tributável estimada no ano: <strong>{{ number_format($results['meal_taxable_annual'],2,',',' ') }} €</strong>.</p>
                        <p class="mt-3 text-[10px] leading-5 text-zinc-500">Limites de isenção de 2026 considerados conforme o método de pagamento. O excedente diário é tratado como parcela tributável.</p>
                    @else
                        <p class="mt-3 rounded-xl bg-amber-50 p-3 text-[10px] leading-5 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">Os limites legais de isenção do subsídio de alimentação para {{ $inputs['tax_year'] }} não estão configurados. A calculadora não classifica o valor como isento nem aplica tabelas fiscais automáticas para este ano.</p>
                    @endif
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
                    <div class="mb-5 flex items-center gap-3"><span class="flex size-10 items-center justify-center rounded-2xl bg-cyan-100 text-xl dark:bg-cyan-950">％</span><div><h2 class="text-lg font-black">4. Percentagens e cenários de aumento</h2><p class="text-xs text-zinc-500">Aplica aumentos, reduções e prémios sem alterar o valor original.</p></div></div>
                    <label class="text-xs font-bold text-zinc-500">Aumento ou redução salarial (%)
                        <input type="number" min="-100" max="500" step=".01" wire:model.live.debounce.300ms="inputs.increase_percent" class="mt-1 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                    </label>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach([5,10,15,-5,-10] as $pct)
                            <button type="button" wire:click="$set('inputs.increase_percent', {{ $pct }})" class="rounded-lg border border-zinc-200 px-3 py-2 text-[10px] font-black transition hover:border-indigo-400 hover:bg-indigo-50 dark:border-zinc-700 dark:hover:bg-indigo-950">{{ $pct > 0 ? '+' : '' }}{{ $pct }}%</button>
                        @endforeach
                    </div>
                    <div class="mt-4 rounded-xl bg-cyan-50 p-4 text-xs text-cyan-950 dark:bg-cyan-950/30 dark:text-cyan-100">Salário base: <strong>{{ number_format($results['base_gross'],2,',',' ') }} €</strong> → após variação: <strong>{{ number_format($results['adjusted_base_gross'],2,',',' ') }} €</strong>.</div>
                    <div class="mt-3 rounded-xl bg-violet-50 p-4 text-xs text-violet-950 dark:bg-violet-950/30 dark:text-violet-100">A percentagem de prémio representa <strong>{{ number_format($results['bonus_monthly'],2,',',' ') }} €</strong> adicionais por mês, antes de retenções.</div>
                    @if((float) ($inputs['increase_percent'] ?? 0) !== 0)
                        <p class="mt-3 rounded-xl bg-cyan-50 p-3 text-xs text-cyan-900 dark:bg-cyan-950/30 dark:text-cyan-100">Com a variação de {{ number_format((float) $inputs['increase_percent'],1,',',' ') }}%, o salário base bruto passa de <strong>{{ number_format($results['base_gross'],2,',',' ') }} €</strong> para <strong>{{ number_format($results['adjusted_base_gross'],2,',',' ') }} €</strong>.</p>
                    @endif
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
                    <div class="mb-5 flex items-center gap-3"><span class="flex size-10 items-center justify-center rounded-2xl bg-rose-100 text-xl dark:bg-rose-950">🧾</span><div><h2 class="text-lg font-black">5. Retenções e descontos</h2><p class="text-xs text-zinc-500">Define o que é calculado automaticamente e o que é uma estimativa manual.</p></div></div>
                    <label class="flex items-center justify-between gap-4 border-b border-zinc-100 py-3 text-xs font-bold dark:border-zinc-800"><span>Segurança Social · estimativa</span><input type="checkbox" wire:model.live="inputs.social_security_enabled" class="size-4 rounded text-indigo-600"></label>
                    <p class="mt-2 text-[10px] text-zinc-400">A taxa inicial de 11% corresponde ao trabalhador por conta de outrem. Ajusta ou desativa se a situação contributiva for diferente.</p>
                    @if($inputs['social_security_enabled'] ?? false)
                        <div class="grid grid-cols-2 gap-3 py-3">
                            <select wire:model.live="inputs.social_security_mode" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="percent">Percentagem</option><option value="amount">Valor em euros</option></select>
                            <input type="number" min="0" step=".01" wire:model.live="inputs.social_security_value" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950">
                        </div>
                    @endif
                    <label class="flex items-center justify-between gap-4 border-y border-zinc-100 py-3 text-xs font-bold dark:border-zinc-800"><span>IRS</span><input type="checkbox" wire:model.live="inputs.irs_enabled" class="size-4 rounded text-indigo-600"></label>
                    @if($inputs['irs_enabled'] ?? false)
                        <div class="grid grid-cols-2 gap-3 py-3">
                            <select wire:model.live="inputs.irs_mode" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="percent">Percentagem</option><option value="amount">Valor em euros</option></select>
                            <input type="number" min="0" step=".01" wire:model.live="inputs.irs_value" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950">
                        </div>
                    @endif
                    @if($inputs['irs_enabled'] ?? false)
                        <label class="mt-3 flex items-center justify-between gap-4 text-xs font-bold"><span>Usar tabelas automáticas de IRS quando disponíveis</span><input type="checkbox" wire:model.live="inputs.irs_automatic" class="size-4 rounded text-indigo-600"></label>
                    @endif
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500">Ano fiscal
                            <select wire:model.live="inputs.tax_year" class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="2026">2026</option><option value="2027">2027</option><option value="2025">2025</option></select>
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Região fiscal
                            <select wire:model.live="inputs.tax_region" class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="continente">Continente</option><option value="madeira">Madeira</option><option value="acores">Açores</option></select>
                        </label>
                    </div>
                    @if($inputs['irs_automatic'] ?? false)
                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <select wire:model.live="inputs.civil_status" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="solteiro">Não casado</option><option value="casado_1">Casado · único titular</option><option value="casado_2">Casado · dois titulares</option></select>
                            <input type="number" min="0" max="20" wire:model.live="inputs.dependents" placeholder="Dependentes" class="h-10 rounded-xl border-zinc-200 bg-zinc-50 px-3 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        </div>
                        <label class="mt-3 flex items-center gap-2 text-xs font-semibold text-zinc-600 dark:text-zinc-300"><input type="checkbox" wire:model.live="inputs.is_disabled" class="size-4 rounded text-indigo-600"> Pessoa com incapacidade fiscalmente relevante</label>
                        <label class="mt-3 flex items-center gap-2 text-xs font-semibold"><input type="checkbox" wire:model.live="inputs.irs_jovem" class="size-4 rounded text-indigo-600"> Aplicar IRS Jovem (se elegível)</label>
                        <p class="mt-1 text-[10px] text-zinc-400">Confirma a elegibilidade e o ano de benefício. A taxa de isenção depende do ano e dos limites legais.</p>
                        @if($inputs['irs_jovem'] ?? false)
                            <label class="mt-2 block text-xs font-bold text-zinc-500">Ano de benefício IRS Jovem
                                <select wire:model.live="inputs.irs_jovem_year" class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950">@for($y=1;$y<=10;$y++)<option value="{{ $y }}">{{ $y }}.º ano</option>@endfor</select>
                            </label>
                        @endif
                    @endif
                    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="text-xs font-bold text-zinc-500">Outras retenções · modo
                            <select wire:model.live="inputs.other_withholding_mode" class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="amount">Euros</option><option value="percent">Percentagem</option></select>
                            <input type="number" min="0" step=".01" wire:model.live="inputs.other_withholding_value" class="mt-2 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950">
                        </label>
                        <label class="text-xs font-bold text-zinc-500">Outros descontos · modo
                            <select wire:model.live="inputs.other_deductions_mode" class="mt-1 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="amount">Euros</option><option value="percent">Percentagem</option></select>
                            <input type="number" min="0" step=".01" wire:model.live="inputs.other_deductions_value" class="mt-2 h-10 w-full rounded-xl border-zinc-200 bg-zinc-50 px-3 text-sm font-bold dark:border-zinc-700 dark:bg-zinc-950">
                        </label>
                    </div>
                    <p class="mt-4 rounded-xl bg-amber-50 p-3 text-[10px] leading-5 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">Os cálculos automáticos de IRS só são usados para 2026, ano para o qual a aplicação dispõe de tabelas configuradas. Para outros anos, usa uma taxa manual ou deixa a retenção por calcular. IRS Jovem depende da elegibilidade individual e dos limites legais.</p>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="rounded-3xl border border-slate-800 bg-slate-950 p-5 text-white shadow-xl sm:p-6">
                    <div class="flex items-center justify-between"><div><p class="text-[10px] font-black uppercase tracking-[.2em] text-cyan-300">Resultado principal</p><h2 class="mt-1 text-xl font-black">Visão imediata</h2></div><span class="text-2xl">✦</span></div>
                    <p class="mt-5 text-xs text-slate-400">Total mensal estimado, incluindo alimentação</p>
                    <p class="mt-1 text-4xl font-black tracking-tight tabular-nums">{{ number_format($results['monthly_total'],2,',',' ') }} €</p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-white/5 p-3"><p class="text-[9px] uppercase text-slate-400">Salário líquido</p><p class="mt-1 text-lg font-black">{{ number_format($results['monthly_net_salary'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-white/5 p-3"><p class="text-[9px] uppercase text-slate-400">Alimentação</p><p class="mt-1 text-lg font-black">{{ number_format($results['meal_monthly'],2,',',' ') }} €</p></div>
                    </div>
                    <div class="mt-5 space-y-3 border-t border-white/10 pt-4 text-xs">
                        <div class="flex justify-between"><span class="text-slate-400">Salário base bruto</span><strong>{{ number_format($results['adjusted_base_gross'],2,',',' ') }} €</strong></div>
                        <div class="flex justify-between"><span class="text-slate-400">Bruto mensal total</span><strong>{{ number_format($results['monthly_gross'],2,',',' ') }} €</strong></div>
                        <div class="flex justify-between"><span class="text-slate-400">Duodécimos</span><strong>{{ number_format($results['monthly_duodecimos'],2,',',' ') }} €</strong></div>
                        <div class="flex justify-between"><span class="text-slate-400">Prémio e outros rendimentos</span><strong>{{ number_format($results['bonus_monthly'] + $results['other_income_monthly'],2,',',' ') }} €</strong></div>
                        <div class="flex justify-between"><span class="text-slate-400">Segurança Social</span><strong>− {{ number_format($results['social_security_monthly'],2,',',' ') }} €</strong></div>
                        <div class="flex justify-between"><span class="text-slate-400">IRS · {{ $results['irs_label'] }}</span><strong>− {{ number_format($results['irs_monthly'],2,',',' ') }} €</strong></div>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Resultados por período</h2>
                    <p class="mt-1 text-[10px] text-zinc-500">Os valores regulares usam o pagamento mensal e os dias úteis configurados. A média anualizada distribui também os subsídios pelo total de dias e horas trabalhados no ano.</p>
                    <div class="mt-4 space-y-3">
                        @foreach([
                            ['Por hora', 'hourly_gross', 'hourly_net', 'hourly_additional'],
                            ['Por dia de trabalho', 'daily_gross', 'daily_net', 'meal_daily'],
                            ['Por semana', 'weekly_gross', 'weekly_net', 'meal_weekly'],
                            ['Por mês', 'monthly_gross', 'monthly_net_salary', 'meal_monthly'],
                            ['Por ano', 'annual_gross', 'annual_net_salary', 'annual_meal'],
                        ] as $period)
                            <div class="rounded-2xl border border-zinc-100 p-3 dark:border-zinc-800">
                                <p class="text-[10px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-300">{{ $period[0] }}</p>
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <div><p class="text-[9px] text-zinc-400">Bruto</p><p class="text-sm font-black tabular-nums">{{ number_format($results[$period[1]],2,',',' ') }} €</p></div>
                                    <div><p class="text-[9px] text-zinc-400">Líquido estimado</p><p class="text-sm font-black tabular-nums text-emerald-600">{{ number_format($results[$period[2]],2,',',' ') }} €</p></div>
                                </div>
                                @if($period[3])<p class="mt-2 text-[10px] text-zinc-500">{{ in_array($period[3], ['meal_daily','meal_weekly','meal_monthly','annual_meal'], true) ? 'Subsídio de alimentação' : 'Valor adicional' }}: {{ number_format($results[$period[3]],2,',',' ') }} €</p>@endif
                                @if($period[0] === 'Por hora')
                                    <p class="mt-2 text-[9px] text-zinc-400">Média anual por hora: {{ number_format($results['annualized_hourly_gross'],2,',',' ') }} € brutos · {{ number_format($results['annualized_hourly_net'],2,',',' ') }} € líquidos estimados · {{ number_format($results['annualized_hourly_additional'],2,',',' ') }} € adicionais</p>
                                @elseif($period[0] === 'Por dia de trabalho')
                                    <p class="mt-2 text-[9px] text-zinc-400">Média anual por dia trabalhado: {{ number_format($results['annualized_daily_gross'],2,',',' ') }} € brutos · {{ number_format($results['annualized_daily_net'],2,',',' ') }} € líquidos estimados</p>
                                @elseif($period[0] === 'Por semana')
                                    <p class="mt-2 text-[9px] text-zinc-400">Média anual por semana de trabalho: {{ number_format($results['annualized_weekly_gross'],2,',',' ') }} € brutos · {{ number_format($results['annualized_weekly_net'],2,',',' ') }} € líquidos estimados</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 rounded-xl bg-violet-50 p-3 dark:bg-violet-950/20"><p class="text-[10px] font-bold text-violet-800 dark:text-violet-200">Subsídios de férias e Natal · total bruto anual</p><p class="mt-1 text-lg font-black text-violet-900 dark:text-violet-100">{{ number_format($results['annual_subsidies'],2,',',' ') }} €</p></div>
                    <div class="mt-4 rounded-xl bg-emerald-50 p-3 dark:bg-emerald-950/20"><p class="text-[10px] font-bold text-emerald-800 dark:text-emerald-200">Total anual recebido</p><p class="mt-1 text-2xl font-black text-emerald-900 dark:text-emerald-100">{{ number_format($results['annual_total'],2,',',' ') }} €</p></div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Prémios anuais</p><p class="mt-1 text-sm font-black">{{ number_format($results['annual_bonus'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Outros rendimentos anuais</p><p class="mt-1 text-sm font-black">{{ number_format($results['annual_other_income'],2,',',' ') }} €</p></div>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Total diário</p><p class="mt-1 text-base font-black">{{ number_format($results['daily_total'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Total semanal</p><p class="mt-1 text-base font-black">{{ number_format($results['weekly_total'],2,',',' ') }} €</p></div>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Distribuição mensal</h2>
                    @php
                        $parts = [
                            ['Salário base', max(0, $results['adjusted_base_gross']), 'bg-indigo-500'],
                            ['Duodécimos', max(0, $results['monthly_duodecimos']), 'bg-violet-500'],
                            ['Prémio e extras', max(0, $results['bonus_monthly'] + $results['other_income_monthly']), 'bg-cyan-500'],
                            ['Alimentação', max(0, $results['meal_monthly']), 'bg-amber-500'],
                        ];
                        $partTotal = max(0.01, array_sum(array_column($parts, 1)));
                    @endphp
                    <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                        @foreach($parts as $part)<div class="{{ $part[2] }}" style="width: {{ ($part[1] / $partTotal) * 100 }}%"></div>@endforeach
                    </div>
                    <div class="mt-4 space-y-3">
                        @foreach($parts as $part)
                            <div><div class="flex justify-between gap-2 text-[10px]"><span class="flex items-center gap-2 text-zinc-500"><span class="size-2 rounded-full {{ $part[2] }}"></span>{{ $part[0] }}</span><strong>{{ number_format($part[1],2,',',' ') }} €</strong></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="{{ $part[2] }} h-full rounded-full" style="width: {{ ($part[1] / $partTotal) * 100 }}%"></div></div></div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Bruto vs líquido estimado</h2>
                    <p class="mt-1 text-[10px] text-zinc-500">Comparação dos valores mensais e anuais, já com os parâmetros atuais.</p>
                    <div class="mt-4 space-y-4">
                        <div>
                            <div class="mb-1 flex justify-between text-[10px]"><span class="font-bold text-zinc-500">Mensal bruto</span><strong>{{ number_format($results['monthly_gross'],2,',',' ') }} €</strong></div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-indigo-500" style="width:100%"></div></div>
                            <div class="mt-2 flex justify-between text-[10px]"><span class="font-bold text-zinc-500">Mensal líquido + alimentação</span><strong>{{ number_format($results['monthly_net_total'],2,',',' ') }} €</strong></div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-emerald-500" style="width:{{ min(100, $results['monthly_net_total'] / max(1, $results['monthly_gross'] + $results['meal_monthly']) * 100) }}%"></div></div>
                        </div>
                        <div class="border-t border-zinc-100 pt-4 dark:border-zinc-800">
                            <div class="mb-1 flex justify-between text-[10px]"><span class="font-bold text-zinc-500">Anual bruto</span><strong>{{ number_format($results['annual_gross'],2,',',' ') }} €</strong></div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-indigo-500" style="width:100%"></div></div>
                            <div class="mt-2 flex justify-between text-[10px]"><span class="font-bold text-zinc-500">Anual líquido + alimentação</span><strong>{{ number_format($results['annual_net_total'],2,',',' ') }} €</strong></div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-emerald-500" style="width:{{ min(100, $results['annual_net_total'] / max(1, $results['annual_gross'] + $results['annual_meal']) * 100) }}%"></div></div>
                        </div>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Impacto do subsídio de alimentação</h2>
                    <p class="mt-1 text-[10px] text-zinc-500">Mostra quanto a alimentação acrescenta ao rendimento, sem a confundir com salário base.</p>
                    <div class="mt-4 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Acréscimo mensal</p><p class="mt-1 text-lg font-black">{{ number_format($results['meal_monthly'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/20"><p class="text-[9px] font-bold uppercase text-amber-700 dark:text-amber-300">Acréscimo anual</p><p class="mt-1 text-lg font-black">{{ number_format($results['annual_meal'],2,',',' ') }} €</p></div>
                    </div>
                    <div class="mt-4 space-y-3">
                        <div><div class="mb-1 flex justify-between text-[10px]"><span class="text-zinc-500">Total mensal sem alimentação</span><strong>{{ number_format($results['monthly_gross'],2,',',' ') }} €</strong></div><div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-indigo-500" style="width:{{ min(100, $results['monthly_gross'] / max(1,$results['monthly_total']) * 100) }}%"></div></div></div>
                        <div><div class="mb-1 flex justify-between text-[10px]"><span class="text-zinc-500">Total mensal com alimentação</span><strong>{{ number_format($results['monthly_total'],2,',',' ') }} €</strong></div><div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-amber-500" style="width:100%"></div></div></div>
                        <div class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
                            <div class="mb-1 flex justify-between text-[10px]"><span class="text-zinc-500">Total anual sem alimentação</span><strong>{{ number_format($results['annual_gross'],2,',',' ') }} €</strong></div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-indigo-500" style="width:{{ min(100, $results['annual_gross'] / max(1,$results['annual_total']) * 100) }}%"></div></div>
                            <div class="mt-2 mb-1 flex justify-between text-[10px]"><span class="text-zinc-500">Total anual com alimentação</span><strong>{{ number_format($results['annual_total'],2,',',' ') }} €</strong></div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-amber-500" style="width:100%"></div></div>
                        </div>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Impacto dos duodécimos</h2>
                    <p class="mt-1 text-[10px] text-zinc-500">@if((int) ($inputs['annual_payments'] ?? 14) === 14) A distribuição mensal muda, mas o total anual dos subsídios mantém-se. @else Com 12 pagamentos anuais, não são considerados subsídios adicionais. @endif</p>
                    <div class="mt-4 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-violet-50 p-3 dark:bg-violet-950/20"><p class="text-[9px] font-bold uppercase text-violet-700 dark:text-violet-300">Mensal em duodécimos</p><p class="mt-1 text-lg font-black">{{ number_format($results['monthly_duodecimos'],2,',',' ') }} €</p></div>
                        <div class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-800"><p class="text-[9px] font-bold uppercase text-zinc-500">Pago separadamente</p><p class="mt-1 text-lg font-black">{{ number_format($results['separate_subsidies'],2,',',' ') }} €</p></div>
                    </div>
                    <div class="mt-4 space-y-2">
                        <div class="flex justify-between text-[10px]"><span class="text-zinc-500">Bruto mensal</span><strong>{{ number_format($results['monthly_gross'],2,',',' ') }} €</strong></div>
                        <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-indigo-500" style="width: {{ min(100, $results['monthly_gross'] / max(1, $results['annual_gross'] / 12) * 100) }}%"></div></div>
                        <div class="flex justify-between text-[10px]"><span class="text-zinc-500">Líquido mensal estimado</span><strong>{{ number_format($results['monthly_net_total'],2,',',' ') }} €</strong></div>
                        <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $results['monthly_net_total'] / max(1, $results['monthly_total']) * 100) }}%"></div></div>
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Explicação dos resultados</h2>
                    <div class="mt-3 space-y-3 text-xs leading-5 text-zinc-600 dark:text-zinc-300">
                        <p>Com esta configuração, o rendimento bruto mensal calculado é de <strong>{{ number_format($results['monthly_gross'],2,',',' ') }} €</strong>.</p>
                        @if($inputs['duodecimos_enabled'] ?? false)
                            <p>Os duodécimos acrescentam <strong>{{ number_format($results['monthly_duodecimos'],2,',',' ') }} €</strong> por mês. A parte restante é paga separadamente: <strong>{{ number_format($results['separate_subsidies'],2,',',' ') }} €</strong> por ano.</p>
                        @elseif($results['separate_subsidies'] > 0)
                            <p>Os subsídios de férias e Natal são considerados separadamente, num total bruto anual de <strong>{{ number_format($results['separate_subsidies'],2,',',' ') }} €</strong>.</p>
                        @endif
                        <p>O subsídio de alimentação representa <strong>{{ number_format($results['meal_monthly'],2,',',' ') }} €</strong> por mês, com base em {{ (int)$inputs['meal_days_month'] }} dias pagos.</p>
                        @if($results['irs_jovem_savings'] > 0)<p>A estimativa do IRS Jovem reduz a retenção mensal em cerca de <strong>{{ number_format($results['irs_jovem_savings'],2,',',' ') }} €</strong>, sujeita a elegibilidade e limites.</p>@endif
                        @if(!$results['tax_year_supported'] && ($inputs['irs_automatic'] ?? false))<p class="font-bold text-amber-700 dark:text-amber-300">Não existem tabelas automáticas configuradas para {{ $inputs['tax_year'] }} · {{ ucfirst($inputs['tax_region']) }}. O IRS não foi calculado automaticamente.</p>@endif
                    </div>
                </section>

                <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-base font-black">Associar a rendimento fixo</h2>
                    <select wire:model.live="linkedIncomeId" class="mt-3 h-11 w-full rounded-xl border-zinc-200 bg-zinc-50 text-xs font-semibold dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
                        <option value="">Sem associação</option>
                        @foreach($fixedIncomes as $fixedIncome)
                            <option value="{{ $fixedIncome->id }}">{{ $fixedIncome->description }} · {{ number_format((float)$fixedIncome->amount,2,',',' ') }} €</option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-[10px] text-zinc-400">A associação é apenas uma referência. Não altera o rendimento fixo nem cria movimentos.</p>
                </section>
            </aside>
        </div>

        <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div><p class="text-[10px] font-black uppercase tracking-[.2em] text-violet-600">Cenários guardados</p><h2 class="mt-1 text-xl font-black">Comparador inteligente</h2><p class="mt-1 text-xs text-zinc-500">Guarda versões diferentes e compara o impacto mensal e anual.</p></div>
                <button type="button" wire:click="saveAndExportPdf" class="rounded-xl bg-slate-900 px-4 py-3 text-xs font-black text-white transition hover:bg-indigo-700 dark:bg-white dark:text-slate-900">Exportar simulação para PDF</button>
            </div>
            @if(count($comparison))
                @php $scenarioChartMax = max(1, ...array_column($comparison, 'monthly_total')); @endphp
                <div class="mt-5 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-950">
                    <p class="text-[10px] font-black uppercase tracking-wider text-zinc-500">Comparação visual · total mensal</p>
                    <div class="mt-4 space-y-3">
                        @foreach($comparison as $scenario)
                            <div>
                                <div class="mb-1 flex justify-between gap-3 text-[10px]"><span class="max-w-[65%] truncate font-bold">{{ $scenario['name'] }}</span><strong>{{ number_format($scenario['monthly_total'],2,',',' ') }} €</strong></div>
                                <div class="h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800"><div class="h-full rounded-full bg-gradient-to-r from-indigo-600 to-cyan-400" style="width: {{ ($scenario['monthly_total'] / $scenarioChartMax) * 100 }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-xs">
                        <thead><tr class="border-b border-zinc-200 text-[10px] uppercase tracking-wider text-zinc-400 dark:border-zinc-700"><th class="px-3 py-3">Cenário</th><th class="px-3 py-3 text-right">Total mensal</th><th class="px-3 py-3 text-right">Líquido mensal</th><th class="px-3 py-3 text-right">Total anual</th><th class="px-3 py-3 text-right">Diferença mensal</th><th class="px-3 py-3 text-right">Diferença anual</th><th class="px-3 py-3 text-right">Ações</th></tr></thead>
                        <tbody>
                            @php
                                $baseline = (float) ($comparison[0]['monthly_total'] ?? 0);
                                $annualBaseline = (float) ($comparison[0]['annual_total'] ?? 0);
                            @endphp
                            @foreach($comparison as $scenario)
                                @php
                                    $difference = $scenario['monthly_total'] - $baseline;
                                    $percentage = $baseline > 0 ? ($difference / $baseline) * 100 : 0;
                                    $annualDifference = $scenario['annual_total'] - $annualBaseline;
                                    $annualPercentage = $annualBaseline > 0 ? ($annualDifference / $annualBaseline) * 100 : 0;
                                @endphp
                                <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                    <td class="px-3 py-4"><p class="font-black">{{ $scenario['name'] }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $scenario['updated_at'] }}</p></td>
                                    <td class="px-3 py-4 text-right font-black">{{ number_format($scenario['monthly_total'],2,',',' ') }} €</td>
                                    <td class="px-3 py-4 text-right">{{ number_format($scenario['monthly_net'],2,',',' ') }} €</td>
                                    <td class="px-3 py-4 text-right">{{ number_format($scenario['annual_total'],2,',',' ') }} €</td>
                                    <td class="px-3 py-4 text-right {{ $difference >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $difference >= 0 ? '+' : '' }}{{ number_format($difference,2,',',' ') }} €<span class="block text-[9px]">{{ $percentage >= 0 ? '+' : '' }}{{ number_format($percentage,1,',',' ') }}%</span></td>
                                    <td class="px-3 py-4 text-right {{ $annualDifference >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $annualDifference >= 0 ? '+' : '' }}{{ number_format($annualDifference,2,',',' ') }} €<span class="block text-[9px]">{{ $annualPercentage >= 0 ? '+' : '' }}{{ number_format($annualPercentage,1,',',' ') }}%</span></td>
                                    <td class="px-3 py-4 text-right"><div class="inline-flex gap-2"><button type="button" wire:click="loadSimulation({{ $scenario['id'] }})" class="font-black text-indigo-600 hover:underline">Abrir</button><button type="button" wire:click="duplicateSimulation({{ $scenario['id'] }})" class="font-black text-zinc-500 hover:underline">Duplicar</button></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="mt-5 rounded-2xl border border-dashed border-zinc-200 px-4 py-10 text-center dark:border-zinc-700"><p class="text-sm font-bold">Ainda não guardaste cenários</p><p class="mt-1 text-xs text-zinc-500">Guarda esta configuração para começar a comparar alternativas.</p></div>
            @endif
        </section>

        <section class="rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-7">
            <div class="flex items-center justify-between gap-3"><div><h2 class="text-lg font-black">Histórico de simulações</h2><p class="text-xs text-zinc-500">Últimas 12 simulações guardadas neste workspace.</p></div><span class="rounded-full bg-zinc-100 px-3 py-1 text-[10px] font-black text-zinc-500 dark:bg-zinc-800">{{ count($savedSimulations) }} registos</span></div>
            @if(count($savedSimulations))
                <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach($savedSimulations as $simulation)
                        <article class="rounded-2xl border border-zinc-100 p-4 dark:border-zinc-800">
                            <p class="truncate text-sm font-black">{{ $simulation['name'] }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $simulation['updated_at'] }}</p>
                            <div class="mt-3 grid grid-cols-2 gap-2"><div><p class="text-[9px] text-zinc-400">Mensal</p><p class="text-sm font-black">{{ number_format($simulation['monthly_total'],2,',',' ') }} €</p></div><div><p class="text-[9px] text-zinc-400">Anual</p><p class="text-sm font-black">{{ number_format($simulation['annual_total'],2,',',' ') }} €</p></div></div>
                            <div class="mt-3 flex gap-3 text-[10px] font-black"><button type="button" wire:click="loadSimulation({{ $simulation['id'] }})" class="text-indigo-600">Carregar cenário</button><button type="button" wire:click="duplicateSimulation({{ $simulation['id'] }})" class="text-zinc-500">Duplicar</button></div>
                        </article>
                    @endforeach
                </div>
            @else
                <p class="mt-4 text-xs text-zinc-400">O histórico aparecerá aqui depois de guardares a primeira simulação.</p>
            @endif
        </section>
</div>
