<div class="{{ $dashboardMode ? '' : 'space-y-8 pb-24' }}">
    @unless($dashboardMode)
    <div class="p-2 sm:p-4 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-[1.5rem] sm:rounded-[2.5rem] shadow-2xl overflow-hidden">
        <div class="flex flex-col sm:flex-row items-center justify-between w-full px-2 sm:px-4 gap-4">
            <div class="flex items-center gap-8 justify-between sm:justify-start w-full sm:w-auto">
                <div class="hidden md:block border-r border-zinc-100 dark:border-zinc-800 pr-10"><div class="flex items-center gap-3 mb-1.5"><span class="text-[10px] font-black text-zinc-400 uppercase tracking-[0.2em] italic">Consola de Auditoria</span><span class="text-[9px] font-black bg-brand-600 text-white px-2.5 py-0.5 rounded-full shadow-lg">NÍVEL {{ auth()->user()->level }}</span></div><div class="w-56 h-2.5 bg-zinc-100 dark:bg-zinc-800 rounded-full overflow-hidden border border-zinc-200 dark:border-zinc-700 shadow-inner"><div class="h-full bg-brand-500 transition-all duration-1000" style="width: {{ (auth()->user()->xp % 1000) / 10 }}%"></div></div></div>
                <div class="flex items-center gap-4 min-w-0"><div class="p-3 bg-zinc-950 rounded-2xl border border-zinc-800 shadow-xl shrink-0"><flux:icon name="banknotes" class="size-6 text-brand-400" /></div><div class="min-w-0"><h1 class="text-xl sm:text-2xl font-black dark:text-white uppercase tracking-tighter italic leading-none truncate">Todas as Despesas</h1><p class="text-[10px] text-zinc-500 font-bold uppercase tracking-widest mt-1 italic truncate">{{ auth()->user()->currentWorkspace->name }}</p></div></div>
            </div>
            @if($canEdit)<flux:button variant="primary" icon="plus" x-on:click="window.dispatchEvent(new CustomEvent('open-expense-category-picker'))" class="shrink-0 rounded-xl font-black uppercase tracking-widest">Nova despesa</flux:button>@endif
        </div>
    </div>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 px-2">
        <div class="relative overflow-hidden bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-6 rounded-[2rem] shadow-sm"><p class="text-[9px] font-black text-zinc-400 uppercase tracking-widest mb-1">Volume de Saídas</p><p class="text-3xl font-black text-zinc-900 dark:text-white italic tracking-tighter">{{ number_format($monthTotal, 2, ',', '.') }}€</p><div class="absolute -right-2 -bottom-2 opacity-10"><flux:icon name="chart-bar" class="size-16" /></div></div>
        <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-6 rounded-[2rem] shadow-sm"><p class="text-[9px] font-black text-zinc-400 uppercase tracking-widest mb-1">Média p/ Transação</p><p class="text-3xl font-black text-zinc-900 dark:text-white italic tracking-tighter">{{ $expenses->count() > 0 ? number_format($monthTotal / $expenses->total(), 2, ',', '.') : '0,00' }}€</p><p class="text-[8px] text-zinc-500 font-bold mt-1 uppercase tracking-tighter italic">Auditado em {{ $expenses->total() }} registos</p></div>
        <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-6 rounded-[2rem] shadow-sm"><p class="text-[9px] font-black text-zinc-400 uppercase tracking-widest mb-1">Status de Liquidez</p><div class="flex items-center gap-2"><span class="text-lg font-black text-emerald-500 italic uppercase tracking-tighter italic leading-none">Estável</span><div class="size-2 rounded-full bg-emerald-500 animate-pulse"></div></div><p class="text-[8px] text-zinc-500 font-bold mt-1 uppercase tracking-tighter italic">Fluxo sob controlo da IA</p></div>
        <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-6 rounded-[2rem] shadow-sm"><p class="text-[9px] font-black text-zinc-400 uppercase tracking-widest mb-1">Foco de Consumo</p>@php $topHub = $expenses->groupBy('category_id')->sortByDesc(fn($group) => $group->sum('amount'))->first(); @endphp<p class="text-lg font-black text-brand-600 italic tracking-tighter uppercase truncate leading-none">{{ $topHub?->first()->category?->name ?? '---' }}</p><p class="text-[8px] text-zinc-500 font-bold mt-1 uppercase">Hub com maior pressão financeira</p></div>
    </div>
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-[2.5rem] shadow-sm overflow-hidden mx-2">
        <div class="p-6 bg-zinc-50/50 dark:bg-zinc-950/20 border-b border-zinc-100 dark:border-zinc-800 flex flex-col md:flex-row gap-4"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Pesquisar protocolo, descrição ou valor..." class="flex-1 !rounded-2xl border-none shadow-inner bg-zinc-100 dark:bg-zinc-800" /><div class="flex flex-col sm:flex-row gap-2"><flux:select wire:model.live="filterCategory" class="w-full md:w-64"><option value="">Todos os Hubs</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</flux:select></div></div>
        <div class="divide-y divide-zinc-100 dark:divide-zinc-800/50">
            @forelse ($expenses as $e)
                <div class="group flex flex-col sm:flex-row items-start sm:items-center gap-5 px-6 py-6 transition-all hover:bg-zinc-50/80 dark:hover:bg-brand-500/5" wire:key="expense-{{ $e->id }}"><div class="flex sm:flex-col items-center gap-2 sm:gap-0 min-w-[55px] text-center"><span class="text-xl font-black text-zinc-900 dark:text-white tracking-tighter leading-none italic">{{ $e->spent_at->format('d') }}</span><span class="text-[9px] font-black text-zinc-400 uppercase tracking-widest">{{ $e->spent_at->translatedFormat('M') }}</span></div><div class="relative"><span class="flex size-12 shrink-0 items-center justify-center rounded-[1.2rem] text-sm font-black text-white shadow-lg" style="background: {{ $e->category?->color ?? '#71717a' }};"><flux:icon name="{{ $e->category?->icon ?? 'tag' }}" class="size-5" /></span></div><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><p class="truncate text-sm font-black text-zinc-900 dark:text-white uppercase tracking-tight italic">{{ $e->description ?: ($e->category?->name ?? 'Protocolo de Gasto') }}</p>@if($e->subcategory)<span class="px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-[8px] font-black text-zinc-500 uppercase tracking-widest border border-zinc-200 dark:border-zinc-700">{{ $e->subcategory }}</span>@endif</div><div class="mt-1.5 flex items-center gap-3"><p class="text-[9px] font-black uppercase tracking-tight" style="color: {{ $e->category?->color }}">{{ $e->category?->name ?? 'Geral' }}</p>@if($e->bankAccount)<span class="text-[9px] font-bold text-zinc-500 uppercase">{{ $e->bankAccount->name }}</span>@endif @if($e->receipt_path)<flux:icon name="paper-clip" class="size-3 text-brand-500" />@endif</div></div><div class="flex items-center gap-6 w-full sm:w-auto justify-between sm:justify-end border-t sm:border-none pt-4 sm:pt-0"><div class="text-right"><span class="text-xl font-black tabular-nums text-red-500 italic tracking-tight">−{{ number_format($e->amount, 2, ',', ' ') }}€</span>@if($e->vat_amount > 0)<p class="text-[8px] font-bold text-zinc-400 uppercase italic">IVA Incl: {{ number_format($e->vat_amount, 2) }}€</p>@endif</div><div class="flex items-center gap-1 sm:opacity-0 group-hover:opacity-100 transition-all">@if($e->category?->slug)<a href="{{ route('hub.category', $e->category->slug) }}" wire:navigate class="p-2 rounded-xl text-zinc-400 hover:text-brand-500 hover:bg-brand-500/10 transition-colors"><flux:icon name="arrow-top-right-on-square" variant="mini" class="size-4" /></a>@endif<button wire:click="delete({{ $e->id }})" wire:confirm="Eliminar definitivo?" class="p-2 rounded-xl text-zinc-400 hover:text-red-500 hover:bg-red-500/10 transition-colors"><flux:icon name="trash" variant="mini" class="size-4" /></button></div></div></div>
            @empty<div class="py-32 text-center"><flux:icon name="magnifying-glass" class="size-12 text-zinc-200 mx-auto mb-4" /><p class="text-zinc-500 font-black uppercase tracking-widest text-xs italic">Nenhum registo detetado</p></div>@endforelse
        </div>
        <div class="p-6 bg-zinc-50/50 dark:bg-zinc-950/20 border-t border-zinc-100 dark:border-zinc-800">{{ $expenses->links() }}</div>
    </div>
    @endunless

    @if($isScanningInvoice)
        <div data-invoice-scan-active wire:poll.5s="checkInvoiceScan" class="hidden" aria-hidden="true"></div>
    @endif

    <div
        x-data="{
            // A abertura e a mudança de separador são locais para o modal surgir sem esperar pelo servidor.
            open: window.__financeProExpenseModalOpen === true,
            activeTab: 'scanner',
            scanSecondsRemaining: 45,
            scanTimeoutRemaining: 180,
            scanTimer: null,
            receiptPreparing: false,
            receiptUploading: false,
            receiptReady: !!$wire.scannerReceipt,
            categoryLoading: null,
            get receiptBusy() { return this.receiptPreparing || this.receiptUploading; },
            async openCategoryForm(categoryId, name) {
                if (this.categoryLoading) return;
                this.categoryLoading = name;
                try {
                    const form = Livewire.getByName('expense-form')[0];
                    if (!form) throw new Error('Formulário de despesa indisponível.');
                    await form.openDashboardCategoryCreate(categoryId, $wire.calendarCreateDate);
                    $wire.$set('calendarCreateDate', null, false);
                } catch (error) {
                    console.error('Não foi possível abrir o formulário de despesa.', error);
                    $dispatch('toast', { variant: 'error', text: 'Não foi possível abrir o formulário. Tenta novamente.' });
                } finally {
                    this.categoryLoading = null;
                }
            },
            startInvoiceTimer() {
                this.scanSecondsRemaining = 45;
                this.scanTimeoutRemaining = 180;
                if (this.scanTimer) clearInterval(this.scanTimer);
                this.scanTimer = setInterval(() => {
                    if (this.scanSecondsRemaining > 0) this.scanSecondsRemaining--;
                    if (this.scanTimeoutRemaining > 0) this.scanTimeoutRemaining--;
                    if (this.scanTimeoutRemaining === 0) clearInterval(this.scanTimer);
                }, 1000);
            },
            formatScanTime(seconds) {
                const minutes = Math.floor(seconds / 60);
                return String(minutes).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
            }
        }"
        x-init="
            $watch('open', value => window.__financeProExpenseModalOpen = value);
            if (window.__financeProExpenseModalOpen) open = true;
        "
        x-on:open-expense-category-picker.window="window.__financeProExpenseModalOpen = true; open = true; activeTab = 'scanner'; $wire.refreshOpenRouterQuota(false)"
        x-on:open-mobile-expense-picker.window="window.__financeProExpenseModalOpen = true; open = true; activeTab = 'scanner'; $wire.refreshOpenRouterQuota(false)"
        x-on:dashboard-expense-category-form-opened.window="open = false"
        x-on:toggle-expense-scan-modal.window="window.__financeProExpenseModalOpen = true; open = true; activeTab = 'scanner'"
        x-on:keydown.escape.window="if (receiptBusy || categoryLoading || $wire.isScanningInvoice) $event.preventDefault(); else open = false"
        x-on:beforeunload.window="if (receiptBusy) { $event.preventDefault(); $event.returnValue = '' }"
        x-effect="window.__financeProExpenseModalOpen = open"
        data-expense-modal-root
        wire:key="expense-modal"
        wire:ignore.self
        data-no-global-close
    >
        @if($isScanningInvoice || $invoiceScanCompleted)
            <button
                type="button"
                @if($isScanningInvoice) data-invoice-scan-active @endif
                x-on:click.stop.prevent="const root = document.querySelector('[data-expense-modal-root]'); const modal = root && window.Alpine ? window.Alpine.$data(root) : null; if (modal) { modal.activeTab = 'scanner'; modal.open = true; window.__financeProExpenseModalOpen = true; }"
                class="fixed bottom-5 right-5 z-[10001] flex items-center justify-center rounded-full border shadow-none transition hover:scale-[1.02] {{ $invoiceScanCompleted ? 'max-w-[calc(100vw-2.5rem)] gap-3 px-4 py-3 text-left border-emerald-300 bg-emerald-600 text-white' : 'size-11 p-0 border-brand-300 bg-zinc-950 text-white' }}"
                aria-label="{{ $invoiceScanCompleted ? 'Abrir análise concluída e aceitar os dados' : 'Abrir scanner da fatura em análise' }}"
                title="{{ $invoiceScanCompleted ? 'Análise concluída' : 'Abrir scanner' }}"
                aria-live="polite"
            >
                @if($invoiceScanCompleted)
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-xl font-black">✓</span>
                    <span class="min-w-0">
                        <span class="block text-xs font-black">Análise concluída</span>
                        <span class="block text-[10px] font-medium text-white/80">Carrega para aceitar os dados</span>
                    </span>
                @else
                    <span class="text-xl leading-none" aria-hidden="true" style="animation: spin 1.5s linear infinite;">⚙</span>
                @endif
            </button>
        @endif
        <template x-teleport="body">
        <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="fixed inset-0 {{ $dashboardMode ? 'z-[9998]' : 'z-[9999]' }}" aria-modal="true" role="dialog" aria-label="Nova despesa" x-trap.inert.noscroll="open" data-no-global-close>
            <div x-show="open" x-transition:enter="transition-opacity ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="absolute inset-0 bg-black/60" x-on:click="if (!receiptBusy && !categoryLoading && !$wire.isScanningInvoice) open = false"></div>

            <div x-show="open" x-transition class="absolute inset-0 {{ $dashboardMode ? 'lg:left-64' : '' }} flex items-center justify-center p-4" x-on:click.self="if (!receiptBusy && !categoryLoading && !$wire.isScanningInvoice) open = false">
        <div x-show="open" x-transition:enter="transition-[opacity,transform] duration-400 ease-[cubic-bezier(0.16,1,0.3,1)]" x-transition:enter-start="opacity-0 translate-y-8 scale-[0.96]" x-transition:enter-end="opacity-100 translate-y-0 scale-100" x-transition:leave="transition-[opacity,transform] duration-100 ease-[cubic-bezier(0.4,0,1,1)]" x-transition:leave-start="opacity-100 translate-y-0 scale-100" x-transition:leave-end="opacity-0 translate-y-5 scale-[0.97]" class="relative flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-[2rem] border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-4 py-4 dark:border-zinc-800 sm:px-6">
                <div class="min-w-0">
                    <h2 class="mt-1 text-xl font-black italic tracking-tight text-zinc-900 dark:text-white">Nova despesa</h2>
                    <p class="mt-1 text-xs font-medium text-zinc-500">Escolhe a categoria ou lê os dados de uma fatura.</p>
                </div>
                <button type="button" x-on:click="open = false" x-bind:disabled="receiptBusy || categoryLoading || $wire.isScanningInvoice" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-100 disabled:opacity-50 dark:bg-zinc-800" aria-label="Fechar">
                    <flux:icon name="x-mark" class="size-5" />
                </button>
            </div>

            <div class="grid grid-cols-2 gap-2 p-3 sm:px-6 border-b border-zinc-100 dark:border-zinc-800">
                <button type="button" x-on:click="activeTab = 'scanner'; if (!$wire.openRouterQuota) $wire.refreshOpenRouterQuota(false)" x-bind:disabled="!!categoryLoading" x-bind:aria-pressed="activeTab === 'scanner'" x-bind:class="activeTab === 'scanner' ? 'bg-brand-600 text-white shadow-lg' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500'" class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-[10px] sm:text-xs font-black uppercase tracking-wider transition-all disabled:opacity-50">
                    <flux:icon name="sparkles" class="size-4" />
                    Scanner de fatura
                </button>
                <button type="button" x-on:click="if (!receiptBusy) activeTab = 'category'" x-bind:disabled="receiptBusy" x-bind:aria-pressed="activeTab === 'category'" x-bind:class="activeTab === 'category' ? 'bg-brand-600 text-white shadow-lg' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500'" class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-[10px] sm:text-xs font-black uppercase tracking-wider transition-all disabled:opacity-50">
                    <flux:icon name="tag" class="size-4" />
                    Escolher categoria
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6">
                <template x-if="activeTab === 'category'">
                    <div>
                        <p class="mb-4 text-xs font-medium text-zinc-500">Seleciona a categoria onde queres registar a despesa.</p>
                        @if($categories->isNotEmpty())
                            <p @if($dashboardMode) x-cloak x-show="categoryLoading" @else wire:loading wire:target="selectCategory" @endif role="status" class="mb-2 text-sm text-zinc-600 dark:text-zinc-300">A abrir formulário…</p>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                @foreach($categories as $category)
                                    <button type="button" @if($dashboardMode) x-on:click="openCategoryForm({{ $category->id }}, @js($category->name))" x-bind:disabled="!!categoryLoading" @else wire:click="selectCategory({{ $category->id }})" wire:target="selectCategory" wire:loading.attr="disabled" x-on:click="open = false" @endif class="group flex min-h-20 flex-col items-center justify-center gap-3 rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-950/40 p-4 text-center transition-all hover:-translate-y-0.5 hover:border-brand-500/50 hover:shadow-lg disabled:opacity-50">
                                        <span class="flex size-12 items-center justify-center rounded-2xl text-white shadow-md" style="background: {{ $category->color ?? '#71717a' }};">
                                            <flux:icon name="{{ $category->icon ?? 'tag' }}" class="size-5" />
                                        </span>
                                        <span class="break-words text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $category->name }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="py-12 text-center">
                                <h3 class="mt-4 text-base font-black text-zinc-900 dark:text-white">Sem categorias disponíveis</h3>
                                <p class="mt-1 text-sm text-zinc-500">Cria uma categoria primeiro para registar uma despesa.</p>
                            </div>
                        @endif
                    </div>
                </template>

                <div x-show="activeTab === 'scanner'" x-cloak class="space-y-4">
                    @if($scannerError)
                        <div class="flex items-start gap-2 rounded-xl border border-red-500/20 bg-red-500/10 px-4 py-3 text-xs font-medium text-red-500">
                            <flux:icon name="exclamation-triangle" class="size-4 shrink-0" />
                            <span>{{ $scannerError }}</span>
                        </div>
                    @endif
                    @error('scannerReceipt')
                        <div role="alert" class="rounded-xl border border-red-500/20 bg-red-500/10 px-4 py-3 text-xs font-medium text-red-500">{{ $message }}</div>
                    @enderror

                    @if($invoiceScanCompleted)
                        <div role="status" aria-live="polite" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-5 text-center">
                            <div class="mx-auto flex size-12 items-center justify-center rounded-full bg-emerald-500 text-2xl font-black text-white">✓</div>
                            <h3 class="mt-3 text-sm font-black text-emerald-700 dark:text-emerald-300">Análise concluída!</h3>
                            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">Os dados da fatura estão prontos. Podes agora abrir o formulário e confirmar antes de guardar a despesa.</p>
                            <button type="button" wire:click="acceptInvoiceScan" wire:loading.attr="disabled" class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black uppercase tracking-wider text-white shadow-lg transition hover:bg-emerald-700 disabled:opacity-50">
                                <span wire:loading.remove wire:target="acceptInvoiceScan">Aceitar dados e continuar</span>
                                <span wire:loading.inline-flex wire:target="acceptInvoiceScan">A abrir formulário...</span>
                            </button>
                        </div>
                    @endif

                    <div class="rounded-2xl border border-brand-500/20 bg-brand-500/5 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <flux:icon name="sparkles" class="size-4 shrink-0 text-brand-500" />
                                <span class="text-xs font-bold text-zinc-700 dark:text-zinc-200">Quota da IA · OpenRouter</span>
                            </div>
                            <button type="button" wire:click="refreshOpenRouterQuota" wire:loading.attr="disabled" wire:target="refreshOpenRouterQuota" class="min-h-9 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-600 transition hover:border-brand-500 hover:text-brand-600 disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">
                                <span wire:loading.remove wire:target="refreshOpenRouterQuota">Atualizar</span>
                                <span wire:loading wire:target="refreshOpenRouterQuota">A consultar...</span>
                            </button>
                        </div>
                        <div wire:loading.remove wire:target="refreshOpenRouterQuota">
                            @if($openRouterQuota['available'] ?? false)
                                <div class="mt-3 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                    <span class="text-sm font-bold tabular-nums {{ $openRouterQuota['remaining'] > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                        {{ $openRouterQuota['remaining'] }} pedidos gratuitos restantes
                                    </span>
                                    <span class="text-xs font-medium tabular-nums text-zinc-600 dark:text-zinc-400">{{ $openRouterQuota['used'] }} / {{ $openRouterQuota['limit'] }} utilizados</span>
                                </div>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                    <div class="h-full rounded-full bg-brand-500 transition-all" style="width: {{ $openRouterQuota['percent'] }}%"></div>
                                </div>
                                @if($openRouterQuota['remaining'] <= 0)
                                    <p class="mt-2 text-xs leading-relaxed font-semibold text-red-600 dark:text-red-400">A quota diária de pedidos gratuitos está esgotada. A reposição ocorre às 00:00 UTC.</p>
                                @else
                                    <p class="mt-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">Pedidos gratuitos partilhados com outras funções. Uma análise pode consumir mais de um pedido. Ter quota disponível não garante que os fornecedores gratuitos tenham capacidade.</p>
                                @endif
                            @elseif(!empty($openRouterQuota['error']))
                                <p role="alert" class="mt-3 text-xs leading-relaxed text-amber-700 dark:text-amber-400">{{ $openRouterQuota['error'] }}</p>
                            @else
                                <p class="mt-3 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">A quota será consultada ao abrir o scanner. Podes usar «Atualizar» para voltar a consultar.</p>
                            @endif
                        </div>
                    </div>

                    <div
                        wire:ignore
                        wire:key="expense-receipt-upload"
                        x-data="{
                            previewUrl: window.__financeProInvoicePreviewUrl || null,
                            isImage: window.__financeProInvoiceIsImage || false,
                            fileName: window.__financeProInvoiceFileName || '',
                            uploadProgress: 0,
                            uploadError: '',
                            uploadSlow: false,
                            uploadTimer: null,
                            async prepareAndUpload(event) {
                                const input = event.target;
                                const original = input.files?.[0];
                                if (!original || this.receiptBusy) return;
                                this.fileName = original.name;
                                this.isImage = original.type.startsWith('image/');
                                window.__financeProInvoiceFileName = this.fileName;
                                window.__financeProInvoiceIsImage = this.isImage;
                                this.receiptReady = false;
                                this.receiptPreparing = this.isImage && original.size > 1024 * 1024;
                                this.uploadError = '';
                                this.uploadSlow = false;
                                this.uploadProgress = 0;
                                if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
                                this.previewUrl = this.isImage ? URL.createObjectURL(original) : null;
                                window.__financeProInvoicePreviewUrl = this.previewUrl;

                                let uploadFile = original;
                                try {
                                    if (this.receiptPreparing) {
                                        let decodeTimedOut = false;
                                        let decodeTimer;
                                        const decoding = createImageBitmap(original, { imageOrientation: 'from-image' }).then(bitmap => {
                                            if (decodeTimedOut) bitmap.close?.();
                                            return bitmap;
                                        });
                                        const timeout = new Promise((resolve, reject) => {
                                            decodeTimer = setTimeout(() => { decodeTimedOut = true; reject(new Error('Tempo de preparação esgotado.')); }, 5000);
                                        });
                                        let bitmap;
                                        try {
                                            bitmap = await Promise.race([decoding, timeout]);
                                        } finally {
                                            clearTimeout(decodeTimer);
                                        }
                                        try {
                                            const scale = Math.min(1, 1500 / Math.max(bitmap.width, bitmap.height));
                                            const canvas = document.createElement('canvas');
                                            canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                                            canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                                            const context = canvas.getContext('2d', { alpha: false });
                                            if (!context) throw new Error('Canvas indisponível.');
                                            context.fillStyle = '#ffffff';
                                            context.fillRect(0, 0, canvas.width, canvas.height);
                                            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                                            const blob = await new Promise((resolve, reject) => {
                                                const timer = setTimeout(() => reject(new Error('Tempo de conversão esgotado.')), 5000);
                                                try {
                                                    canvas.toBlob(result => { clearTimeout(timer); resolve(result); }, 'image/jpeg', 0.72);
                                                } catch (error) {
                                                    clearTimeout(timer);
                                                    reject(error);
                                                }
                                            });
                                            if (blob && blob.size < original.size) {
                                                uploadFile = new File([blob], original.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                                            }
                                        } finally {
                                            bitmap.close?.();
                                        }
                                    }
                                } catch (error) {
                                    console.warn('Não foi possível comprimir a fotografia; será enviada no formato original.', error);
                                }
                                this.receiptPreparing = false;
                                if (uploadFile.size > 20 * 1024 * 1024) {
                                    this.uploadError = 'O ficheiro é demasiado grande. Seleciona uma imagem ou PDF até 20 MB.';
                                    input.value = '';
                                    return;
                                }
                                this.receiptUploading = true;
                                this.uploadTimer = setTimeout(() => { this.uploadSlow = true; }, 30000);
                                try {
                                    this.$wire.upload('scannerReceipt', uploadFile, () => {
                                        clearTimeout(this.uploadTimer);
                                        this.uploadSlow = false;
                                        this.receiptUploading = false;
                                        this.receiptReady = !!this.$wire.scannerReceipt;
                                        this.uploadProgress = 100;
                                        if (!this.receiptReady && !this.$wire.scannerError) {
                                            this.uploadError = 'Não foi possível confirmar o ficheiro enviado. Seleciona-o novamente.';
                                        }
                                    }, () => {
                                        clearTimeout(this.uploadTimer);
                                        this.uploadSlow = false;
                                        this.receiptUploading = false;
                                        this.receiptReady = false;
                                        this.uploadProgress = 0;
                                        this.uploadError = 'Não foi possível enviar o ficheiro. Verifica o formato, o tamanho e a ligação e tenta novamente.';
                                    }, event => {
                                        this.uploadProgress = event.detail.progress ?? 0;
                                    });
                                } catch (error) {
                                    console.error('Falha ao iniciar o envio da fatura.', error);
                                    clearTimeout(this.uploadTimer);
                                    this.uploadSlow = false;
                                    this.receiptUploading = false;
                                    this.receiptReady = false;
                                    this.uploadError = 'Não foi possível enviar o ficheiro. Verifica o formato, o tamanho e a ligação e tenta novamente.';
                                }
                                input.value = '';
                            }
                        }"
                        class="rounded-2xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-950/40 p-4 sm:p-5 text-center"
                    >
                        <p x-show="!fileName" class="text-sm font-semibold text-zinc-700 dark:text-zinc-200">Seleciona uma fotografia, imagem ou PDF da fatura</p>
                        <p x-show="!fileName" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">PDF, JPG, PNG ou WEBP · Máximo 20 MB</p>
                        <label class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-600 px-4 py-2 text-xs font-bold text-white transition focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand-600" x-bind:class="receiptBusy ? 'cursor-not-allowed opacity-50' : 'cursor-pointer hover:bg-brand-700'">
                            <span x-text="fileName ? 'Alterar ficheiro' : 'Escolher ficheiro'"></span>
                            <input type="file" x-on:change="prepareAndUpload($event)" x-bind:disabled="receiptBusy" accept=".pdf,image/jpeg,image/png,image/webp" aria-label="Selecionar ficheiro da fatura" class="sr-only" />
                        </label>
                        <div x-show="previewUrl" x-cloak class="mt-4 flex flex-col items-center gap-2">
                            <img x-bind:src="previewUrl" alt="Pré-visualização da fatura" class="max-h-56 max-w-full rounded-xl border border-zinc-200 dark:border-zinc-700 object-contain shadow-lg" />
                            <span class="max-w-full truncate text-[10px] font-bold text-zinc-600 dark:text-zinc-300" x-text="fileName"></span>
                        </div>
                        <div x-show="fileName && !isImage" x-cloak class="mt-4 flex flex-col items-center gap-2">
                            <div class="rounded-xl bg-red-50 px-6 py-4 text-xs font-black text-red-600 dark:bg-red-950/30">PDF selecionado</div>
                            <span class="max-w-full truncate text-[10px] font-bold text-zinc-600 dark:text-zinc-300" x-text="fileName"></span>
                        </div>
                        <div x-show="receiptPreparing" x-cloak role="status" class="mt-3 text-xs font-bold text-brand-500">A preparar fotografia...</div>
                        <div x-show="receiptUploading" x-cloak role="status" class="mt-3 text-xs font-bold text-brand-500">A enviar ficheiro... <span x-text="uploadProgress + '%'"></span></div>
                        <div x-show="uploadSlow && receiptUploading" x-cloak role="alert" class="mt-3 text-xs font-bold text-amber-600">
                            O envio está a demorar mais do que o esperado. Podes aguardar ou recarregar a página e tentar novamente.
                            <button type="button" x-on:click="window.location.reload()" class="mt-2 block w-full underline">Recarregar e tentar novamente</button>
                        </div>
                        <div x-show="receiptReady && !receiptBusy" x-cloak class="mt-2 text-[10px] font-bold text-emerald-600">Ficheiro preparado</div>
                        <div x-show="uploadError" x-cloak role="alert" class="mt-3 text-xs font-bold text-red-500" x-text="uploadError"></div>
                    </div>
                    <div wire:loading.flex wire:target="scanInvoiceAndDetectCategory" class="flex-col rounded-xl border border-brand-500/20 bg-brand-500/5 px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-2">
                            <flux:icon name="arrow-path" class="size-4 animate-spin text-brand-500" />
                            <p class="text-xs font-bold text-brand-600 dark:text-brand-400">A analisar a tua fatura...</p>
                        </div>
                        <p class="mt-1 text-[11px] text-zinc-500" x-text="scanSecondsRemaining > 0 ? 'Estimativa: cerca de ' + formatScanTime(scanSecondsRemaining) + ' restantes' : 'A análise está a demorar mais do que o previsto. Continua em curso...'"></p>
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                            <div class="h-full rounded-full bg-brand-500 transition-[width] duration-1000" x-bind:style="'width: ' + ((180 - scanTimeoutRemaining) / 180 * 100) + '%'"></div>
                        </div>
                        <p class="mt-2 text-[10px] text-zinc-400">Podes minimizar o scanner; a análise continua em segundo plano.</p>
                    </div>
                    @if($isScanningInvoice)
                        <div role="status" aria-live="polite" class="rounded-xl border border-brand-500/20 bg-brand-500/5 px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-2 text-xs font-bold text-brand-600 dark:text-brand-400">
                                <flux:icon name="arrow-path" class="size-4 animate-spin" />
                                <span x-text="scanSecondsRemaining > 0 ? 'A IA está a analisar a fatura — estimativa: ' + formatScanTime(scanSecondsRemaining) : 'A análise está a demorar mais do que o previsto, continua em curso.'"></span>
                            </div>
                            <p class="mt-1 text-[10px] text-zinc-500" x-text="'Tempo máximo de espera: ' + formatScanTime(scanTimeoutRemaining)"></p>
                            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                <div class="h-full rounded-full bg-brand-500 transition-[width] duration-1000" x-bind:style="'width: ' + ((180 - scanTimeoutRemaining) / 180 * 100) + '%'"></div>
                            </div>
                            <p class="mt-2 text-[10px] text-zinc-400">Podes minimizar esta janela enquanto a análise continua.</p>
                        </div>
                    @endif
                    <div class="flex flex-col-reverse sm:flex-row gap-3">
                        @if($isScanningInvoice)
                            <button type="button" x-on:click="open = false" class="flex-1 rounded-xl border border-brand-500/30 bg-brand-500/10 px-4 py-3 text-xs font-black uppercase tracking-wider text-brand-600 transition-all duration-300 ease-out hover:scale-[1.02] hover:bg-brand-500/20 active:scale-[0.98] dark:text-brand-300">
                                Minimizar scanner
                            </button>
                        @else
                            <button type="button" x-on:click="if (!receiptBusy) open = false" x-bind:disabled="receiptBusy" class="flex-1 rounded-xl border border-zinc-200 dark:border-zinc-700 px-4 py-3 text-xs font-black uppercase tracking-wider text-zinc-500 disabled:opacity-50">Cancelar</button>
                        @endif

                        <button type="button" wire:click="scanInvoiceAndDetectCategory" x-on:click="startInvoiceTimer(); open = true; window.__financeProExpenseModalOpen = true" x-bind:disabled="receiptBusy || !receiptReady || $wire.isScanningInvoice" wire:loading.attr="disabled" wire:target="scannerReceipt, scanInvoiceAndDetectCategory" @disabled(! $scannerReceipt || $isScanningInvoice) class="flex-[2] inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-3 text-xs font-black uppercase tracking-wider text-white shadow-lg shadow-brand-600/20 transition-all hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50">
                            @if($isScanningInvoice)
                                <flux:icon name="arrow-path" class="size-4 animate-spin" /> A analisar fatura...
                            @else
                                <span wire:loading.remove wire:target="scanInvoiceAndDetectCategory" class="inline-flex items-center gap-2">
                                    <flux:icon name="sparkles" class="size-4" /> Analisar fatura
                                </span>
                                <span wire:loading.inline-flex wire:target="scanInvoiceAndDetectCategory" class="items-center gap-2">
                                    <flux:icon name="arrow-path" class="size-4 animate-spin" /> A analisar fatura...
                                </span>
                            @endif
                        </button>
                    </div>
                </div>
                </div>
            </div>
        </div>
        </div>
        </template>
    </div>
</div>
