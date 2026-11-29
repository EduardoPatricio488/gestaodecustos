<div id="top" x-data="{ activeSection: 'overview', scrollProgress: 0 }" x-on:scroll.window="scrollProgress = Math.min(100, (window.scrollY / Math.max(1, document.documentElement.scrollHeight - window.innerHeight)) * 100); const sections = [...document.querySelectorAll('[data-detail-section]')]; const current = sections.filter(section => section.getBoundingClientRect().top <= 190).pop(); if (current) activeSection = current.id" class="mx-auto w-full max-w-screen-2xl space-y-8 px-4 pt-2 pb-24 sm:px-6 lg:px-10 lg:pt-3 lg:pb-16">
    <div class="fixed inset-x-0 top-0 z-50 h-1 bg-transparent"><div class="h-full bg-gradient-to-r from-indigo-500 via-violet-500 to-cyan-400 transition-[width] duration-150" x-bind:style="`width: ${scrollProgress}%`"></div><a href="#top" x-show="scrollProgress > 12" x-transition.opacity.duration.200ms class="fixed bottom-6 right-6 z-40 inline-flex items-center gap-2 rounded-full border border-zinc-200 bg-white/95 px-4 py-3 text-xs font-black text-zinc-700 shadow-2xl shadow-zinc-900/15 backdrop-blur transition hover:-translate-y-1 hover:border-indigo-300 hover:text-indigo-700 dark:border-zinc-700 dark:bg-zinc-900/95 dark:text-zinc-100 dark:hover:border-indigo-500" aria-label="Voltar ao início da página"><span class="text-base">↑</span><span class="hidden sm:inline">Voltar ao topo</span></a></div>
    <section class="!mt-0 relative isolate overflow-hidden rounded-[2rem] border border-slate-200 bg-slate-950 text-white shadow-2xl shadow-slate-950/10 dark:border-slate-700">
        <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
            <div class="absolute -left-24 -top-32 size-96 rounded-full bg-indigo-500/20 blur-3xl"></div>
            <div class="absolute -right-20 top-10 size-80 rounded-full bg-cyan-400/10 blur-3xl"></div>
            <div class="absolute inset-0 bg-gradient-to-br from-slate-900 via-slate-950 to-indigo-950/90"></div>
            <div class="absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-white/30 to-transparent"></div>
        </div>

        <div class="relative px-6 py-9 sm:px-10 sm:py-12 lg:px-14 lg:py-14">
            <div class="mx-auto flex max-w-5xl flex-col items-center text-center">
                @if($logoUrl)
                    <div class="mb-7 flex min-h-28 w-full items-center justify-center sm:min-h-36">
                        <img src="{{ $logoUrl }}" alt="Logótipo de {{ $companyName }}" class="max-h-32 max-w-[min(82%,380px)] object-contain drop-shadow-[0_12px_30px_rgba(0,0,0,0.35)] sm:max-h-40">
                    </div>
                @else
                    <div class="mb-7 flex size-20 items-center justify-center rounded-3xl border border-white/15 bg-white/[0.06] text-4xl shadow-inner shadow-white/5" aria-hidden="true">🏢</div>
                @endif

                <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.07] px-4 py-2 text-[10px] font-black uppercase tracking-[0.2em] text-indigo-100 shadow-sm backdrop-blur">
                    <span class="size-1.5 rounded-full bg-cyan-300 shadow-[0_0_10px_rgba(103,232,249,0.9)]"></span>
                    Ficha de rendimento fixo
                </div>

                <h1 class="mt-5 text-4xl font-black tracking-tight text-white sm:text-5xl lg:text-6xl">{{ $companyName ?: $record->description }}</h1>
                <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base">
                    {{ $record->description }} <span class="mx-1.5 text-white/30">·</span> {{ ucfirst(str_replace('_',' ', $record->source ?: 'outro')) }}
                </p>

                <div class="mt-6 flex flex-wrap items-center justify-center gap-2.5">
                    <span class="inline-flex items-center gap-2 rounded-full border border-emerald-300/20 bg-emerald-400/10 px-4 py-2 text-xs font-bold text-emerald-200">
                        <span class="size-1.5 rounded-full bg-emerald-300"></span>
                        {{ ['active' => 'Ativo', 'ended' => 'Terminado', 'suspended' => 'Suspenso'][$meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended')] ?? 'Ativo' }}
                    </span>
                    <span class="rounded-full border border-white/10 bg-white/[0.06] px-4 py-2 text-xs font-semibold text-slate-200">
                        {{ ucfirst(str_replace('_',' ', $meta['detail_type'] ?? 'tipo não especificado')) }}
                    </span>
                    <span class="rounded-full border border-white/10 bg-white/[0.06] px-4 py-2 text-xs font-semibold text-slate-300">
                        Registado em {{ $record->created_at?->format('d/m/Y') ?? '—' }}
                    </span>
                </div>

                @php
                    $mealAllowanceDaily = (float) ($meta['meal_allowance'] ?? 0);
                    $mealAllowanceDays = (int) ($meta['working_days'] ?? 0);
                    $mealAllowanceMonthly = (float) ($meta['calculated_sa'] ?? ($mealAllowanceDaily * $mealAllowanceDays));
                    $mealAllowanceDestination = match ($meta['meal_allowance_destination'] ?? 'same') {
                        'meal_card' => 'Cartão refeição',
                        'cash' => 'Numerário',
                        'bank' => 'Transferência bancária',
                        default => 'Destino não especificado',
                    };
                @endphp
                <div class="mt-9 grid w-full max-w-5xl grid-cols-1 gap-3 text-left lg:grid-cols-[1.15fr_1fr_auto]">
                    <div class="rounded-3xl border border-white/10 bg-white/[0.06] px-6 py-5 backdrop-blur-sm sm:px-7">
                        <p class="text-[10px] font-black uppercase tracking-[0.2em] text-slate-400">Valor recorrente configurado</p>
                        <div class="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <p class="text-4xl font-black tracking-tight tabular-nums text-white sm:text-5xl">{{ number_format((float)$record->amount,2,',',' ') }}</p>
                            <span class="text-sm font-bold text-slate-300">{{ $currency }}</span>
                        </div>
                        <p class="mt-2 text-xs text-slate-400">Montante previsto por cada período de pagamento.</p>
                    </div>
                    <div class="rounded-3xl border border-emerald-300/20 bg-emerald-400/10 px-6 py-5 backdrop-blur-sm sm:px-7">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-[10px] font-black uppercase tracking-[0.2em] text-emerald-100/80">Subsídio de alimentação</p>
                            <span class="rounded-full border border-emerald-200/20 bg-emerald-200/10 px-2.5 py-1 text-[9px] font-bold text-emerald-100">À parte</span>
                        </div>
                        @if($mealAllowanceMonthly > 0)
                            <div class="mt-2 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                <p class="text-3xl font-black tracking-tight tabular-nums text-white sm:text-4xl">{{ number_format($mealAllowanceMonthly,2,',',' ') }}</p>
                                <span class="text-sm font-bold text-emerald-100/80">{{ $currency }}<span class="text-xs">/mês</span></span>
                            </div>
                            <p class="mt-2 text-xs leading-relaxed text-emerald-100/75">
                                @if($mealAllowanceDaily > 0)
                                    {{ number_format($mealAllowanceDaily,2,',',' ') }} {{ $currency }} por dia
                                    @if($mealAllowanceDays > 0) × {{ $mealAllowanceDays }} dias de trabalho @endif
                                    ·
                                @endif
                                {{ $mealAllowanceDestination }}
                            </p>
                        @else
                            <p class="mt-3 text-lg font-bold text-white">Não configurado</p>
                            <p class="mt-1 text-xs text-emerald-100/70">Não existe um valor de subsídio registado neste contrato.</p>
                        @endif
                    </div>
                    <div class="flex flex-col justify-center rounded-3xl border border-indigo-300/20 bg-indigo-400/10 px-6 py-5 sm:min-w-40">
                        <p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-200/70">Periodicidade</p>
                        <p class="mt-2 text-xl font-extrabold text-white">{{ ucfirst($record->frequency ?: 'Mensal') }}</p>
                        @if($record->day_of_month)
                            <p class="mt-1 text-xs text-indigo-100/70">Dia habitual {{ $record->day_of_month }}</p>
                        @else
                            <p class="mt-1 text-xs text-indigo-100/70">Dia não definido</p>
                        @endif
                    </div>
                </div>

                <p class="mt-5 text-[10px] leading-relaxed text-slate-500">Informação de consulta deste registo · Os valores apresentados dependem dos dados configurados e dos recebimentos associados.</p>
            </div>
        </div>
    </section>

    <nav class="sticky top-2 z-30 -mx-1 flex gap-2 overflow-x-auto rounded-2xl border border-zinc-200/80 bg-white/95 p-2 shadow-xl shadow-zinc-900/5 backdrop-blur-xl dark:border-zinc-700 dark:bg-zinc-900/95" aria-label="Navegação da ficha">
        @foreach([['#overview','Resumo'],['#identity','Identificação'],['#financial','Financeiro'],['#history','Recebimentos'],['#evolution','Evolução'],['#documents','Documentos'],['#system','Sistema']] as [$href,$label])
            <a href="{{ $href }}" x-on:click="activeSection = '{{ ltrim($href, '#') }}'" x-bind:class="activeSection === '{{ ltrim($href, '#') }}' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/20' : 'text-zinc-500 hover:bg-indigo-50 hover:text-indigo-700 dark:text-zinc-300 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200'" class="inline-flex shrink-0 items-center gap-2 rounded-xl px-4 py-3 text-xs font-black transition duration-200">{{ $label }} <span class="text-[9px] opacity-60">↘</span></a>
        @endforeach
    </nav>

    <section id="overview" data-detail-section class="scroll-mt-28 space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-600 dark:text-indigo-300">Visão geral</p><h2 class="mt-1 text-2xl font-black tracking-tight sm:text-3xl">Resumo financeiro</h2><p class="mt-1 max-w-2xl text-sm leading-relaxed text-zinc-500">Acompanha quanto este rendimento já gerou, o que entrou nos períodos recentes e quanto poderá representar num ano completo.</p></div>
            <span class="inline-flex items-center gap-2 rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-[10px] font-bold text-zinc-500 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"><span class="size-1.5 rounded-full bg-emerald-500"></span> Dados deste rendimento</span>
        </div>
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 2xl:grid-cols-4">
            <article class="group relative overflow-hidden rounded-3xl border border-emerald-200/80 bg-white p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-emerald-300 hover:shadow-xl hover:shadow-emerald-900/5 dark:border-emerald-900/60 dark:bg-zinc-900">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-400 to-teal-500"></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[10px] font-black uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Total recebido</span><span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-lg text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">↗</span></div>
                <p class="mt-5 text-3xl font-black tracking-tight tabular-nums sm:text-4xl text-zinc-950 dark:text-white">{{ number_format((float)$receivedTotal,2,',',' ') }} {{ $currency }}</p>
                <p class="mt-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">Desde o início · acumulado</p>
                <p class="mt-3 border-t border-zinc-100 pt-3 text-[11px] leading-relaxed text-zinc-500 dark:border-zinc-800">Soma de todos os movimentos associados e dos pagamentos salariais marcados como pagos. Não inclui pagamentos pendentes.</p>
                <a href="#history" class="mt-3 inline-flex items-center gap-1 text-[10px] font-black text-emerald-700 transition group-hover:gap-2 dark:text-emerald-300">Consultar recebimentos <span aria-hidden="true">→</span></a>
            </article>
            <article class="group relative overflow-hidden rounded-3xl border border-sky-200/80 bg-white p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-sky-300 hover:shadow-xl hover:shadow-sky-900/5 dark:border-sky-900/60 dark:bg-zinc-900">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-sky-400 to-cyan-500"></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[10px] font-black uppercase tracking-wider text-sky-700 dark:text-sky-300">Recebido este mês</span><span class="flex size-9 items-center justify-center rounded-xl bg-sky-50 text-lg text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">◷</span></div>
                <p class="mt-5 text-3xl font-black tracking-tight tabular-nums sm:text-4xl text-zinc-950 dark:text-white">{{ number_format((float)$monthTotal,2,',',' ') }} {{ $currency }}</p>
                <p class="mt-1 text-[11px] font-semibold text-sky-700 dark:text-sky-300">{{ now()->translatedFormat('F Y') }} · mês em curso</p>
                <p class="mt-3 border-t border-zinc-100 pt-3 text-[11px] leading-relaxed text-zinc-500 dark:border-zinc-800">Valor efetivamente recebido desde o primeiro dia deste mês. É atualizado com os movimentos e pagamentos confirmados deste período.</p>
                <a href="#history" class="mt-3 inline-flex items-center gap-1 text-[10px] font-black text-sky-700 transition group-hover:gap-2 dark:text-sky-300">Ver movimentos do mês <span aria-hidden="true">→</span></a>
            </article>
            <article class="group relative overflow-hidden rounded-3xl border border-violet-200/80 bg-white p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-violet-300 hover:shadow-xl hover:shadow-violet-900/5 dark:border-violet-900/60 dark:bg-zinc-900">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-400 to-indigo-500"></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[10px] font-black uppercase tracking-wider text-violet-700 dark:text-violet-300">Recebido este ano</span><span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-lg text-violet-700 dark:bg-violet-950/60 dark:text-violet-300">▤</span></div>
                <p class="mt-5 text-3xl font-black tracking-tight tabular-nums sm:text-4xl text-zinc-950 dark:text-white">{{ number_format((float)$yearTotal,2,',',' ') }} {{ $currency }}</p>
                <p class="mt-1 text-[11px] font-semibold text-violet-700 dark:text-violet-300">{{ now()->year }} · acumulado anual</p>
                <p class="mt-3 border-t border-zinc-100 pt-3 text-[11px] leading-relaxed text-zinc-500 dark:border-zinc-800">Total recebido desde 1 de janeiro do ano atual. Conta apenas valores com data de recebimento ou pagamento reconhecido no ano.</p>
                <a href="#evolution" class="mt-3 inline-flex items-center gap-1 text-[10px] font-black text-violet-700 transition group-hover:gap-2 dark:text-violet-300">Analisar evolução <span aria-hidden="true">→</span></a>
            </article>
            <article class="group relative overflow-hidden rounded-3xl border border-amber-200/80 bg-white p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-amber-300 hover:shadow-xl hover:shadow-amber-900/5 dark:border-amber-900/60 dark:bg-zinc-900">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-400 to-orange-500"></div>
                <div class="flex items-center justify-between gap-2"><span class="text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">Projeção anual</span><span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-lg text-amber-700 dark:bg-amber-950/60 dark:text-amber-300">⌁</span></div>
                <p class="mt-5 text-3xl font-black tracking-tight tabular-nums sm:text-4xl text-zinc-950 dark:text-white">{{ $annualProjection === null ? '—' : number_format((float)$annualProjection,2,',',' ').' '.$currency }}</p>
                <p class="mt-1 text-[11px] font-semibold text-amber-700 dark:text-amber-300">Estimativa para 12 meses</p>
                <p class="mt-3 border-t border-zinc-100 pt-3 text-[11px] leading-relaxed text-zinc-500 dark:border-zinc-800">Calculada a partir do valor recorrente e da frequência configurada. É uma previsão teórica, não um total já recebido nem uma garantia de rendimento.</p>
                <details class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800"><summary class="cursor-pointer list-none text-[10px] font-black text-amber-700 marker:hidden dark:text-amber-300">Como é calculada? <span class="float-right transition-transform">＋</span></summary><p class="mt-2 text-[11px] leading-relaxed text-zinc-500">Valor recorrente × número de ocorrências previsto num ano. Se o rendimento estiver suspenso, terminado ou tiver frequência variável/pontual, a projeção pode não estar disponível.</p></details>
            </article>
        </div>
        <div class="flex flex-col gap-2 rounded-2xl border border-zinc-200 bg-zinc-50/80 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800 dark:bg-zinc-950/60">
            <div class="flex items-start gap-2"><span class="mt-0.5 text-sm text-indigo-600 dark:text-indigo-300">ⓘ</span><p class="text-[11px] leading-relaxed text-zinc-600 dark:text-zinc-300"><strong>Nota de leitura:</strong> recebido acumulado, mensal e anual representam dinheiro registado como recebido. A projeção anual é uma estimativa com base nas condições atuais do rendimento.</p></div>
            <a href="#financial" class="shrink-0 text-[10px] font-black text-indigo-700 hover:underline dark:text-indigo-300">Ver composição financeira →</a>
        </div>
    </section>

    <div class="space-y-9">
        <div class="flex items-center gap-3 px-1"><span class="h-8 w-1 rounded-full bg-indigo-500"></span><div><p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-600 dark:text-indigo-300">Detalhes do registo</p><p class="mt-0.5 text-sm text-zinc-500">Identificação, configuração financeira e histórico completo.</p></div></div>
        <section class="grid grid-cols-1 gap-7 2xl:grid-cols-2">
            <article id="identity" data-detail-section class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-lg dark:bg-indigo-950/60">▦</span><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Identificação do rendimento</h2><p class="text-[11px] text-zinc-400">Entidade, classificação e condições</p></div></div>
                <div class="mt-7 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach([['Entidade pagadora',$companyName ?: 'Não indicada'],['Tipo',ucfirst(str_replace('_',' ',$meta['detail_type'] ?? 'Não especificado'))],['Origem',ucfirst(str_replace('_',' ',$record->source ?: 'Não indicada'))],['Categoria',$meta['category'] ?? 'Não indicada'],['Subcategoria',$meta['subcategory'] ?? 'Não indicada'],['Frequência',ucfirst($record->frequency ?: 'Não indicada')],['Dia habitual',$record->day_of_month ? 'Dia '.$record->day_of_month : 'Não indicado'],['Início',!empty($meta['start_date']) ? \Carbon\Carbon::parse($meta['start_date'])->format('d/m/Y') : 'Não indicado'],['Fim',!empty($meta['end_date']) ? \Carbon\Carbon::parse($meta['end_date'])->format('d/m/Y') : 'Sem data definida'],['Método de pagamento',$meta['payment_method'] ?? 'Não indicado'],['Conta bancária',$record->bankAccount?->name ?? 'Não associada'],['Última atualização',$record->updated_at?->format('d/m/Y H:i') ?? '—']] as [$label,$value])
                        <div class="min-w-0 rounded-2xl border border-zinc-100 bg-zinc-50/70 p-4 dark:border-zinc-800 dark:bg-zinc-950/60"><p class="text-[9px] font-black uppercase tracking-wider text-zinc-400">{{ $label }}</p><p class="mt-2 break-words text-sm font-bold leading-relaxed text-zinc-800 dark:text-zinc-100">{{ $value }}</p></div>
                    @endforeach
                </div>
                @if($record->notes)<div class="mt-5 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-950"><p class="text-[9px] font-black uppercase tracking-widest text-zinc-400">Notas</p><p class="mt-2 whitespace-pre-line text-sm">{{ $record->notes }}</p></div>@endif
            </article>

            <article id="financial" data-detail-section class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-lg dark:bg-emerald-950/60">€</span><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Composição financeira</h2><p class="text-[11px] text-zinc-400">Valores configurados neste registo</p></div></div><p class="mt-4 rounded-2xl border border-sky-100 bg-sky-50/70 px-4 py-3 text-xs leading-relaxed text-sky-900 dark:border-sky-900/50 dark:bg-sky-950/30 dark:text-sky-200 dark:bg-zinc-950">Apenas são apresentados valores existentes. “—” significa que a informação não está configurada.</p>
                <div class="mt-5 rounded-2xl border border-emerald-100 bg-emerald-50/60 p-4 dark:border-emerald-900/50 dark:bg-emerald-950/20">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><p class="text-[9px] font-black uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-300">Subsídio de alimentação configurado</p><p class="mt-1 text-lg font-black tabular-nums text-emerald-950 dark:text-emerald-100">{{ number_format((float)($meta['calculated_sa'] ?? ((float)($meta['meal_allowance'] ?? 0) * (int)($meta['working_days'] ?? 0))),2,',',' ') }} {{ $currency }} <span class="text-[10px] font-bold">/ mês</span></p></div>
                        <p class="text-right text-[10px] leading-relaxed text-emerald-800 dark:text-emerald-200">@if(!empty($meta['meal_allowance'])){{ number_format((float)$meta['meal_allowance'],2,',',' ') }} {{ $currency }} por dia<br>@endif{{ (int)($meta['working_days'] ?? 0) }} dias de trabalho considerados</p>
                    </div>
                </div>
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach([['Valor recorrente',$record->amount],['Valor bruto configurado',$gross],['Imposto / retenção',$tax],['Descontos / contribuições',$deductions],['Taxa estimada',$record->tax_estimate === null ? null : $record->tax_estimate.'%'],['Movimentos registados',$movements->count() + $payments->count()]] as [$label,$value])
                        <div class="rounded-2xl border border-zinc-100 bg-gradient-to-br from-zinc-50 to-white p-5 dark:border-zinc-800 dark:from-zinc-950 dark:to-zinc-900"><p class="min-h-7 text-[9px] font-black uppercase leading-relaxed tracking-wide text-zinc-400">{{ $label }}</p><p class="mt-2 break-words text-base font-black tabular-nums">{{ $value === null ? '—' : (is_numeric($value) ? number_format((float)$value,2,',',' ').' '.$currency : $value) }}</p></div>
                    @endforeach
                </div>
            </article>

            <article id="history" data-detail-section x-data="{ search: '' }" class="col-span-full scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Histórico de recebimentos</h2><p class="mt-1 text-[11px] text-zinc-400">Movimentos efetivos e pagamentos salariais registados.</p></div><span class="rounded-full bg-zinc-100 px-3 py-1 text-[10px] font-black dark:bg-zinc-800">{{ $movements->count() + $payments->count() }} registos</span></div>
                <label class="relative w-full sm:max-w-xs"><span class="sr-only">Pesquisar recebimentos</span><span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-zinc-400" aria-hidden="true">⌕</span><input x-model.debounce.200ms="search" type="search" placeholder="Pesquisar nos recebimentos..." class="w-full rounded-xl border-zinc-200 py-2 pl-9 pr-3 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label></div>
                <div class="mt-6 space-y-3">
                    @forelse($movements as $movement)
                        <div x-show="!search || $el.innerText.toLowerCase().includes(search.toLowerCase())" x-transition.opacity class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-100 p-5 transition hover:border-emerald-200 hover:bg-emerald-50/30 dark:border-zinc-800 dark:hover:bg-emerald-950/10"><div><p class="text-xs font-bold">{{ $movement->description }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $movement->received_at?->format('d/m/Y') ?? 'Data não indicada' }} · {{ $movement->bankAccount?->name ?? 'Conta não associada' }}</p>@if($movement->notes)<p class="mt-1 text-[10px] text-zinc-500">{{ $movement->notes }}</p>@endif</div><p class="text-sm font-black text-emerald-600">+{{ number_format((float)($movement->amount_converted ?? $movement->amount),2,',',' ') }} {{ $currency }}</p></div>
                    @empty
                        @if($payments->isEmpty())<div class="rounded-2xl border border-dashed border-zinc-200 bg-zinc-50/70 px-6 py-10 text-center dark:border-zinc-700 dark:bg-zinc-950/50"><span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-white text-2xl shadow-sm dark:bg-zinc-900">↗</span><p class="mt-3 text-sm font-bold text-zinc-700 dark:text-zinc-200">Ainda não existem recebimentos</p><p class="mt-1 text-xs text-zinc-400">Quando forem registados pagamentos ou movimentos associados a este rendimento, aparecerão aqui.</p></div>@endif
                    @endforelse
                    @foreach($payments as $payment)
                        <div x-show="!search || $el.innerText.toLowerCase().includes(search.toLowerCase())" x-transition.opacity class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-100 p-5 transition hover:border-indigo-200 hover:bg-indigo-50/30 dark:border-zinc-800 dark:hover:bg-indigo-950/10"><div><p class="text-xs font-bold">Pagamento salarial · {{ \Carbon\Carbon::create((int)$payment->payment_year,(int)$payment->payment_month,1)->translatedFormat('F Y') }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $payment->paid_at?->format('d/m/Y') ?? 'Data não indicada' }} · {{ $payment->bankAccount?->name ?? 'Conta não associada' }} · {{ ['paid' => 'Pago', 'pending' => 'Pendente', 'late' => 'Atrasado'][$payment->status] ?? $payment->status }}</p><p class="mt-1 text-[9px] text-zinc-500">Bruto: {{ number_format((float)$payment->salary_base_gross,2,',',' ') }} · SS: {{ number_format((float)$payment->social_security,2,',',' ') }} · IRS: {{ number_format((float)$payment->irs,2,',',' ') }} · Alimentação: {{ number_format((float)$payment->meal_allowance,2,',',' ') }} {{ $currency }}</p></div><p class="text-sm font-black {{ $payment->status === 'paid' ? 'text-emerald-600' : 'text-amber-600' }}">{{ number_format((float)$payment->net_received,2,',',' ') }} {{ $currency }}</p></div>
                    @endforeach
                </div>
            </article>
        </section>

        <div class="flex items-center gap-3 px-1"><span class="h-8 w-1 rounded-full bg-violet-500"></span><div><p class="text-[10px] font-black uppercase tracking-[0.2em] text-violet-600 dark:text-violet-300">Análise e arquivo</p><p class="mt-0.5 text-sm text-zinc-500">Tendência dos recebimentos, documentos e informação técnica.</p></div></div>
        <a href="{{ route('income-simulations.index', $record->id) }}" class="group relative block overflow-hidden rounded-3xl border border-indigo-200 bg-gradient-to-br from-indigo-50 via-white to-cyan-50 p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-indigo-400 hover:shadow-xl hover:shadow-indigo-950/10 dark:border-indigo-900/60 dark:from-indigo-950/50 dark:via-zinc-900 dark:to-cyan-950/30 sm:p-6">
            <div class="pointer-events-none absolute -right-10 -top-12 size-44 rounded-full bg-indigo-400/10 blur-3xl transition group-hover:bg-indigo-400/20"></div>
            <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-indigo-600 text-2xl text-white shadow-lg shadow-indigo-600/20">✦</span>
                    <div class="min-w-0">
                        <h2 class="text-base font-black text-zinc-900 dark:text-white">Calculadora Inteligente</h2>
                        <p class="mt-1 max-w-3xl text-xs leading-5 text-zinc-600 dark:text-zinc-300">Simula rendimentos, salários, subsídios e diferentes cenários financeiros, com resultados detalhados por dia, semana, mês e ano.</p>
                    </div>
                </div>
                <span class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-3 text-xs font-black text-white transition group-hover:bg-indigo-700">Abrir calculadora <span>→</span></span>
            </div>
        </a>
        <aside class="grid grid-cols-1 gap-6 xl:grid-cols-[1.35fr_1fr_0.9fr]">
            <article id="evolution" data-detail-section class="scroll-mt-28 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-lg dark:bg-violet-950/60">▥</span><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Evolução dos recebimentos</h2><p class="text-[11px] text-zinc-400">Últimos 12 meses · movimentos recebidos</p></div></div>
                <div class="mt-7 flex h-64 items-end gap-3 rounded-2xl border border-zinc-100 bg-gradient-to-b from-indigo-50/50 to-transparent px-4 pt-5 dark:border-zinc-800 dark:from-indigo-950/20">
                    @foreach($chart as $point)
                        @php $height = $point['total'] > 0 ? max(5, ($point['total'] / $chartMax) * 100) : 2; @endphp
                        <div class="group/bar flex min-w-0 flex-1 flex-col items-center justify-end gap-2" title="{{ number_format($point['total'],2,',',' ') }} {{ $currency }}"><div class="w-full origin-bottom rounded-t-lg bg-gradient-to-t from-indigo-700 via-indigo-500 to-sky-400 shadow-sm transition-all duration-500 ease-out group-hover/bar:scale-x-110 group-hover/bar:brightness-110" style="height: {{ $height }}%"></div><span class="text-[9px] font-bold text-zinc-500 dark:text-zinc-400">{{ $point['label'] }}</span></div>
                    @endforeach
                </div>
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2"><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Média mensal registada</p><p class="mt-1 text-sm font-black">{{ number_format((float)$chart->avg('total'),2,',',' ') }} {{ $currency }}</p></div><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Próximo pagamento previsto</p><p class="mt-1 text-sm font-black">{{ $nextPayment?->format('d/m/Y') ?? 'Não calculável' }}</p></div></div>
            </article>

            <article id="documents" data-detail-section class="scroll-mt-28 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-lg dark:bg-amber-950/60">▤</span><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Documentos e comprovativos</h2><p class="text-[11px] text-zinc-400">Ficheiros associados ao rendimento</p></div></div>
                <div class="mt-3 space-y-2">
                    @forelse($documents as $document)
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800"><div class="min-w-0"><p class="truncate text-xs font-bold">{{ $document->original_name }}</p><p class="text-[9px] text-zinc-400">{{ strtoupper($document->document_type) }} · {{ number_format($document->file_size / 1024,0) }} KB</p></div><div class="flex shrink-0 gap-2"><a href="{{ route('salary-documents.preview', $document) }}" target="_blank" class="text-[10px] font-black text-indigo-600">Abrir</a></div></div>
                    @empty<div class="rounded-2xl border border-dashed border-zinc-200 bg-zinc-50/70 px-4 py-8 text-center dark:border-zinc-700 dark:bg-zinc-950/50"><span class="text-2xl">▤</span><p class="mt-2 text-xs font-bold text-zinc-600 dark:text-zinc-300">Sem documentos associados</p><p class="mt-1 text-[10px] text-zinc-400">Os comprovativos deste rendimento serão apresentados nesta secção.</p></div>@endforelse
                </div>
            </article>

            <article id="system" data-detail-section class="scroll-mt-28 rounded-3xl border border-zinc-200 bg-white p-7 shadow-md sm:p-8 transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900"><div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-zinc-100 text-lg dark:bg-zinc-800">⚙</span><div><h2 class="text-xl font-black tracking-tight sm:text-2xl">Dados do sistema</h2><p class="text-[11px] text-zinc-400">Informação técnica do registo</p></div></div><dl class="mt-3 space-y-3 text-xs"><div class="flex justify-between gap-3"><dt class="text-zinc-400">Identificador</dt><dd class="font-bold">#{{ $record->id }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Criado</dt><dd class="font-bold">{{ $record->created_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Atualizado</dt><dd class="font-bold">{{ $record->updated_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Estado</dt><dd class="font-bold">{{ ['active' => 'Ativo', 'ended' => 'Terminado', 'suspended' => 'Suspenso'][$meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended')] ?? 'Ativo' }}</dd></div></dl></article>
        </aside>
    </div>
</div>
