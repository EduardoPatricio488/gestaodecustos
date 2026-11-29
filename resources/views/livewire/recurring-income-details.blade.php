<div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('hub.incomes') }}" class="inline-flex items-center gap-2 text-sm font-bold text-zinc-500 hover:text-indigo-600"><span aria-hidden="true">←</span> Voltar aos rendimentos</a>
        <span class="rounded-full bg-zinc-100 px-3 py-2 text-[10px] font-bold text-zinc-500 dark:bg-zinc-800">Modo de consulta</span>
    </div>

    <section class="overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="bg-gradient-to-br from-indigo-950 via-slate-900 to-zinc-950 px-6 py-9 text-center text-white sm:px-8 sm:py-10">
            <div class="mx-auto flex max-w-3xl flex-col items-center">
                @if($logoUrl)
                    <div class="mb-5 flex min-h-24 w-full items-center justify-center">
                        <img src="{{ $logoUrl }}" alt="Logótipo de {{ $companyName }}" class="max-h-28 max-w-[min(80%,320px)] object-contain drop-shadow-[0_8px_24px_rgba(0,0,0,0.18)] sm:max-h-32">
                    </div>
                @else
                    <div class="mb-5 flex size-16 items-center justify-center rounded-2xl border border-white/15 bg-white/5">
                        <span class="text-3xl" aria-hidden="true">🏢</span>
                    </div>
                @endif
                <p class="text-[10px] font-black uppercase tracking-[0.22em] text-indigo-200">Ficha individual · Rendimento fixo #{{ $record->id }}</p>
                <h1 class="mt-2 text-2xl font-black sm:text-3xl">{{ $record->description }}</h1>
                <p class="mt-1 text-sm text-slate-300">{{ $companyName ?: 'Entidade pagadora não identificada' }} · {{ ucfirst(str_replace('_',' ', $record->source ?: 'outro')) }}</p>
                <div class="mt-3 flex flex-wrap justify-center gap-2 text-[10px] font-bold">
                    <span class="rounded-full px-3 py-1 {{ $statusKey === 'active' ? 'bg-emerald-400/15 text-emerald-200' : ($statusKey === 'ended' ? 'bg-zinc-400/15 text-zinc-200' : 'bg-amber-400/15 text-amber-200') }}">{{ ['active' => 'Ativo', 'ended' => 'Terminado', 'suspended' => 'Suspenso'][$meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended')] ?? 'Ativo' }}</span>
                    <span class="rounded-full bg-white/10 px-3 py-1">{{ ucfirst(str_replace('_',' ', $meta['detail_type'] ?? 'tipo não especificado')) }}</span>
                    <span class="rounded-full bg-white/10 px-3 py-1">Criado em {{ $record->created_at?->format('d/m/Y') ?? '—' }}</span>
                </div>
                <div class="mt-6 rounded-2xl border border-white/10 bg-white/5 px-7 py-4 shadow-inner">
                    <p class="text-[9px] font-black uppercase tracking-widest text-slate-300">Valor recorrente</p>
                    <p class="mt-1 text-3xl font-black tabular-nums">{{ number_format((float)$record->amount,2,',',' ') }} {{ $currency }}</p>
                    <p class="mt-1 text-xs text-slate-300">{{ ucfirst($record->frequency ?: 'mensal') }}</p>
                </div>
            </div>
        </div>
    </section>

    <nav class="sticky top-2 z-20 -mx-1 flex gap-2 overflow-x-auto rounded-2xl border border-zinc-200/80 bg-white/90 p-2 shadow-lg shadow-zinc-900/5 backdrop-blur-xl dark:border-zinc-700 dark:bg-zinc-900/90" aria-label="Navegação da ficha">
        @foreach([['#overview','Resumo'],['#identity','Identificação'],['#financial','Financeiro'],['#history','Recebimentos'],['#evolution','Evolução'],['#documents','Documentos'],['#system','Sistema']] as [$href,$label])
            <a href="{{ $href }}" class="inline-flex shrink-0 items-center rounded-xl px-3 py-2 text-[10px] font-black text-zinc-500 transition hover:bg-indigo-50 hover:text-indigo-700 dark:text-zinc-300 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200">{{ $label }}</a>
        @endforeach
    </nav>

    <section id="overview" class="scroll-mt-24 space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-2"><div><p class="text-[10px] font-black uppercase tracking-[0.2em] text-indigo-600 dark:text-indigo-300">Visão geral</p><h2 class="mt-1 text-lg font-black tracking-tight">Resumo financeiro</h2></div><p class="text-xs text-zinc-400">Valores associados a este rendimento</p></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([['Recebido acumulado',$receivedTotal,'Movimentos confirmados','↗','from-emerald-500/10'],['Recebido este mês',$monthTotal,'Movimentos deste mês','◷','from-sky-500/10'],['Recebido este ano',$yearTotal,'Movimentos deste ano','▤','from-violet-500/10'],['Projeção anual',$annualProjection,'Estimativa pela frequência','⌁','from-amber-500/10']] as [$label,$value,$hint,$symbol,$tint])
                <article class="group relative overflow-hidden rounded-2xl border border-zinc-200 bg-gradient-to-br {{ $tint }} via-white to-white p-4 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg dark:border-zinc-800 dark:via-zinc-900 dark:to-zinc-900">
                    <div class="flex items-start justify-between gap-3"><p class="text-[10px] font-black uppercase tracking-wider text-zinc-500">{{ $label }}</p><span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-white/80 text-base font-black text-zinc-600 shadow-sm dark:bg-zinc-800 dark:text-zinc-200">{{ $symbol }}</span></div>
                    <p class="mt-4 text-2xl font-black tracking-tight tabular-nums sm:text-[1.7rem]">{{ $value === null ? '—' : number_format((float)$value,2,',',' ').' '.$currency }}</p><p class="mt-1 text-[11px] text-zinc-500">{{ $hint }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_.8fr]">
        <section class="space-y-6">
            <article id="identity" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-lg dark:bg-indigo-950/60">▦</span><div><h2 class="text-base font-black tracking-tight">Identificação do rendimento</h2><p class="text-[11px] text-zinc-400">Entidade, classificação e condições</p></div></div>
                <div class="mt-5 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach([['Entidade pagadora',$companyName ?: 'Não indicada'],['Tipo',ucfirst(str_replace('_',' ',$meta['detail_type'] ?? 'Não especificado'))],['Origem',ucfirst(str_replace('_',' ',$record->source ?: 'Não indicada'))],['Categoria',$meta['category'] ?? 'Não indicada'],['Subcategoria',$meta['subcategory'] ?? 'Não indicada'],['Frequência',ucfirst($record->frequency ?: 'Não indicada')],['Dia habitual',$record->day_of_month ? 'Dia '.$record->day_of_month : 'Não indicado'],['Início',!empty($meta['start_date']) ? \Carbon\Carbon::parse($meta['start_date'])->format('d/m/Y') : 'Não indicado'],['Fim',!empty($meta['end_date']) ? \Carbon\Carbon::parse($meta['end_date'])->format('d/m/Y') : 'Sem data definida'],['Método de pagamento',$meta['payment_method'] ?? 'Não indicado'],['Conta bancária',$record->bankAccount?->name ?? 'Não associada'],['Última atualização',$record->updated_at?->format('d/m/Y H:i') ?? '—']] as [$label,$value])
                        <div class="min-w-0 rounded-xl border border-zinc-100 bg-zinc-50/70 p-3 dark:border-zinc-800 dark:bg-zinc-950/60"><p class="text-[9px] font-black uppercase tracking-wider text-zinc-400">{{ $label }}</p><p class="mt-1.5 break-words text-xs font-bold leading-relaxed text-zinc-800 dark:text-zinc-100">{{ $value }}</p></div>
                    @endforeach
                </div>
                @if($record->notes)<div class="mt-5 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-950"><p class="text-[9px] font-black uppercase tracking-widest text-zinc-400">Notas</p><p class="mt-2 whitespace-pre-line text-sm">{{ $record->notes }}</p></div>@endif
            </article>

            <article id="financial" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-lg dark:bg-emerald-950/60">€</span><div><h2 class="text-base font-black tracking-tight">Composição financeira</h2><p class="text-[11px] text-zinc-400">Valores configurados neste registo</p></div></div><p class="mt-3 rounded-xl bg-zinc-50 px-3 py-2 text-[10px] text-zinc-500 dark:bg-zinc-950">Apenas são apresentados valores existentes. “—” significa que a informação não está configurada.</p>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach([['Valor recorrente',$record->amount],['Valor bruto configurado',$gross],['Imposto / retenção',$tax],['Descontos / contribuições',$deductions],['Taxa estimada',$record->tax_estimate === null ? null : $record->tax_estimate.'%'],['Movimentos registados',$movements->count() + $payments->count()]] as [$label,$value])
                        <div class="rounded-xl border border-zinc-100 bg-gradient-to-br from-zinc-50 to-white p-3 dark:border-zinc-800 dark:from-zinc-950 dark:to-zinc-900"><p class="min-h-7 text-[9px] font-black uppercase leading-relaxed tracking-wide text-zinc-400">{{ $label }}</p><p class="mt-2 break-words text-base font-black tabular-nums">{{ $value === null ? '—' : (is_numeric($value) ? number_format((float)$value,2,',',' ').' '.$currency : $value) }}</p></div>
                    @endforeach
                </div>
            </article>

            <article id="history" x-data="{ search: '' }" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-base font-black tracking-tight">Histórico de recebimentos</h2><p class="mt-1 text-[11px] text-zinc-400">Movimentos efetivos e pagamentos salariais registados.</p></div><span class="rounded-full bg-zinc-100 px-3 py-1 text-[10px] font-black dark:bg-zinc-800">{{ $movements->count() + $payments->count() }} registos</span></div>
                <label class="relative w-full sm:max-w-xs"><span class="sr-only">Pesquisar recebimentos</span><span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-zinc-400" aria-hidden="true">⌕</span><input x-model.debounce.200ms="search" type="search" placeholder="Pesquisar nos recebimentos..." class="w-full rounded-xl border-zinc-200 py-2 pl-9 pr-3 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label></div>
                <div class="mt-4 space-y-2">
                    @forelse($movements as $movement)
                        <div x-show="!search || $el.innerText.toLowerCase().includes(search.toLowerCase())" x-transition.opacity class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-100 p-3 transition hover:border-emerald-200 hover:bg-emerald-50/30 dark:border-zinc-800 dark:hover:bg-emerald-950/10"><div><p class="text-xs font-bold">{{ $movement->description }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $movement->received_at?->format('d/m/Y') ?? 'Data não indicada' }} · {{ $movement->bankAccount?->name ?? 'Conta não associada' }}</p>@if($movement->notes)<p class="mt-1 text-[10px] text-zinc-500">{{ $movement->notes }}</p>@endif</div><p class="text-sm font-black text-emerald-600">+{{ number_format((float)($movement->amount_converted ?? $movement->amount),2,',',' ') }} {{ $currency }}</p></div>
                    @empty
                        @if($payments->isEmpty())<p class="rounded-xl border border-dashed border-zinc-200 p-5 text-center text-xs text-zinc-400">Ainda não existem recebimentos associados. Podes registar o primeiro movimento acima.</p>@endif
                    @endforelse
                    @foreach($payments as $payment)
                        <div x-show="!search || $el.innerText.toLowerCase().includes(search.toLowerCase())" x-transition.opacity class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-100 p-3 transition hover:border-indigo-200 hover:bg-indigo-50/30 dark:border-zinc-800 dark:hover:bg-indigo-950/10"><div><p class="text-xs font-bold">Pagamento salarial · {{ \Carbon\Carbon::create((int)$payment->payment_year,(int)$payment->payment_month,1)->translatedFormat('F Y') }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $payment->paid_at?->format('d/m/Y') ?? 'Data não indicada' }} · {{ $payment->bankAccount?->name ?? 'Conta não associada' }} · {{ ['paid' => 'Pago', 'pending' => 'Pendente', 'late' => 'Atrasado'][$payment->status] ?? $payment->status }}</p><p class="mt-1 text-[9px] text-zinc-500">Bruto: {{ number_format((float)$payment->salary_base_gross,2,',',' ') }} · SS: {{ number_format((float)$payment->social_security,2,',',' ') }} · IRS: {{ number_format((float)$payment->irs,2,',',' ') }} · Alimentação: {{ number_format((float)$payment->meal_allowance,2,',',' ') }} {{ $currency }}</p></div><p class="text-sm font-black {{ $payment->status === 'paid' ? 'text-emerald-600' : 'text-amber-600' }}">{{ number_format((float)$payment->net_received,2,',',' ') }} {{ $currency }}</p></div>
                    @endforeach
                </div>
            </article>
        </section>

        <aside class="space-y-6">
            <article id="evolution" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-lg dark:bg-violet-950/60">▥</span><div><h2 class="text-base font-black tracking-tight">Evolução dos recebimentos</h2><p class="text-[11px] text-zinc-400">Últimos 12 meses · movimentos recebidos</p></div></div>
                <div class="mt-5 flex h-48 items-end gap-2 border-b border-zinc-200 pb-2 dark:border-zinc-700">
                    @foreach($chart as $point)
                        @php $height = $point['total'] > 0 ? max(5, ($point['total'] / $chartMax) * 100) : 2; @endphp
                        <div class="flex min-w-0 flex-1 flex-col items-center justify-end gap-2" title="{{ number_format($point['total'],2,',',' ') }} {{ $currency }}"><div class="w-full origin-bottom rounded-t-md bg-gradient-to-t from-indigo-700 via-indigo-500 to-sky-400 shadow-sm transition-all duration-700 ease-out hover:scale-x-110 hover:brightness-110" style="height: {{ $height }}%"></div><span class="text-[8px] font-bold text-zinc-400">{{ $point['label'] }}</span></div>
                    @endforeach
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3"><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Média mensal registada</p><p class="mt-1 text-sm font-black">{{ number_format((float)$chart->avg('total'),2,',',' ') }} {{ $currency }}</p></div><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Próximo pagamento previsto</p><p class="mt-1 text-sm font-black">{{ $nextPayment?->format('d/m/Y') ?? 'Não calculável' }}</p></div></div>
            </article>

            <article id="documents" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-lg dark:bg-amber-950/60">▤</span><div><h2 class="text-base font-black tracking-tight">Documentos e comprovativos</h2><p class="text-[11px] text-zinc-400">Ficheiros associados ao rendimento</p></div></div>
                <div class="mt-3 space-y-2">
                    @forelse($documents as $document)
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800"><div class="min-w-0"><p class="truncate text-xs font-bold">{{ $document->original_name }}</p><p class="text-[9px] text-zinc-400">{{ strtoupper($document->document_type) }} · {{ number_format($document->file_size / 1024,0) }} KB</p></div><div class="flex shrink-0 gap-2"><a href="{{ route('salary-documents.preview', $document) }}" target="_blank" class="text-[10px] font-black text-indigo-600">Abrir</a></div></div>
                    @empty<p class="py-4 text-center text-xs text-zinc-400">Sem documentos associados.</p>@endforelse
                </div>
            </article>

            <article id="system" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900"><div class="flex items-center gap-3"><span class="flex size-9 items-center justify-center rounded-xl bg-zinc-100 text-lg dark:bg-zinc-800">⚙</span><div><h2 class="text-base font-black tracking-tight">Dados do sistema</h2><p class="text-[11px] text-zinc-400">Informação técnica do registo</p></div></div><dl class="mt-3 space-y-3 text-xs"><div class="flex justify-between gap-3"><dt class="text-zinc-400">Identificador</dt><dd class="font-bold">#{{ $record->id }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Criado</dt><dd class="font-bold">{{ $record->created_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Atualizado</dt><dd class="font-bold">{{ $record->updated_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Estado</dt><dd class="font-bold">{{ ['active' => 'Ativo', 'ended' => 'Terminado', 'suspended' => 'Suspenso'][$meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended')] ?? 'Ativo' }}</dd></div></dl></article>
        </aside>
    </div>
</div>
