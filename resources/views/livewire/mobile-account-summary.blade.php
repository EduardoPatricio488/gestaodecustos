<div class="space-y-4">
    <div>
        <h2 class="text-xl font-bold">Resumo da conta</h2>
        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Os teus registos no espaço atual. Abre novamente esta aba para atualizar.</p>
    </div>

    <div wire:loading role="status" class="rounded-2xl bg-white p-4 text-sm dark:bg-zinc-900">A carregar o resumo da conta…</div>
    <div wire:loading.remove>
        @if (! $loaded)
            <p class="text-sm text-zinc-600 dark:text-zinc-400">O resumo ainda não foi carregado. <button type="button" wire:click="loadSummary" class="font-bold text-emerald-700 underline dark:text-emerald-400">Tentar novamente</button></p>
        @elseif (! $summary)
            <p class="rounded-2xl bg-white p-4 text-sm dark:bg-zinc-900">Não tens um espaço de trabalho selecionado.</p>
        @else
            <div class="space-y-4">
                <section class="grid grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Saldos atuais">
                    <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 dark:border-sky-900 dark:bg-sky-950">
                        <h3 class="text-sm font-bold">Saldo bancário</h3>
                        @forelse ($summary['bank_totals'] as $currency => $balance)
                            <p class="mt-2 text-xl font-black tabular-nums">{{ number_format($balance, 2, ',', ' ') }} {{ $currency }}</p>
                        @empty
                            <p class="mt-2 text-sm">Sem contas incluídas no total.</p>
                        @endforelse
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Contas incluídas e não arquivadas, sem previsões.</p>
                    </div>
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950">
                        <h3 class="text-sm font-bold">Cartão-refeição</h3>
                        @if ($summary['meal_card_has_movements'])
                            <p class="mt-2 text-xl font-black tabular-nums">{{ number_format($summary['meal_card_balance'], 2, ',', ' ') }} €</p>
                        @else
                            <p class="mt-2 text-sm">Sem movimentos registados.</p>
                        @endif
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Saldo calculado pelos carregamentos confirmados e despesas registadas; não é consultado junto do emissor do cartão.</p>
                    </div>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="font-bold">Contas bancárias</h3>
                    <p class="mt-1 text-xs text-zinc-500">Saldo registado até hoje, sem salários previstos.</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($summary['accounts'] as $account)
                            <{{ auth()->user()->isViewer() ? 'div' : 'button' }} @unless(auth()->user()->isViewer()) type="button" x-on:click="$dispatch('mobile-request-record', { type: 'bank_account', id: {{ $account['id'] }} })" aria-label="Editar conta {{ $account['name'] }}" @endunless class="flex w-full items-start justify-between gap-3 border-t border-zinc-100 pt-3 text-left dark:border-zinc-800">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold">{{ $account['name'] }}</p>
                                    <p class="text-xs text-zinc-500">{{ $account['bank'] ?: 'Banco não indicado' }}@if ($account['status'] === 'archived') · Arquivada @elseif (! $account['included']) · Fora do total @endif</p>
                                </div>
                                <p class="shrink-0 text-sm font-bold">{{ number_format($account['balance'], 2, ',', ' ') }} {{ $account['currency'] }}</p>
                            </{{ auth()->user()->isViewer() ? 'div' : 'button' }}>
                        @empty
                            <p class="text-sm text-zinc-500">Ainda não tens contas bancárias registadas.</p>
                        @endforelse
                    </div>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="font-bold">Contratos de trabalho</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($summary['contracts'] as $contract)
                            @php
                                $meta = $contract->metadata ?? [];
                                $status = $meta['contract_status'] ?? ($contract->is_active ? 'active' : 'suspended');
                                $statusLabel = match ($status) { 'active' => 'Ativo', 'suspended' => 'Suspenso', 'ended' => 'Terminado', default => $status };
                            @endphp
                            <{{ auth()->user()->isViewer() ? 'div' : 'button' }} @unless(auth()->user()->isViewer()) type="button" x-on:click="$dispatch('mobile-request-record', { type: 'contract', id: {{ $contract->id }} })" aria-label="Editar contrato {{ $contract->description }}" @endunless class="w-full border-t border-zinc-100 pt-3 text-left dark:border-zinc-800">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="break-words font-semibold">{{ $contract->description }}</p>
                                    <span class="shrink-0 text-xs text-zinc-500">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Valor configurado: {{ number_format((float) $contract->amount, 2, ',', ' ') }} € · Dia {{ $contract->day_of_month }}</p>
                                @if (! empty($meta['start_date']))<p class="mt-1 text-xs text-zinc-500">Início: {{ $meta['start_date'] }}@if (! empty($meta['end_date'])) · Fim: {{ $meta['end_date'] }}@endif</p>@endif
                                @if (isset($meta['calculated_sa']))<p class="mt-1 text-xs text-zinc-500">Alimentação configurada: {{ number_format((float) $meta['calculated_sa'], 2, ',', ' ') }} €</p>@endif
                            </{{ auth()->user()->isViewer() ? 'div' : 'button' }}>
                        @empty
                            <p class="text-sm text-zinc-500">Ainda não tens contratos de trabalho registados.</p>
                        @endforelse
                    </div>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="font-bold">Movimentos registados</h3>
                    <p class="mt-1 text-xs text-zinc-500">Totais históricos dos registos, incluindo os que tenham data futura; não representam o saldo bancário.</p>
                    <div class="mt-3 space-y-2 text-sm">
                        <button type="button" wire:click="openDetails('income')" class="flex w-full justify-between gap-3 text-left"><span>Receitas ({{ $summary['income_count'] }})</span><span class="font-semibold">{{ $summary['workspace']->money($summary['income_total']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('expense')" class="flex w-full justify-between gap-3 text-left"><span>Despesas ({{ $summary['expense_count'] }})</span><span class="font-semibold">{{ $summary['workspace']->money($summary['expense_total']) }} ›</span></button>
                        <div class="flex justify-between gap-3"><span>Rendimentos recorrentes ativos</span><span class="font-semibold">{{ $summary['recurring_count'] }}</span></div>
                    </div>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="font-bold">Poupança e compromissos</h3>
                    <div class="mt-3 space-y-2 text-sm">
                        <button type="button" wire:click="openDetails('investment')" class="flex w-full justify-between gap-3 text-left"><span>Investimentos ({{ $summary['investment_count'] }}) · capital registado</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['invested']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('goal')" class="flex w-full justify-between gap-3 text-left"><span>Objetivos ({{ $summary['goal_count'] }}) · poupado / meta</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['goal_saved']) }} / {{ $summary['workspace']->money($summary['goal_target']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('debt_owe')" class="flex w-full justify-between gap-3 text-left"><span>Dívidas por pagar ({{ $summary['debt_count'] }} pendentes no total)</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['debt_pay']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('debt_owed')" class="flex w-full justify-between gap-3 text-left"><span>Valores a receber</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['debt_receive']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('subscription_personal')" class="flex w-full justify-between gap-3 text-left"><span>Assinaturas ativas ({{ $summary['subscription_count'] }}) · pessoal / mês</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['subscription_personal']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('subscription_company')" class="flex w-full justify-between gap-3 text-left"><span>Assinaturas pagas pela empresa / mês</span><span class="shrink-0 font-semibold">{{ $summary['workspace']->money($summary['subscription_company']) }} ›</span></button>
                    </div>
                </section>

                <section class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h3 class="font-bold">Outros registos</h3>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt><button type="button" wire:click="openDetails('reminder')" class="text-left">Lembretes por concluir ›</button></dt><dd class="font-semibold">{{ $summary['reminder_count'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Categorias</dt><dd class="font-semibold">{{ $summary['category_count'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Férias registadas</dt><dd class="font-semibold">{{ $summary['vacation_count'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Atividades de treino</dt><dd class="font-semibold">{{ $summary['activity_count'] }}</dd></div>
                    </dl>
                </section>
            </div>
        @endif
    </div>

    @if ($detailsData)
        <div x-data="{ visible: true }" x-show="visible" class="fixed inset-0 z-[9000] flex items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="mobile-summary-details-title">
            <section class="flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-xl dark:bg-zinc-900">
                <header class="flex items-center justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700">
                    <h3 id="mobile-summary-details-title" class="font-bold">{{ $detailsData['title'] }}</h3>
                    <button type="button" wire:click="closeDetails" aria-label="Fechar" class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-xl dark:bg-zinc-800">×</button>
                </header>
                <div class="min-h-0 overflow-y-auto p-4">
                    @forelse ($detailsData['records'] as $record)
                        @if ($record['editable'])
                            <button type="button" x-on:click="visible = false; $wire.closeDetails(); $dispatch('mobile-request-record', { type: @js($record['type']), id: {{ $record['id'] }} })" class="block w-full border-b border-zinc-100 py-3 text-left dark:border-zinc-800">
                                <span class="block font-semibold">{{ $record['label'] }} ›</span>
                                <span class="text-sm text-zinc-500">{{ $record['detail'] }}</span>
                            </button>
                        @else
                            <div class="border-b border-zinc-100 py-3 dark:border-zinc-800">
                                <p class="font-semibold">{{ $record['label'] }}</p>
                                <p class="text-sm text-zinc-500">{{ $record['detail'] }} · Apenas consulta</p>
                            </div>
                        @endif
                    @empty
                        <p class="text-sm text-zinc-500">Não existem registos nesta lista.</p>
                    @endforelse
                </div>
                <footer class="flex items-center justify-between border-t border-zinc-200 p-4 text-sm dark:border-zinc-700">
                    <button type="button" wire:click="changeDetailsPage(-1)" @disabled($detailsData['page'] <= 1) class="font-semibold disabled:opacity-40">Anterior</button>
                    <span>Página {{ $detailsData['page'] }}</span>
                    <button type="button" wire:click="changeDetailsPage(1)" @disabled(! $detailsData['has_more']) class="font-semibold disabled:opacity-40">Seguinte</button>
                </footer>
            </section>
        </div>
    @endif
</div>
