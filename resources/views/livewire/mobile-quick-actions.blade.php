<div
    x-data="{
        actions: @js(\App\Livewire\MobileQuickActions::ACTIONS),
        loading: null,
        async openAction({ action, label }) {
            const target = this.actions[action];
            if (!target || this.loading) return;
            const [key, event] = target;
            if ($wire.loaded[key]) {
                $dispatch(event);
                return;
            }

            this.loading = label;
            try {
                await $wire.loadAction(action);
            } catch {
                $dispatch('toast', { variant: 'error', text: 'Não foi possível abrir o formulário. Tenta novamente.' });
            } finally {
                this.loading = null;
            }
        },
        async openRecord({ type, id }) {
            if (this.loading) return;
            const key = ({ bank_account: 'bank-account', contract: 'income' })[type] || type;
            if (type !== 'expense' && $wire.loaded[key]) {
                $dispatch('mobile-open-recent-' + type, { id });
                return;
            }
            this.loading = 'registo';
            try {
                await $wire.openRecord(type, id);
            } catch {
                $dispatch('toast', { variant: 'error', text: 'Não foi possível abrir o registo. Tenta novamente.' });
            } finally {
                this.loading = null;
            }
        }
    }"
    x-on:mobile-request-action.window="openAction($event.detail)"
    x-on:mobile-request-record.window="openRecord($event.detail)"
>
    <div x-cloak x-show="loading" class="fixed inset-0 z-[100000] flex items-center justify-center bg-zinc-950/45 p-4" role="status">
        <div class="flex items-center gap-3 rounded-2xl bg-white px-5 py-4 text-sm font-semibold text-zinc-900 shadow-xl dark:bg-zinc-900 dark:text-white">
            <span class="size-5 animate-spin rounded-full border-2 border-emerald-500/30 border-t-emerald-600" aria-hidden="true"></span>
            <span x-text="'A abrir: ' + loading"></span>
        </div>
    </div>

    @if($loaded['expense'] ?? false)
        <livewire:expenses :dashboard-mode="true" :key="'mobile-expenses'" />
        <livewire:expense-form :dashboard-mode="true" :key="'mobile-expense-form'" />
    @endif

    @if($recentScannedExpense)
        <livewire:category-hub :slug="$recentScannedExpense['slug']" :mobile-recent-expense-id="$recentScannedExpense['id']" :key="'mobile-recent-scanned-expense-'.$recentScannedExpense['id']" />
    @endif

    @if($loaded['scan-review'] ?? false)
        <div class="fixed inset-0 z-[100050] flex flex-col bg-zinc-50 dark:bg-zinc-950" role="dialog" aria-modal="true" aria-label="Revisão da despesa">
            <div class="flex shrink-0 items-center justify-between border-b border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
                <div>
                    <p class="text-[9px] font-black uppercase tracking-widest text-emerald-600">Análise concluída</p>
                    <h2 class="text-sm font-black text-zinc-900 dark:text-white">Rever dados da fatura</h2>
                </div>
                <a href="{{ route('mobile.home') }}" wire:navigate class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-xl text-zinc-500 dark:bg-zinc-800 dark:text-zinc-300" aria-label="Fechar">×</a>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                <livewire:category-hub :slug="request()->query('slug')" :key="'mobile-scan-review-'.request()->query('scan_id')" />
            </div>
        </div>
    @endif

    @if($loaded['income'] ?? false)
        <livewire:income-hub :dashboard-mode="true" :mobile-mode="true" :key="'mobile-income'" />
    @endif

    @if($loaded['bank-account'] ?? false)
        <livewire:banco-hub :mobile-mode="true" :key="'mobile-bank-account'" />
    @endif

    @if($loaded['debt'] ?? false)
        <livewire:debt-hub :mobile-mode="true" :key="'mobile-debt'" />
    @endif

    @if($loaded['investment'] ?? false)
        <livewire:investments-hub :mobile-mode="true" :key="'mobile-investments'" />
    @endif

    @if($loaded['goal'] ?? false)
        <livewire:goals-hub :mobile-mode="true" :key="'mobile-goals'" />
    @endif

    @if($loaded['reminder'] ?? false)
        <livewire:hub.reminders-hub :dashboard-mode="true" :key="'mobile-reminders'" />
    @endif

    @if($loaded['subscription'] ?? false)
        <livewire:subscription-hub :dashboard-mode="true" :mobile-mode="true" :key="'mobile-subscriptions'" />
    @endif

    @if($loaded['statement'] ?? false)
        <div
            x-data="{ statementImportOpen: false }"
            x-on:open-mobile-statement-import.window="statementImportOpen = true"
            x-on:keydown.escape.window="if (statementImportOpen) statementImportOpen = false"
            x-trap.inert.noscroll="statementImportOpen"
            role="dialog"
            aria-modal="true"
            aria-labelledby="mobile-statement-title"
            x-cloak
            x-show="statementImportOpen"
            x-transition.opacity
            class="fixed inset-0 z-[10000] flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm"
            style="display: none;"
        >
            <div
                x-on:click.outside="statementImportOpen = false"
                class="relative flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-[2rem] bg-zinc-50 shadow-2xl dark:bg-zinc-950"
            >
                <div class="flex shrink-0 items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-[0.2em] text-blue-600">Importação bancária</p>
                        <h2 id="mobile-statement-title" class="mt-1 text-lg font-black text-zinc-900 dark:text-white">Importar Movimentos</h2>
                    </div>
                    <button type="button" x-on:click="statementImportOpen = false" class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-xl text-zinc-500 dark:bg-zinc-800 dark:text-zinc-300" aria-label="Fechar">×</button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
                    <livewire:statement-import-hub :key="'mobile-statement-import'" />
                </div>
            </div>
        </div>
    @endif
</div>
