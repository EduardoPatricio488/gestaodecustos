<div x-data="{ salaryMode: @entangle('salaryFormMode').live }" class="space-y-4">
                    @if($showContractScanReview)
                        <div class="fixed inset-0 z-[90] flex items-center justify-center bg-zinc-950/70 p-4">
                            <section role="dialog" aria-modal="true" aria-label="Rever análise do contrato" class="max-h-[80vh] w-full max-w-lg space-y-4 overflow-y-auto rounded-2xl border border-indigo-200 bg-white p-5 text-sm shadow-xl dark:border-indigo-800 dark:bg-zinc-900">
                                <div>
                                    <h2 class="text-base font-black text-indigo-700 dark:text-indigo-300">Rever análise do contrato</h2>
                                    <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Confirma os dados no contrato. A lista mostra o que a IA identificou; os campos do formulário podem ter sido alterados depois da análise.</p>
                                </div>
                                @if(count($contractScanSummary))
                                    <dl class="space-y-1 rounded-xl bg-zinc-50 p-3 text-xs dark:bg-zinc-800">
                                        @foreach($contractScanSummary as $label => $value)
                                            <div><dt class="inline font-bold">{{ $label }}:</dt> <dd class="inline whitespace-pre-line">{{ $value }}</dd></div>
                                        @endforeach
                                    </dl>
                                @else
                                    <p class="text-xs text-zinc-600 dark:text-zinc-400">A IA não identificou dados para apresentar. Revê o formulário ou analisa uma fotografia mais nítida.</p>
                                @endif
                                <div class="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs dark:border-amber-800 dark:bg-amber-950/30">
                                    <h3 class="font-black text-amber-800 dark:text-amber-200">Folgas sugeridas pela IA</h3>
                                    @forelse($contractScanSuggestions as $index => $suggestion)
                                        <label class="flex items-start gap-2">
                                            <input type="checkbox" wire:model="contractScanSelectedDays" value="{{ $index }}" class="mt-0.5 rounded border-amber-300 text-amber-600">
                                            <span><strong>{{ $suggestion['date'] === 'carnival' ? 'Terça-feira de Carnaval · anual (confirma se é este o dia)' : ($suggestion['annual'] ? substr($suggestion['date'], 3, 2).'/'.substr($suggestion['date'], 0, 2).' · anual' : \Carbon\Carbon::parse($suggestion['date'])->format('d/m/Y')) }}</strong><br>Trecho identificado: «{{ $suggestion['excerpt'] }}»</span>
                                        </label>
                                    @empty
                                        <p>Não foi identificada nenhuma folga com data reconhecível. Isto não garante que não exista no contrato; revê a fotografia ou tenta novamente.</p>
                                    @endforelse
                                    @if(count($contractScanSuggestions))
                                        <p>Seleciona apenas folgas sem subsídio de alimentação. Serão adicionadas ao calendário ao guardar; datas sem ano repetem-se enquanto o contrato estiver ativo.</p>
                                    @endif
                                    @error('contractScanSelectedDays.*')<p role="alert" class="text-rose-600">Seleciona apenas sugestões válidas.</p>@enderror
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="cancelContractScanReview" class="rounded-xl border border-zinc-300 px-4 py-2 text-xs font-bold">Voltar ao formulário</button>
                                    <button type="button" wire:click="confirmContractScanReview" wire:loading.attr="disabled" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white disabled:opacity-50">Confirmar e continuar</button>
                                </div>
                            </section>
                        </div>
                    @endif
                    @if($showPendingStatementSalaryPrompt)
                        <div class="fixed inset-0 z-[80] flex items-center justify-center bg-zinc-950/70 p-4">
                        <section role="dialog" aria-modal="true" aria-label="Associar ordenados do extrato" class="max-h-[80vh] w-full max-w-lg space-y-3 overflow-y-auto rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm shadow-xl dark:border-amber-800 dark:bg-zinc-900">
                            <p class="font-bold">Queres associar os ordenados pendentes do extrato a este contrato?</p>
                            <ul class="space-y-1 text-xs">
                                @foreach($this->pendingStatementSalaries as $pendingSalary)
                                    <li>{{ $pendingSalary->received_at->format('d/m/Y') }} — {{ number_format((float) $pendingSalary->amount, 2, ',', ' ') }} € @if($pendingSalary->bank_account_id) · {{ $this->pendingStatementAccounts->firstWhere('id', $pendingSalary->bank_account_id)?->name ?? 'Conta indisponível' }} @endif</li>
                                @endforeach
                            </ul>
                            <p class="text-xs">Ao associar, os ordenados serão registados como receitas. Os valores já incluídos num saldo disponível do extrato não serão somados novamente.</p>
                            @if($this->pendingStatementSalaries->contains(fn ($salary) => ! $salary->bank_account_id))
                                <label class="block text-xs font-bold">Conta dos ordenados sem conta identificada
                                    <select wire:model="pendingStatementSalaryAccountId" class="mt-1 w-full rounded-xl border border-zinc-300 bg-white p-2 dark:bg-zinc-900">
                                        <option value="">Seleciona uma conta</option>
                                        @foreach($this->pendingStatementAccounts as $account)
                                            <option value="{{ $account->id }}">{{ $account->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                @error('pendingStatementSalaryAccountId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            @endif
                            @foreach($this->pendingStatementPayments as $pendingPayment)
                                <label class="block text-xs font-bold">Previsão pendente de {{ sprintf('%02d/%04d', $pendingPayment->payment_month, $pendingPayment->payment_year) }}
                                    <select wire:model="pendingStatementSalaryChoices.{{ app(\App\Services\StatementSalaryImportService::class)->pendingChoiceKey($pendingPayment) }}" class="mt-1 w-full rounded-xl border border-zinc-300 bg-white p-2 dark:bg-zinc-900">
                                        <option value="">Escolhe como tratar a previsão</option>
                                        <option value="keep">Manter como outro pagamento previsto</option>
                                        <option value="replace">Substituir pela entrada do extrato</option>
                                    </select>
                                </label>
                            @endforeach
                            @error('pendingStatementSalary') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <div class="flex gap-2">
                                <button type="button" wire:click="resolvePendingStatementSalaries(true)" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white">Sim, associar</button>
                                <button type="button" wire:click="resolvePendingStatementSalaries(false)" class="rounded-xl border border-zinc-300 px-4 py-2 text-xs font-bold">Não, manter pendentes</button>
                            </div>
                        </section>
                        </div>
                    @endif
                    <div class="grid grid-cols-2 gap-2 rounded-2xl bg-zinc-100 p-1 dark:bg-zinc-800">
                        <button type="button" x-on:click="salaryMode = 'manual'" x-bind:class="salaryMode === 'manual' ? 'bg-white text-indigo-600 shadow dark:bg-zinc-900' : 'text-zinc-500'" class="rounded-xl px-3 py-3 text-[10px] font-black uppercase transition">Preencher manualmente</button>
                        <button type="button" x-on:click="salaryMode = 'scanner'" x-bind:class="salaryMode === 'scanner' ? 'bg-white text-indigo-600 shadow dark:bg-zinc-900' : 'text-zinc-500'" class="rounded-xl px-3 py-3 text-[10px] font-black uppercase transition">Scanner do contrato IA</button>
                    </div>

                    <section class="space-y-3 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
                        <div>
                            <label class="block text-[10px] font-black uppercase tracking-widest text-zinc-600 dark:text-zinc-300">Fotografia / logótipo da empresa</label>
                            <p class="mt-1 text-[10px] leading-4 text-zinc-500">A imagem será apresentada no cabeçalho da ficha deste rendimento fixo e reutilizada noutros salários da mesma empresa.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            @if($recCompanyLogoFile)
                                <img src="{{ $recCompanyLogoFile->temporaryUrl() }}" alt="Pré-visualização do logótipo selecionado" class="h-20 w-20 rounded-xl border border-zinc-200 bg-white object-contain p-2 dark:border-zinc-700">
                            @elseif($recCompanyLogoPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($recCompanyLogoPath))
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($recCompanyLogoPath) }}" alt="Logótipo atual da empresa" class="h-20 w-20 rounded-xl border border-zinc-200 bg-white object-contain p-2 dark:border-zinc-700">
                            @else
                                <div class="flex h-20 w-20 items-center justify-center rounded-xl border border-dashed border-zinc-300 bg-zinc-50 text-2xl text-zinc-400 dark:border-zinc-700 dark:bg-zinc-900">🏢</div>
                            @endif
                            <label class="flex min-h-20 flex-1 cursor-pointer flex-col justify-center rounded-xl border-2 border-dashed border-indigo-200 bg-indigo-50/50 px-4 py-3 transition hover:border-indigo-400 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                                <span class="text-xs font-black text-indigo-700 dark:text-indigo-300">Escolher fotografia da empresa</span>
                                <span class="mt-1 text-[10px] text-zinc-500">JPG, PNG ou WEBP · máximo 5 MB</span>
                                <input type="file" wire:model="recCompanyLogoFile" accept="image/jpeg,image/png,image/webp" class="sr-only">
                            </label>
                        </div>
                        @error('recCompanyLogoFile')<p role="alert" class="text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                        <div wire:loading wire:target="recCompanyLogoFile" class="text-xs font-semibold text-indigo-600">A carregar fotografia...</div>
                    </section>

                    <section x-cloak x-show="salaryMode === 'scanner'">
                        <section class="space-y-4 rounded-3xl border border-indigo-200 bg-indigo-50/70 p-5 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                            <div>
                                <h3 class="text-sm font-black uppercase text-indigo-700 dark:text-indigo-300">Ler fotografia do contrato</h3>
                                <p class="mt-1 text-xs leading-5 text-zinc-600 dark:text-zinc-300">Carrega uma fotografia nítida do contrato. A IA identifica os dados profissionais, remuneração, subsídios e benefícios e preenche o formulário. Podes rever e corrigir tudo antes de confirmar.</p>
                                <p class="mt-2 text-xs leading-5 text-zinc-600 dark:text-zinc-300">Ao analisar, a fotografia e os dados visíveis no contrato são enviados ao fornecedor de IA (OpenRouter).</p>
                            </div>
                            <label class="flex min-h-36 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-indigo-300 bg-white p-5 text-center dark:border-indigo-800 dark:bg-zinc-900">
                                <flux:icon name="camera" class="mb-2 size-8 text-indigo-500" />
                                <span class="text-xs font-black text-zinc-700 dark:text-zinc-200">Escolher fotografia do contrato</span>
                                <span class="mt-1 text-[10px] text-zinc-500">JPG, PNG ou WEBP · máximo 10 MB</span>
                                <input type="file" wire:model="contractScanPhoto" accept="image/jpeg,image/png,image/webp" capture="environment" class="sr-only">
                            </label>
                            @if($contractScanPhoto)
                                <p class="text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ $contractScanPhoto->getClientOriginalName() }}</p>
                                <img src="{{ $contractScanPhoto->temporaryUrl() }}" alt="Pré-visualização do contrato" class="mx-auto max-h-64 rounded-xl border border-zinc-200 object-contain dark:border-zinc-700">
                            @endif
                            @error('contractScanPhoto')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                            <div wire:loading wire:target="contractScanPhoto" class="text-xs font-semibold text-indigo-600">A carregar fotografia...</div>
                            <button type="button" wire:click="scanEmploymentContract" wire:loading.attr="disabled" wire:target="scanEmploymentContract,contractScanPhoto" @disabled(! $contractScanPhoto || $contractScanProcessing) class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 text-xs font-black uppercase text-white shadow-lg shadow-indigo-600/20 disabled:cursor-not-allowed disabled:opacity-50">
                                <flux:icon name="sparkles" class="size-4" />
                                <span wire:loading.remove wire:target="scanEmploymentContract">Analisar contrato com IA</span>
                                <span wire:loading wire:target="scanEmploymentContract">A analisar fotografia...</span>
                            </button>
                            <p class="text-[10px] leading-4 text-zinc-500">A análise pode falhar em fotografias pouco nítidas. Os dados só são guardados quando confirmares o contrato.</p>
                        </section>
                    </section>
                    <section x-cloak x-show="salaryMode !== 'scanner'" class="space-y-4">
                    @if($contractScanCompleted)
                        <p class="rounded-xl border border-indigo-200 bg-indigo-50 p-3 text-xs text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/30 dark:text-indigo-300">As sugestões da IA serão apresentadas para revisão ao confirmar o contrato.</p>
                    @endif
                    {{-- DESCRIÇÃO --}}
                    <div class="relative">
                        <label class="absolute left-4 -top-2.5 px-2 bg-white dark:bg-zinc-900 text-[10px] font-black uppercase text-indigo-600 z-10">Nome da Empresa</label>
                        <input type="text" wire:model.live.debounce.500ms="recDescription" placeholder="Ex: Salário Mensal - Empresa X" class="w-full h-14 bg-zinc-50 dark:bg-zinc-950 border-2 border-zinc-100 dark:border-zinc-800 rounded-2xl px-5 text-sm font-bold text-zinc-900 dark:text-white outline-none focus:border-indigo-500 transition-all">
                    </div>
                    @if(count($this->pendingStatementCompanyNames))
                        <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-3 text-xs dark:border-indigo-800 dark:bg-indigo-950/30">
                            <p class="font-bold text-indigo-700 dark:text-indigo-300">Sugestão do extrato:</p>
                            <button type="button" wire:click="usePendingStatementCompany" class="mt-1 text-left font-bold text-indigo-700 underline hover:text-indigo-900 dark:text-indigo-300">
                                {{ $this->pendingStatementCompanyNames[0] }}
                            </button>
                            <p class="mt-1 text-zinc-600 dark:text-zinc-400">Seleciona o nome para o preencher. Os ordenados pendentes só serão associados se confirmares.</p>
                        </div>
                    @elseif(! $editingFixedId)
                        <p class="text-xs text-zinc-500">Sem sugestões do extrato. Para obter uma, importa e confirma um extrato com um ordenado ainda sem contrato.</p>
                    @endif

                    <section class="space-y-3 rounded-3xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950">
                        <h3 class="text-[10px] font-black uppercase tracking-widest text-zinc-500">Dados profissionais e contrato</h3>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <input type="text" wire:model="recPosition" placeholder="Cargo / função" class="h-11 rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                            <input type="text" wire:model="recDepartment" placeholder="Departamento" class="h-11 rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                            <select wire:model.live="recContractType" class="h-11 rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                                <option value="sem_termo">Contrato sem termo</option><option value="termo_certo">Termo certo</option><option value="termo_incerto">Termo incerto</option><option value="estagio">Estágio</option><option value="prestacao_servicos">Prestação de serviços</option><option value="outro">Outro</option>
                            </select>
                            <select wire:model="recContractStatus" class="h-11 rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                                <option value="active">Ativo</option><option value="ended">Terminado</option><option value="suspended">Suspenso</option>
                            </select>
                            <label class="text-[9px] font-bold uppercase text-zinc-500">Data de início<input type="date" wire:model="recStartDate" class="mt-1 h-11 w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"></label>
                            @if($recContractType !== 'sem_termo')
                                <label class="text-[9px] font-bold uppercase text-zinc-500">Data de fim<input type="date" wire:model="recEndDate" class="mt-1 h-11 w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"></label>
                            @endif
                            @unless($editingFixedId)
                                <label class="text-[9px] font-bold uppercase text-zinc-500">Estado da retenção<select wire:model.live="recWithholdingStatus" class="mt-1 h-11 w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"><option value="normal">Retenção normal estimada</option><option value="exempt">Sem retenção na fonte</option></select></label>
                            @endunless
                        </div>
                        <p class="text-[10px] text-zinc-500">O dia habitual de pagamento é configurado abaixo. O cálculo fiscal disponível é uma estimativa para o Continente em 2026.</p>
                    </section>

                    {{-- VALORES BRUTO / LÍQUIDO --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="relative">
                            <label class="absolute left-4 -top-2.5 px-2 bg-white dark:bg-zinc-900 text-[10px] font-black uppercase text-zinc-400 z-10">Valor Bruto (€)</label>
                            <input type="number" step="0.01" wire:model.live="recSalaryGross" placeholder="0,00" class="w-full h-14 bg-zinc-50 dark:bg-zinc-950 border-2 border-zinc-100 dark:border-zinc-800 rounded-2xl px-5 text-lg font-black text-zinc-900 dark:text-white outline-none focus:border-indigo-500 transition-all">
                        </div>
                        <div class="relative">
                            <label class="absolute left-4 -top-2.5 px-2 bg-white dark:bg-zinc-900 text-[10px] font-black uppercase text-emerald-600 z-10">Resultado Líquido (€)</label>
                            <input type="number" step="0.01" wire:model.live="recAmount" class="w-full h-14 bg-emerald-50 dark:bg-emerald-900/10 border-2 border-emerald-500/30 rounded-2xl px-5 text-lg font-black text-emerald-600 outline-none" readonly>
                        </div>
                    </div>
                    {{-- IRS JOVEM --}}
                    <div class="p-4 bg-indigo-50 dark:bg-indigo-900/10 rounded-3xl border border-indigo-100 dark:border-indigo-900/30 space-y-3">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" wire:model.live="recIrsJovem" class="mt-0.5 rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500">
                            <span>
                                <span class="block text-sm font-black text-indigo-700 dark:text-indigo-300">Tenho IRS Jovem</span>
                                <span class="block text-[10px] text-zinc-500 mt-1">A retenção estimada continua a ser apresentada separadamente. A isenção não é aplicada como redução direta da taxa.</span>
                            </span>
                        </label>
                        @if($recIrsJovem)
                            <div>
                                <label class="text-[9px] font-black text-zinc-500 uppercase block mb-1">Ano de benefício</label>
                                <select wire:model.live="recIrsJovemYear" class="w-full h-11 bg-white dark:bg-zinc-800 border border-indigo-100 dark:border-indigo-900/30 rounded-xl px-4 font-bold text-sm text-zinc-900 dark:text-white">
                                    @for($year = 1; $year <= 10; $year++)
                                        <option value="{{ $year }}">{{ $year }}.º ano</option>
                                    @endfor
                                </select>
                            </div>
                            @if($recSalaryGross > 0)
                                <div class="rounded-xl border border-indigo-200 bg-white/80 p-3 dark:border-indigo-800 dark:bg-zinc-900/70">
                                    <p class="text-xs font-black text-indigo-700 dark:text-indigo-300">
                                        {{ number_format($calculatedIRSJovemRate * 100, 0) }}% de isenção no {{ $recIrsJovemYear }}.º ano
                                    </p>
                                    <p class="mt-1 text-[10px] text-zinc-600 dark:text-zinc-300">
                                        Remuneração mensal elegível isenta estimada: {{ number_format($calculatedIRSJovemExemptIncome, 2, ',', ' ') }} €.
                                    </p>
                                    <p class="mt-1 text-[10px] font-bold text-indigo-700 dark:text-indigo-300">
                                        IRS estimado após a isenção: {{ number_format((float) $calculatedIRS, 2, ',', ' ') }} €/mês.
                                        Líquido estimado com o benefício: ~{{ number_format((float) $recAmount, 2, ',', ' ') }} €/mês.
                                    </p>
                                    <p class="mt-1 text-[9px] text-zinc-500">A estimativa considera a parcela isenta e aplica a tabela de retenção apenas à remuneração não isenta. A taxa da tabela não é reduzida diretamente; o IRS Jovem continua sujeito ao apuramento anual.</p>
                                </div>
                            @endif
                        @endif
                    </div>

                    {{-- SUBSÍDIOS DE FÉRIAS E NATAL --}}
                    <div class="p-4 bg-sky-50 dark:bg-sky-900/10 rounded-3xl border border-sky-100 dark:border-sky-900/30 space-y-3">
                        <div>
                            <p class="text-[10px] font-black uppercase text-sky-700 dark:text-sky-300 tracking-widest">Subsídios de Férias e de Natal</p>
                            <p class="text-[10px] text-zinc-500 mt-1">Define o valor bruto de cada subsídio e como é pago.</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-3">
                                <label class="text-[9px] font-black text-zinc-500 uppercase block">Subsídio de férias</label>
                                <label class="flex items-center gap-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 cursor-pointer">
                                    <input type="checkbox" wire:model.live="recHolidayAllowanceSameAsSalary" class="rounded border-sky-300 text-sky-600 focus:ring-sky-500">
                                    Igual ao salário bruto
                                </label>
                                @unless($recHolidayAllowanceSameAsSalary)
                                    <input type="number" min="0" step="0.01" wire:model.live="recHolidayAllowanceGross" placeholder="Valor bruto (€)" class="w-full h-11 bg-white dark:bg-zinc-800 border border-sky-100 dark:border-sky-900/30 rounded-xl px-4 font-bold text-sm text-zinc-900 dark:text-white">
                                @endunless
                            </div>
                            <div class="space-y-3">
                                <label class="text-[9px] font-black text-zinc-500 uppercase block">Subsídio de Natal</label>
                                <label class="flex items-center gap-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 cursor-pointer">
                                    <input type="checkbox" wire:model.live="recChristmasAllowanceSameAsSalary" class="rounded border-sky-300 text-sky-600 focus:ring-sky-500">
                                    Igual ao salário bruto
                                </label>
                                @unless($recChristmasAllowanceSameAsSalary)
                                    <input type="number" min="0" step="0.01" wire:model.live="recChristmasAllowanceGross" placeholder="Valor bruto (€)" class="w-full h-11 bg-white dark:bg-zinc-800 border border-sky-100 dark:border-sky-900/30 rounded-xl px-4 font-bold text-sm text-zinc-900 dark:text-white">
                                @endunless
                            </div>
                        </div>

                        <label class="flex items-start gap-3 pt-4 border-t border-sky-100 dark:border-sky-900/30 cursor-pointer">
                            <input type="checkbox" wire:model.live="recAllowancesInDuodecimos" class="mt-0.5 rounded border-sky-300 text-sky-600 focus:ring-sky-500">
                            <span>
                                <span class="block text-xs font-black text-zinc-700 dark:text-zinc-200">Receber em duodécimos</span>
                                <span class="block text-[10px] text-zinc-500 mt-1">Os dois subsídios são divididos por 12 e incluídos na estimativa mensal.</span>
                            </span>
                        </label>
                        @unless($recAllowancesInDuodecimos)
                            <p class="text-[10px] text-zinc-500">Não são incluídos na estimativa mensal. Define abaixo as datas para os registar automaticamente.</p>
                        @endunless
                        @if($recAllowancesInDuodecimos)
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="space-y-1">
                                    <label for="duodecimos-start-{{ $this->getId() }}" class="block text-xs font-bold text-zinc-700 dark:text-zinc-200">
                                        Data de início dos duodécimos
                                    </label>
                                    <input id="duodecimos-start-{{ $this->getId() }}" type="date" wire:model.live="recDuodecimosStartDate"
                                        aria-describedby="duodecimos-start-help-{{ $this->getId() }}"
                                        class="h-11 w-full rounded-xl border border-sky-200 bg-white px-3 text-sm text-zinc-900 dark:border-sky-900/50 dark:bg-zinc-800 dark:text-white">
                                    <p id="duodecimos-start-help-{{ $this->getId() }}" class="text-[10px] text-zinc-600 dark:text-zinc-300">
                                        Só são incluídos nos pagamentos cuja data seja igual ou posterior à data escolhida. Se ficar vazio, contam desde o início do contrato.
                                    </p>
                                    @error('recDuodecimosStartDate')
                                        <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="space-y-1">
                                    <label for="duodecimos-percentage-{{ $this->getId() }}" class="block text-xs font-bold text-zinc-700 dark:text-zinc-200">
                                        Percentagem dos subsídios a dividir
                                    </label>
                                    <div class="relative">
                                        <input id="duodecimos-percentage-{{ $this->getId() }}" type="number" min="1" max="100" step="1"
                                            wire:model.live="recDuodecimosPercentage"
                                            class="h-11 w-full rounded-xl border border-sky-200 bg-white px-3 pr-9 text-sm font-bold text-zinc-900 dark:border-sky-900/50 dark:bg-zinc-800 dark:text-white">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-zinc-500">%</span>
                                    </div>
                                    <p class="text-[10px] text-zinc-600 dark:text-zinc-300">Ex.: 50% divide metade dos subsídios em 12 meses; 100% divide a totalidade.</p>
                                    @error('recDuodecimosPercentage')
                                        <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                            <p class="text-xs font-bold text-sky-700 dark:text-sky-300">
                                Acréscimo bruto mensal: + {{ number_format($this->configuredMonthlyDuodecimos, 2, ',', ' ') }} €
                            </p>
                            @if($recDuodecimosStartDate && $this->configuredMonthlyDuodecimos > 0 && $this->salaryPaymentDuodecimos === 0.0)
                                <p role="status" class="text-xs font-semibold text-zinc-700 dark:text-zinc-200">A estimativa deste mês ainda não inclui duodécimos.</p>
                            @endif
                        @endif

                        <div class="grid grid-cols-1 gap-3 border-t border-sky-100 pt-4 dark:border-sky-900/30 sm:grid-cols-2">
                            @foreach([
                                'recHolidayAllowancePaymentDate' => 'Data anual do subsídio de férias',
                                'recChristmasAllowancePaymentDate' => 'Data anual do subsídio de Natal',
                            ] as $field => $label)
                                <fieldset class="relative" x-data="{
                                    value: @entangle($field),
                                    open: false,
                                    setDay(day) {
                                        const month = this.value.split('/')[1] || '';
                                        this.value = day || month ? day + '/' + month : '';
                                    },
                                    setMonth(month) {
                                        const day = this.value.split('/')[0] || '';
                                        this.value = day || month ? day + '/' + month : '';
                                    }
                                }" @click.outside="open = false" @keydown.escape.stop="open = false">
                                    <legend class="text-[9px] font-black uppercase text-zinc-500">{{ $label }}</legend>
                                    <div class="mt-1 flex h-11 overflow-hidden rounded-xl border border-sky-100 bg-white dark:border-sky-900/30 dark:bg-zinc-800">
                                        <input type="text" inputmode="numeric" maxlength="5" placeholder="DD/MM" aria-label="{{ $label }}" x-model="value" class="min-w-0 flex-1 border-0 bg-transparent px-3 text-sm font-bold text-zinc-900 focus:ring-0 dark:text-white">
                                        <button type="button" aria-label="Escolher dia e mês - {{ $label }}" aria-controls="annual-date-picker-{{ $field }}-{{ $this->getId() }}" :aria-expanded="open" @click="open = !open" class="flex w-11 items-center justify-center border-l border-sky-100 text-sky-700 hover:bg-sky-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-600 dark:border-sky-900/30 dark:text-sky-300 dark:hover:bg-zinc-700">
                                            <flux:icon name="calendar-days" class="size-5" />
                                        </button>
                                    </div>
                                    <div id="annual-date-picker-{{ $field }}-{{ $this->getId() }}" x-show="open" x-cloak class="absolute z-50 mt-2 w-full min-w-56 rounded-xl border border-sky-100 bg-white p-3 shadow-xl dark:border-sky-900/30 dark:bg-zinc-800">
                                        <div class="grid grid-cols-2 gap-2">
                                            <select aria-label="Dia - {{ $label }}" :value="value.split('/')[0] || ''" @change="setDay($event.target.value)" class="h-11 w-full rounded-xl border border-sky-100 bg-white px-3 text-sm font-bold text-zinc-900 dark:border-sky-900/30 dark:bg-zinc-800 dark:text-white">
                                                <option value="">Dia</option>
                                                @for($day = 1; $day <= 31; $day++)
                                                    <option value="{{ sprintf('%02d', $day) }}">{{ $day }}</option>
                                                @endfor
                                            </select>
                                            <select aria-label="Mês - {{ $label }}" :value="value.split('/')[1] || ''" @change="setMonth($event.target.value)" class="h-11 w-full rounded-xl border border-sky-100 bg-white px-3 text-sm font-bold text-zinc-900 dark:border-sky-900/30 dark:bg-zinc-800 dark:text-white">
                                                <option value="">Mês</option>
                                                @foreach(['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'] as $month)
                                                    <option value="{{ sprintf('%02d', $loop->iteration) }}">{{ $month }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="mt-3 flex justify-between gap-2 text-xs font-bold">
                                            <button type="button" @click="value = ''; open = false" class="text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">Limpar</button>
                                            <button type="button" @click="open = false" class="text-sky-700 hover:text-sky-900 dark:text-sky-300">Concluído</button>
                                        </div>
                                    </div>
                                    @error($field)
                                        <span role="alert" class="mt-1 block text-xs text-red-700 dark:text-red-300">{{ $message }}</span>
                                    @enderror
                                </fieldset>
                            @endforeach
                        </div>
                        <p class="text-[10px] text-zinc-500">Indica ou escolhe o dia e o mês (DD/MM); as datas repetem-se todos os anos. Se escolheres 29 de fevereiro, o pagamento será registado a 28 de fevereiro nos anos não bissextos. O sistema regista automaticamente apenas a parte ainda não paga em duodécimos e atualiza a conta bancária associada, se existir. Deixa o campo em branco para não criar um registo automático. Requer 14 pagamentos anuais.</p>
                        <p class="text-[10px] text-zinc-500">Alterar a data anual não altera nem anula pagamentos já registados.</p>
                        <p class="text-[10px] text-zinc-500">O valor é estimado desde o início do contrato ou 1 de janeiro até à data de pagamento: 1/12 por mês, proporcional aos dias úteis (segunda a sexta, excluindo feriados nacionais). Não desconta ausências nem feriados municipais. Sem data de início assume-se 1 de janeiro.</p>
                    </div>

                    {{-- SUBSIDIO ALIMENTAÇÃO --}}
                    <div class="p-4 bg-amber-50 dark:bg-amber-900/10 rounded-3xl border border-amber-100 dark:border-amber-900/30">
                        <p class="text-[10px] font-black uppercase text-amber-600 mb-4 ml-1 tracking-widest">Subsídio de Alimentação</p>
                        <p class="text-[10px] text-amber-800 dark:text-amber-200 mb-4">
                            A configuração usa os dias mensais indicados como estimativa. Nos pagamentos previstos, o valor diário é multiplicado pelos dias de segunda a sexta, excluindo feriados nacionais e férias registadas no calendário. Sem data de início, considera-se todo o mês.
                        </p>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="relative">
                                <label class="text-[9px] font-black text-zinc-400 uppercase block mb-1">Valor por dia</label>
                                <input type="number" step="0.01" wire:model.live="recMealAllowance" class="w-full h-11 bg-white dark:bg-zinc-800 border-none rounded-xl px-4 font-bold text-sm text-zinc-900 dark:text-white">
                            </div>
                            <div class="relative">
                                <label class="text-[9px] font-black text-zinc-400 uppercase block mb-1">Dias trabalhados</label>
                                <input type="number" wire:model.live="recWorkingDays" class="w-full h-11 bg-white dark:bg-zinc-800 border-none rounded-xl px-4 font-bold text-sm text-center text-zinc-900 dark:text-white">
                            </div>
                        </div>
                        <div class="mt-4">
                            <label class="text-[9px] font-black text-zinc-400 uppercase block mb-1">Onde entra o subsídio de alimentação?</label>
                            <select wire:model.live="recMealDestination" class="w-full h-11 bg-white dark:bg-zinc-800 border border-amber-100 dark:border-amber-900/30 rounded-xl px-4 font-bold text-sm text-zinc-900 dark:text-white">
                                <option value="meal_card">Cartão de refeição separado</option>
                                <optgroup label="Banco">
                                    @foreach($this->bankAccounts->where('user_id', auth()->id()) as $acc)
                                        <option value="bank:{{ $acc->id }}">{{ $acc->name }}</option>
                                    @endforeach
                                </optgroup>
                                <option value="cash">Dinheiro físico</option>
                            </select>
                            <p class="text-[9px] text-zinc-500 mt-2">Escolhe cartão de refeição separado, uma conta bancária ou dinheiro físico.</p>
                        </div>
                        <p class="text-[10px] font-bold text-amber-700 dark:text-amber-300 mt-3">
                            Estimativa anual ({{ number_format($recMealAllowance * $recWorkingDays, 2, ',', ' ') }} € × 11): {{ number_format($recMealAllowance * $recWorkingDays * 11, 2, ',', ' ') }} €
                        </p>
                    </div>

                    {{-- QUADRO DE AUDITORIA (IDENTICO AO ONBOARDING) --}}
                    @if($recSalaryGross > 0)
                    <div class="p-4 bg-zinc-950 text-white rounded-[2rem] border border-white/10 shadow-2xl space-y-3 animate-in fade-in zoom-in-95">
                        <div class="flex items-center justify-between border-b border-white/10 pb-3">
                            <h3 class="text-[10px] font-black uppercase tracking-[0.2em] text-zinc-500 italic">Cálculo de Salário</h3>
                            <span class="text-[9px] font-black bg-emerald-500/10 px-2 py-0.5 rounded text-emerald-400 uppercase">Estimativa 2026</span>
                        </div>
                        <div class="space-y-2 font-mono text-[11px]">
                            <div class="flex justify-between text-zinc-400">
                                <span>SEGURANÇA SOCIAL (11%)</span>
                                <span class="font-bold text-red-400">- {{ number_format($calculatedSS, 2, ',', ' ') }} €</span>
                            </div>
                            <div class="flex justify-between text-zinc-400">
                                <span>{{ $recIrsJovem ? 'IRS JOVEM (RETENÇÃO ESTIMADA)' : 'IRS NORMAL (RETENÇÃO ESTIMADA)' }}</span>
                                <span class="font-bold text-red-400">- {{ number_format($calculatedIRS, 2, ',', ' ') }} €</span>
                            </div>
                            <div class="flex justify-between text-zinc-400">
                                <span>SUBSÍDIO DE ALIMENTAÇÃO</span>
                                <span class="font-bold text-emerald-400">+ {{ number_format($calculatedSA, 2, ',', ' ') }} €</span>
                            </div>
                            @if($recAllowancesInDuodecimos)
                                <div class="flex justify-between text-zinc-400">
                                    <span>DUODÉCIMOS (BRUTO)</span>
                                    <span class="font-bold text-emerald-400">+ {{ number_format($this->salaryPaymentDuodecimos, 2, ',', ' ') }} €</span>
                                </div>
                            @endif
                        </div>                    </div>
                    @endif

                    {{-- DIA DE PAGAMENTO + DESTINO --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="relative">
                            <label class="absolute left-4 -top-2.5 px-2 bg-white dark:bg-zinc-900 text-[10px] font-black uppercase text-zinc-400 z-10">Dia de Recebimento</label>
                            <input type="number" min="1" max="31" wire:model.live="recDay" class="w-full h-14 bg-zinc-50 dark:bg-zinc-950 border-2 border-zinc-100 dark:border-zinc-800 rounded-2xl px-5 text-xl font-black text-center text-zinc-900 dark:text-white">
                        </div>
                        <div class="relative">
                            <label class="absolute left-4 -top-2.5 px-2 bg-white dark:bg-zinc-900 text-[10px] font-black uppercase text-indigo-600 z-10">Onde entra este valor?</label>
                            <select wire:model.live="recSalaryDestination" class="w-full h-14 bg-zinc-50 dark:bg-zinc-950 border-2 border-zinc-100 dark:border-zinc-800 rounded-2xl px-5 text-sm font-bold dark:text-white outline-none focus:border-indigo-500 transition-all">
                                <option value="cash">💵 Dinheiro Físico</option>
                                @foreach($this->bankAccounts->where('user_id', auth()->id()) as $acc)
                                    <option value="bank:{{ $acc->id }}">🏦 {{ $acc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <label class="flex items-start gap-3 p-4 bg-indigo-50 dark:bg-indigo-900/10 border border-indigo-100 dark:border-indigo-900/30 rounded-2xl cursor-pointer">
                        <input type="checkbox" wire:model="recSalaryReceivedThisMonth" class="mt-0.5 rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="block text-xs font-black text-indigo-700 dark:text-indigo-300">Já recebi este salário este mês</span>
                            <span class="block text-[10px] text-zinc-500 mt-1">Esta indicação fica associada ao mês atual.</span>
                        </span>
                    </label>
                    <div>
                        <label class="text-[9px] font-black uppercase text-zinc-500">Benefícios e regalias do contrato</label>
                        <textarea wire:model="recAdditionalBenefits" rows="3" maxlength="2000" placeholder="Ex.: seguro de saúde, prémio anual, formação, teletrabalho, viatura, passe de transporte..." class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-white"></textarea>
                        @error('recAdditionalBenefits')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    </section>
                    </div>
