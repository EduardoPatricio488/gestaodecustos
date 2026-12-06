<div class="space-y-5">
    <div>
        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">Vista geral</p>
        <h2 class="mt-0.5 text-xl font-black tracking-tight">Resumo da conta</h2>
        <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">Os teus registos no espaço atual. Abre novamente esta aba para atualizar.</p>
    </div>

    <div wire:loading role="status" class="rounded-3xl border border-zinc-200 bg-white p-5 text-sm shadow-sm dark:border-zinc-800 dark:bg-zinc-900"><span class="mr-2 inline-block size-4 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-700 align-middle" aria-hidden="true"></span>A carregar o resumo da conta…</div>
    <div wire:loading.remove>
        @if (! $loaded)
            <p class="text-sm text-zinc-600 dark:text-zinc-400">O resumo ainda não foi carregado. <button type="button" wire:click="loadSummary" class="font-bold text-emerald-700 underline dark:text-emerald-400">Tentar novamente</button></p>
        @elseif (! $summary)
            <p class="rounded-2xl bg-white p-4 text-sm dark:bg-zinc-900">Não tens um espaço de trabalho selecionado.</p>
        @else
            @php
                $summaryRowClass = 'flex min-h-14 w-full items-center justify-between gap-3 rounded-2xl border border-zinc-100 bg-zinc-50/80 px-4 py-3 text-left transition duration-200 hover:border-emerald-300 hover:bg-emerald-50 active:scale-[.99] dark:border-zinc-800 dark:bg-zinc-800/60 dark:hover:border-emerald-700 dark:hover:bg-zinc-800';
                $summarySectionClass = 'rounded-3xl border border-zinc-200/80 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-5';
            @endphp
            <div class="space-y-4">
                <section class="grid grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Saldos atuais">
                    <button type="button" wire:click="openDetails('bank_history')" class="w-full rounded-3xl border border-sky-200 bg-gradient-to-br from-white to-sky-50 p-5 text-left shadow-sm transition duration-200 hover:border-sky-400 hover:shadow-md active:scale-[.99] dark:border-sky-900/70 dark:from-zinc-900 dark:to-sky-950/60">
                        <span class="mb-4 flex items-center justify-between gap-3">
                            <span class="flex size-11 items-center justify-center rounded-2xl bg-sky-100 text-sky-700 dark:bg-sky-900/70 dark:text-sky-300"><flux:icon name="building-library" class="size-5" /></span>
                            <flux:icon name="arrow-up-right" class="size-4 text-sky-600 dark:text-sky-400" />
                        </span>
                        <h3 class="text-sm font-bold text-zinc-700 dark:text-zinc-300">Saldo bancário</h3>
                        @forelse ($summary['bank_totals'] as $currency => $balance)
                            <p class="mt-2 text-xl font-black tabular-nums">{{ number_format($balance, 2, ',', ' ') }} {{ $currency }}</p>
                        @empty
                            <p class="mt-2 text-sm">Sem contas incluídas no total.</p>
                        @endforelse
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Contas incluídas e não arquivadas, sem previsões.</p>
                        <span class="mt-3 block text-xs font-bold text-sky-700 dark:text-sky-300">Ver movimentos ›</span>
                    </button>
                    <button type="button" wire:click="openDetails('meal_history')" class="w-full rounded-3xl border border-emerald-200 bg-gradient-to-br from-white to-emerald-50 p-5 text-left shadow-sm transition duration-200 hover:border-emerald-400 hover:shadow-md active:scale-[.99] dark:border-emerald-900/70 dark:from-zinc-900 dark:to-emerald-950/60">
                        <span class="mb-4 flex items-center justify-between gap-3">
                            <span class="flex size-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700 dark:bg-emerald-900/70 dark:text-emerald-300"><flux:icon name="credit-card" class="size-5" /></span>
                            <flux:icon name="arrow-up-right" class="size-4 text-emerald-600 dark:text-emerald-400" />
                        </span>
                        <h3 class="text-sm font-bold text-zinc-700 dark:text-zinc-300">Cartão-refeição</h3>
                        @if ($summary['meal_card_has_movements'])
                            <p class="mt-2 text-xl font-black tabular-nums">{{ number_format($summary['meal_card_balance'], 2, ',', ' ') }} €</p>
                        @else
                            <p class="mt-2 text-sm">Sem movimentos registados.</p>
                        @endif
                        <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Saldo calculado pelos carregamentos confirmados e despesas registadas; não é consultado junto do emissor do cartão.</p>
                        <span class="mt-3 block text-xs font-bold text-emerald-700 dark:text-emerald-300">Ver movimentos ›</span>
                    </button>
                </section>

                <section class="{{ $summarySectionClass }}">
                    <h3 class="flex items-center gap-2 text-base font-black"><span class="flex size-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300"><flux:icon name="building-library" class="size-4" /></span> Contas bancárias</h3>
                    <p class="mt-1 text-xs text-zinc-500">Saldo registado até hoje, sem salários previstos.</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($summary['accounts'] as $account)
                            <button type="button" @if(auth()->user()->isViewer()) wire:click="openReadOnlyRecord('bank_account', {{ $account['id'] }})" aria-label="Consultar conta {{ $account['name'] }}" @else x-on:click="$dispatch('mobile-request-record', { type: 'bank_account', id: {{ $account['id'] }} })" aria-label="Editar conta {{ $account['name'] }}" @endif class="{{ $summaryRowClass }}">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold">{{ $account['name'] }}</p>
                                    <p class="text-xs text-zinc-500">{{ $account['bank'] ?: 'Banco não indicado' }}@if ($account['status'] === 'archived') · Arquivada @elseif (! $account['included']) · Fora do total @endif</p>
                                </div>
                                <p class="min-w-0 break-words text-right text-sm font-bold">{{ number_format($account['balance'], 2, ',', ' ') }} {{ $account['currency'] }}</p>
                            </button>
                        @empty
                            <p class="text-sm text-zinc-500">Ainda não tens contas bancárias registadas.</p>
                        @endforelse
                    </div>
                </section>

                <section class="{{ $summarySectionClass }}">
                    <h3 class="flex items-center gap-2 text-base font-black"><span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700 dark:bg-violet-950 dark:text-violet-300"><flux:icon name="briefcase" class="size-4" /></span> Contratos de trabalho</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($summary['contracts'] as $contract)
                            @php
                                $meta = $contract->metadata ?? [];
                                $status = $meta['contract_status'] ?? ($contract->is_active ? 'active' : 'suspended');
                                $statusLabel = match ($status) { 'active' => 'Ativo', 'suspended' => 'Suspenso', 'ended' => 'Terminado', default => $status };
                            @endphp
                            <button type="button" @if(auth()->user()->isViewer()) wire:click="openReadOnlyRecord('contract', {{ $contract->id }})" aria-label="Consultar contrato {{ $contract->description }}" @else x-on:click="$dispatch('mobile-request-record', { type: 'contract', id: {{ $contract->id }} })" aria-label="Editar contrato {{ $contract->description }}" @endif class="{{ $summaryRowClass }} flex-col items-stretch">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="break-words font-semibold">{{ $contract->description }}</p>
                                    <span class="shrink-0 text-xs text-zinc-500">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Valor configurado: {{ number_format((float) $contract->amount, 2, ',', ' ') }} € · Dia {{ $contract->day_of_month }}</p>
                                @if (! empty($meta['start_date']))<p class="mt-1 text-xs text-zinc-500">Início: {{ $meta['start_date'] }}@if (! empty($meta['end_date'])) · Fim: {{ $meta['end_date'] }}@endif</p>@endif
                                @if (isset($meta['calculated_sa']))<p class="mt-1 text-xs text-zinc-500">Alimentação configurada: {{ number_format((float) $meta['calculated_sa'], 2, ',', ' ') }} €</p>@endif
                            </button>
                        @empty
                            <p class="text-sm text-zinc-500">Ainda não tens contratos de trabalho registados.</p>
                        @endforelse
                    </div>
                </section>

                <section class="{{ $summarySectionClass }}">
                    <h3 class="flex items-center gap-2 text-base font-black"><span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon name="arrows-right-left" class="size-4" /></span> Movimentos registados</h3>
                    <p class="mt-1 text-xs text-zinc-500">Totais históricos dos registos, incluindo os que tenham data futura; não representam o saldo bancário.</p>
                    <div class="mt-3 space-y-2 text-sm">
                        <button type="button" wire:click="openDetails('income')" class="{{ $summaryRowClass }}"><span>Receitas ({{ $summary['income_count'] }})</span><span class="font-semibold">{{ $summary['workspace']->money($summary['income_total']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('expense')" class="{{ $summaryRowClass }}"><span>Despesas ({{ $summary['expense_count'] }})</span><span class="font-semibold">{{ $summary['workspace']->money($summary['expense_total']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('recurring')" class="{{ $summaryRowClass }}"><span>Rendimentos recorrentes ativos</span><span class="font-semibold">{{ $summary['recurring_count'] }} ›</span></button>
                    </div>
                </section>

                <section class="{{ $summarySectionClass }}">
                    <h3 class="flex items-center gap-2 text-base font-black"><span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300"><flux:icon name="chart-bar-square" class="size-4" /></span> Poupança e compromissos</h3>
                    <div class="mt-3 space-y-2 text-sm">
                        <button type="button" wire:click="openDetails('investment')" class="{{ $summaryRowClass }}"><span>Investimentos ({{ $summary['investment_count'] }}) · capital registado</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['invested']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('goal')" class="{{ $summaryRowClass }}"><span>Objetivos ({{ $summary['goal_count'] }}) · poupado / meta</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['goal_saved']) }} / {{ $summary['workspace']->money($summary['goal_target']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('debt_owe')" class="{{ $summaryRowClass }}"><span>Dívidas por pagar ({{ $summary['debt_count'] }} pendentes no total)</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['debt_pay']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('debt_owed')" class="{{ $summaryRowClass }}"><span>Valores a receber</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['debt_receive']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('subscription_personal')" class="{{ $summaryRowClass }}"><span>Assinaturas ativas ({{ $summary['subscription_count'] }}) · pessoal / mês</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['subscription_personal']) }} ›</span></button>
                        <button type="button" wire:click="openDetails('subscription_company')" class="{{ $summaryRowClass }}"><span>Assinaturas pagas pela empresa / mês</span><span class="min-w-0 break-words text-right font-semibold">{{ $summary['workspace']->money($summary['subscription_company']) }} ›</span></button>
                    </div>
                </section>

                <section class="{{ $summarySectionClass }}">
                    <h3 class="flex items-center gap-2 text-base font-black"><span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300"><flux:icon name="rectangle-stack" class="size-4" /></span> Outros registos</h3>
                    <div class="mt-3 space-y-2 text-sm">
                        <button type="button" wire:click="openDetails('reminder')" class="{{ $summaryRowClass }}"><span>Lembretes por concluir</span><span class="font-semibold">{{ $summary['reminder_count'] }} ›</span></button>
                        <button type="button" wire:click="openDetails('category')" class="{{ $summaryRowClass }}"><span>Categorias</span><span class="font-semibold">{{ $summary['category_count'] }} ›</span></button>
                        <button type="button" wire:click="openDetails('vacation')" class="{{ $summaryRowClass }}"><span>Férias registadas</span><span class="font-semibold">{{ $summary['vacation_count'] }} ›</span></button>
                        <button type="button" wire:click="openDetails('activity')" class="{{ $summaryRowClass }}"><span>Atividades de treino</span><span class="font-semibold">{{ $summary['activity_count'] }} ›</span></button>
                    </div>
                </section>
            </div>
        @endif
    </div>

    @if ($detailsData)
        <div x-data="{ visible: true }" x-show="visible" x-trap.inert.noscroll="visible" x-on:keydown.escape.window="if (visible) { visible = false; $wire.closeDetails() }" class="fixed inset-0 z-[9000] flex items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-labelledby="mobile-summary-details-title">
            <section class="flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-700 dark:bg-zinc-900">
                <header class="flex items-center justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700">
                    <h3 id="mobile-summary-details-title" class="font-bold">{{ $readOnlyRecord ? 'Detalhes do registo' : $detailsData['title'] }}</h3>
                    <button type="button" wire:click="closeDetails" aria-label="Fechar" class="flex size-11 items-center justify-center rounded-xl bg-zinc-100 text-xl dark:bg-zinc-800">×</button>
                </header>
                <div class="min-h-0 overflow-y-auto p-4">
                    @if ($readOnlyRecord)
                        <p class="font-semibold">{{ $readOnlyRecord['label'] }}</p>
                        @foreach ($readOnlyRecord['lines'] as $line)
                            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $line }}</p>
                        @endforeach
                        <p class="mt-3 text-xs text-zinc-500">Apenas consulta</p>
                    @else
                        @if ($details === 'bank_history')
                            <p class="mb-2 text-xs text-zinc-500">Estes movimentos podem já estar incluídos no saldo ou no extrato; o saldo também pode incluir um valor inicial.</p>
                        @endif
                        @forelse ($detailsData['records'] as $record)
                            @if ($record['editable'])
                                <button type="button" x-on:click="visible = false; $wire.closeDetails(); $dispatch('mobile-request-record', { type: @js($record['type']), id: {{ $record['id'] }} })" class="block w-full border-b border-zinc-100 py-3 text-left dark:border-zinc-800">
                                    <span class="block font-semibold">{{ $record['label'] }} ›</span>
                                    <span class="text-sm text-zinc-500">{{ $record['detail'] }}</span>
                                </button>
                            @else
                                <button type="button" wire:click="openReadOnlyRecord('{{ $record['type'] }}', {{ $record['id'] }})" class="block w-full border-b border-zinc-100 py-3 text-left dark:border-zinc-800">
                                    <span class="block font-semibold">{{ $record['label'] }} ›</span>
                                    <span class="text-sm text-zinc-500">{{ $record['detail'] }} · Apenas consulta</span>
                                </button>
                            @endif
                        @empty
                            <p class="text-sm text-zinc-500">Não existem registos nesta lista.</p>
                        @endforelse
                    @endif
                </div>
                <footer class="flex items-center justify-between border-t border-zinc-200 p-4 text-sm dark:border-zinc-700">
                    @if ($readOnlyRecord)
                        <button type="button" wire:click="closeReadOnlyRecord" class="font-semibold">{{ $details === 'record' ? 'Fechar' : 'Voltar à lista' }}</button>
                    @else
                        <button type="button" wire:click="changeDetailsPage(-1)" @disabled($detailsData['page'] <= 1) class="font-semibold disabled:opacity-40">Anterior</button>
                        <span>Página {{ $detailsData['page'] }}</span>
                        <button type="button" wire:click="changeDetailsPage(1)" @disabled(! $detailsData['has_more']) class="font-semibold disabled:opacity-40">Seguinte</button>
                    @endif
                </footer>
            </section>
        </div>
    @endif
</div>
