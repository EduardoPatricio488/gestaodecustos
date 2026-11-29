<div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('hub.incomes') }}" class="inline-flex items-center gap-2 text-sm font-bold text-zinc-500 hover:text-indigo-600"><flux:icon name="arrow-left" class="size-4" /> Voltar aos rendimentos</a>
        <div class="flex gap-2">
            @if($canManage)
                <button type="button" wire:click="$set('editing', true)" class="rounded-xl border border-zinc-200 px-4 py-2 text-xs font-black text-zinc-700 dark:border-zinc-700 dark:text-zinc-200"><flux:icon name="pencil-square" class="mr-1 inline size-4" /> Editar registo</button>
                @if($canDelete)<button type="button" wire:click="deleteIncome" wire:confirm="Tens a certeza de que pretendes eliminar este rendimento fixo? Os pagamentos e documentos associados serão removidos; movimentos de recebimento existentes serão preservados." class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-black text-rose-600">Eliminar</button>@endif
            @endif
        </div>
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
                        <flux:icon name="building-office-2" class="size-8 text-white/70" />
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
        @if($canManage)
            <div class="grid gap-3 border-b border-zinc-100 bg-zinc-50/70 p-4 dark:border-zinc-800 dark:bg-zinc-950/30 sm:grid-cols-[1fr_auto] sm:items-end">
                <div><label class="mb-1 block text-[9px] font-black uppercase tracking-widest text-zinc-500">Fotografia da entidade pagadora</label><input type="file" wire:model="logoFile" accept="image/png,image/jpeg,image/webp" class="block w-full text-xs text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-100 file:px-3 file:py-2 file:text-[10px] file:font-black file:text-indigo-700 dark:text-zinc-300">@error('logoFile')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror<p class="mt-1 text-[10px] text-zinc-400">PNG, JPG ou WEBP até 5 MB. A imagem é reutilizada nos rendimentos da mesma entidade neste espaço.</p></div>
                <div class="flex gap-2"><button type="button" wire:click="uploadLogo" wire:loading.attr="disabled" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-[10px] font-black uppercase text-white">Guardar fotografia</button>@if($logoUrl)<button type="button" wire:click="removeLogo" wire:confirm="Remover a fotografia desta entidade em todos os rendimentos associados?" class="rounded-xl border border-zinc-200 px-3 py-2 text-[10px] font-black dark:border-zinc-700">Remover</button>@endif</div>
            </div>
        @endif
    </section>

    <nav class="sticky top-2 z-20 -mx-1 flex gap-2 overflow-x-auto rounded-2xl border border-zinc-200/80 bg-white/90 p-2 shadow-lg shadow-zinc-900/5 backdrop-blur-xl dark:border-zinc-700 dark:bg-zinc-900/90" aria-label="Navegação da ficha">
        @foreach([['#overview','chart-no-axes-combined','Resumo'],['#identity','id-card','Identificação'],['#financial','wallet','Financeiro'],['#history','history','Recebimentos'],['#evolution','chart-column-increasing','Evolução'],['#documents','files','Documentos'],['#system','settings-2','Sistema']] as [$href,$icon,$label])
            <a href="{{ $href }}" class="inline-flex shrink-0 items-center gap-2 rounded-xl px-3 py-2 text-[10px] font-black text-zinc-500 transition hover:bg-indigo-50 hover:text-indigo-700 dark:text-zinc-300 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200"><flux:icon name="{{ $icon }}" class="size-3.5" />{{ $label }}</a>
        @endforeach
    </nav>

    @if($editing)
        <section class="rounded-3xl border border-indigo-200 bg-white p-5 dark:border-indigo-900/50 dark:bg-zinc-900">
            <div class="mb-4 flex items-center justify-between"><div><h2 class="text-sm font-black">Editar informação do rendimento</h2><p class="mt-1 text-xs text-zinc-500">Os metadados existentes são preservados.</p></div><button type="button" wire:click="$set('editing', false)" class="text-xs font-bold text-zinc-500">Fechar</button></div>
            <form wire:submit.prevent="saveDetails" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <label class="text-xs font-bold">Designação<input wire:model="form.description" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950">@error('form.description')<span class="text-rose-600">{{ $message }}</span>@enderror</label>
                <label class="text-xs font-bold">Valor recorrente<input type="number" step="0.01" min="0.01" wire:model="form.amount" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950">@error('form.amount')<span class="text-rose-600">{{ $message }}</span>@enderror</label>
                <label class="text-xs font-bold">Entidade / empresa<input wire:model="form.company_name" placeholder="Ex.: MIND" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Tipo<select wire:model="form.detail_type" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"><option value="salary">Salário</option><option value="allowance">Subsídio</option><option value="rent">Renda</option><option value="pension">Pensão</option><option value="recurring_service">Serviço recorrente</option><option value="other">Outro</option></select></label>
                <label class="text-xs font-bold">Origem<select wire:model="form.source" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"><option value="emprego">Emprego</option><option value="imobiliario">Imobiliário</option><option value="freelance">Freelance</option><option value="investimento">Investimento</option><option value="reforma">Reforma / pensão</option><option value="bolsa">Bolsa</option><option value="outro">Outro</option></select></label>
                <label class="text-xs font-bold">Categoria<input wire:model="form.category" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Subcategoria<input wire:model="form.subcategory" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Frequência<select wire:model="form.frequency" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950">@foreach(['pontual'=>'Pontual','diario'=>'Diária','semanal'=>'Semanal','quinzenal'=>'Quinzenal','mensal'=>'Mensal','trimestral'=>'Trimestral','semestral'=>'Semestral','anual'=>'Anual','variavel'=>'Variável'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label class="text-xs font-bold">Dia habitual de pagamento<input type="number" min="1" max="31" wire:model="form.day_of_month" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Data de início<input type="date" wire:model="form.start_date" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Data de fim<input type="date" wire:model="form.end_date" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950">@error('form.end_date')<span class="text-rose-600">{{ $message }}</span>@enderror</label>
                <label class="text-xs font-bold">Método de pagamento<input wire:model="form.payment_method" placeholder="Transferência, numerário, cartão..." class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></label>
                <label class="text-xs font-bold">Estado<select wire:model="form.status" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"><option value="active">Ativo</option><option value="ended">Terminado</option><option value="suspended">Suspenso</option></select></label>
                <label class="text-xs font-bold md:col-span-2 xl:col-span-3">Notas<textarea wire:model="form.notes" rows="3" class="mt-1 w-full rounded-xl border-zinc-200 text-sm dark:border-zinc-700 dark:bg-zinc-950"></textarea></label>
                <div class="flex justify-end gap-2 md:col-span-2 xl:col-span-3"><button type="button" wire:click="$set('editing', false)" class="rounded-xl border px-4 py-2 text-xs font-bold">Cancelar</button><button type="submit" class="rounded-xl bg-indigo-600 px-5 py-2 text-xs font-black text-white">Guardar alterações</button></div>
            </form>
        </section>
    @endif

    <section id="overview" class="scroll-mt-24 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([['Recebido acumulado',$receivedTotal,'Movimentos confirmados'],['Recebido este mês',$monthTotal,'Movimentos deste mês'],['Recebido este ano',$yearTotal,'Movimentos deste ano'],['Projeção anual',$annualProjection,'Estimativa baseada no valor e frequência']] as [$label,$value,$hint])
            <article class="group rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-indigo-200 hover:shadow-lg dark:border-zinc-800 dark:bg-zinc-900"><p class="text-[9px] font-black uppercase tracking-widest text-zinc-500">{{ $label }}</p><p class="mt-2 text-2xl font-black tabular-nums">{{ $value === null ? '—' : number_format((float)$value,2,',',' ').' '.$currency }}</p><p class="mt-1 text-[10px] text-zinc-400">{{ $hint }}</p></article>
        @endforeach
    </section>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.2fr_.8fr]">
        <section class="space-y-6">
            <article id="identity" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <h2 class="text-sm font-black">Identificação do rendimento</h2>
                <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
                    @foreach([['Entidade pagadora',$companyName ?: 'Não indicada'],['Tipo',ucfirst(str_replace('_',' ',$meta['detail_type'] ?? 'Não especificado'))],['Origem',ucfirst(str_replace('_',' ',$record->source ?: 'Não indicada'))],['Categoria',$meta['category'] ?? 'Não indicada'],['Subcategoria',$meta['subcategory'] ?? 'Não indicada'],['Frequência',ucfirst($record->frequency ?: 'Não indicada')],['Dia habitual',$record->day_of_month ? 'Dia '.$record->day_of_month : 'Não indicado'],['Início',!empty($meta['start_date']) ? \Carbon\Carbon::parse($meta['start_date'])->format('d/m/Y') : 'Não indicado'],['Fim',!empty($meta['end_date']) ? \Carbon\Carbon::parse($meta['end_date'])->format('d/m/Y') : 'Sem data definida'],['Método de pagamento',$meta['payment_method'] ?? 'Não indicado'],['Conta bancária',$record->bankAccount?->name ?? 'Não associada'],['Última atualização',$record->updated_at?->format('d/m/Y H:i') ?? '—']] as [$label,$value])
                        <div><p class="text-[9px] font-black uppercase tracking-wider text-zinc-400">{{ $label }}</p><p class="mt-1 break-words text-xs font-bold">{{ $value }}</p></div>
                    @endforeach
                </div>
                @if($record->notes)<div class="mt-5 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-950"><p class="text-[9px] font-black uppercase tracking-widest text-zinc-400">Notas</p><p class="mt-2 whitespace-pre-line text-sm">{{ $record->notes }}</p></div>@endif
            </article>

            <article id="financial" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <h2 class="text-sm font-black">Composição financeira</h2><p class="mt-1 text-[10px] text-zinc-400">Só são apresentados valores existentes no registo. O traço indica informação não configurada.</p>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach([['Valor recorrente',$record->amount],['Valor bruto configurado',$gross],['Imposto / retenção',$tax],['Descontos / contribuições',$deductions],['Taxa estimada',$record->tax_estimate === null ? null : $record->tax_estimate.'%'],['Movimentos registados',$movements->count() + $payments->count()]] as [$label,$value])
                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">{{ $label }}</p><p class="mt-1 text-base font-black">{{ $value === null ? '—' : (is_numeric($value) ? number_format((float)$value,2,',',' ').' '.$currency : $value) }}</p></div>
                    @endforeach
                </div>
            </article>

            <article id="history" x-data="{ search: '' }" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-sm font-black">Histórico de recebimentos</h2><p class="mt-1 text-[10px] text-zinc-400">Movimentos efetivos e pagamentos salariais registados.</p></div><span class="rounded-full bg-zinc-100 px-3 py-1 text-[10px] font-black dark:bg-zinc-800">{{ $movements->count() + $payments->count() }} registos</span></div>
                <label class="relative w-full sm:max-w-xs"><span class="sr-only">Pesquisar recebimentos</span><flux:icon name="search" class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400" /><input x-model.debounce.200ms="search" type="search" placeholder="Pesquisar nos recebimentos..." class="w-full rounded-xl border-zinc-200 py-2 pl-9 pr-3 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label></div>
                @if($canManage && $detailType !== 'salary')
                    <form wire:submit.prevent="addMovement" class="mt-4 grid grid-cols-1 gap-3 rounded-2xl border border-indigo-100 bg-indigo-50/50 p-4 dark:border-indigo-900/40 dark:bg-indigo-950/20 sm:grid-cols-2">
                        <label class="text-[10px] font-bold">Descrição<input wire:model="movementForm.description" class="mt-1 w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label>
                        <label class="text-[10px] font-bold">Valor recebido<input type="number" min="0.01" step="0.01" wire:model="movementForm.amount" class="mt-1 w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label>
                        <label class="text-[10px] font-bold">Data de recebimento<input type="date" wire:model="movementForm.received_at" class="mt-1 w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label>
                        <label class="text-[10px] font-bold">Conta bancária (opcional)<select wire:model="movementForm.bank_account_id" class="mt-1 w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-950"><option value="">Não associar</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</select></label>
                        <label class="text-[10px] font-bold sm:col-span-2">Notas (opcional)<input wire:model="movementForm.notes" class="mt-1 w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-950"></label>
                        <div class="flex justify-end sm:col-span-2"><button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-[10px] font-black uppercase text-white">Registar recebimento</button></div>
                        @error('movementForm.amount')<p class="text-xs text-rose-600 sm:col-span-2">{{ $message }}</p>@enderror
                    </form>
                @endif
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
                <h2 class="text-sm font-black">Evolução dos recebimentos</h2><p class="mt-1 text-[10px] text-zinc-400">Últimos 12 meses · apenas movimentos registados como recebidos.</p>
                <div class="mt-5 flex h-48 items-end gap-2 border-b border-zinc-200 pb-2 dark:border-zinc-700">
                    @foreach($chart as $point)
                        @php $height = $point['total'] > 0 ? max(5, ($point['total'] / $chartMax) * 100) : 2; @endphp
                        <div class="flex min-w-0 flex-1 flex-col items-center justify-end gap-2" title="{{ number_format($point['total'],2,',',' ') }} {{ $currency }}"><div class="w-full origin-bottom rounded-t-md bg-gradient-to-t from-indigo-700 via-indigo-500 to-sky-400 shadow-sm transition-all duration-700 ease-out hover:scale-x-110 hover:brightness-110" style="height: {{ $height }}%"></div><span class="text-[8px] font-bold text-zinc-400">{{ $point['label'] }}</span></div>
                    @endforeach
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3"><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Média mensal registada</p><p class="mt-1 text-sm font-black">{{ number_format((float)$chart->avg('total'),2,',',' ') }} {{ $currency }}</p></div><div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950"><p class="text-[9px] font-bold uppercase text-zinc-400">Próximo pagamento previsto</p><p class="mt-1 text-sm font-black">{{ $nextPayment?->format('d/m/Y') ?? 'Não calculável' }}</p></div></div>
            </article>

            <article id="documents" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                <h2 class="text-sm font-black">Documentos e comprovativos</h2>
                @if($canManage)
                    <form wire:submit.prevent="uploadDocument" class="mt-4 space-y-3 rounded-2xl bg-zinc-50 p-3 dark:bg-zinc-950"><input type="file" wire:model="documentFile" accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full text-[10px] text-zinc-500"><select wire:model="documentType" class="w-full rounded-lg border-zinc-200 text-xs dark:border-zinc-700 dark:bg-zinc-900"><option value="contract">Contrato</option><option value="payslip">Recibo de vencimento</option><option value="irs">IRS</option><option value="payment_proof">Comprovativo de pagamento</option><option value="other">Outro</option></select><button type="submit" class="w-full rounded-xl bg-zinc-900 px-4 py-2 text-[10px] font-black uppercase text-white dark:bg-white dark:text-zinc-900">Guardar documento</button>@error('documentFile')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror</form>
                @endif
                <div class="mt-3 space-y-2">
                    @forelse($documents as $document)
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800"><div class="min-w-0"><p class="truncate text-xs font-bold">{{ $document->original_name }}</p><p class="text-[9px] text-zinc-400">{{ strtoupper($document->document_type) }} · {{ number_format($document->file_size / 1024,0) }} KB</p></div><div class="flex shrink-0 gap-2"><a href="{{ route('salary-documents.preview', $document) }}" target="_blank" class="text-[10px] font-black text-indigo-600">Abrir</a>@if($canManage)<button type="button" wire:click="deleteDocument({{ $document->id }})" wire:confirm="Eliminar este documento?" class="text-[10px] font-black text-rose-600">Eliminar</button>@endif</div></div>
                    @empty<p class="py-4 text-center text-xs text-zinc-400">Sem documentos associados.</p>@endforelse
                </div>
            </article>

            <article id="system" class="scroll-mt-24 rounded-3xl border border-zinc-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900"><h2 class="text-sm font-black">Dados do sistema</h2><dl class="mt-3 space-y-3 text-xs"><div class="flex justify-between gap-3"><dt class="text-zinc-400">Identificador</dt><dd class="font-bold">#{{ $record->id }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Criado</dt><dd class="font-bold">{{ $record->created_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Atualizado</dt><dd class="font-bold">{{ $record->updated_at?->format('d/m/Y H:i') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-zinc-400">Estado</dt><dd class="font-bold">{{ ['active' => 'Ativo', 'ended' => 'Terminado', 'suspended' => 'Suspenso'][$meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended')] ?? 'Ativo' }}</dd></div></dl></article>
        </aside>
    </div>
</div>
