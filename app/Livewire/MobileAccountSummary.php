<?php

namespace App\Livewire;

use App\Models\BankAccount;
use App\Models\BankTransfer;
use App\Models\CalendarVacation;
use App\Models\Category;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\FitnessActivity;
use App\Models\Goal;
use App\Models\Income;
use App\Models\Investment;
use App\Models\RecurringIncome;
use App\Models\Reminder;
use App\Models\SalaryPayment;
use App\Models\Subscription;
use App\Services\SubscriptionCycleService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class MobileAccountSummary extends Component
{
    public bool $loaded = false;

    #[Locked]
    public ?string $details = null;

    #[Locked]
    public int $detailsPage = 1;

    #[Locked]
    public ?array $readOnlyRecord = null;

    public function openDetails(string $type): void
    {
        abort_unless(in_array($type, ['bank_history', 'meal_history', 'income', 'expense', 'recurring', 'investment', 'goal', 'reminder', 'category', 'vacation', 'activity', 'debt_owe', 'debt_owed', 'subscription_personal', 'subscription_company'], true), 404);
        $this->details = $type;
        $this->detailsPage = 1;
        $this->readOnlyRecord = null;
    }

    public function closeDetails(): void
    {
        $this->details = null;
        $this->readOnlyRecord = null;
    }

    public function openReadOnlyRecord(string $type, int $id): void
    {
        $model = match ($type) {
            'bank_account' => BankAccount::class,
            'contract', 'recurring' => RecurringIncome::class,
            'income' => Income::class,
            'expense' => Expense::class,
            'investment' => Investment::class,
            'goal' => Goal::class,
            'reminder' => Reminder::class,
            'debt' => Debt::class,
            'subscription' => Subscription::class,
            'category' => Category::class,
            'vacation' => CalendarVacation::class,
            'activity' => FitnessActivity::class,
            'salary_payment' => SalaryPayment::class,
            'transfer' => BankTransfer::class,
            default => abort(404),
        };
        $user = auth()->user();
        $query = $model::query()->where('workspace_id', $user->current_workspace_id)->where('user_id', $user->id);
        if ($type === 'bank_account') {
            $query->withRecordedBalanceTotals();
        }
        if ($type === 'salary_payment') {
            $query->with(['recurringIncome' => fn ($q) => $q->where('workspace_id', $user->current_workspace_id)->where('user_id', $user->id)]);
        }
        $record = $query->find($id);
        abort_if($record === null, 404);
        $money = fn ($amount) => $user->currentWorkspace->money((float) $amount);
        $balance = null;
        if ($type === 'bank_account') {
            $parts = $record->recordedBalanceComponents();
            $balance = $parts['base'] + $parts['incomes'] - $parts['expenses'];
        }
        $label = match ($type) {
            'bank_account', 'investment', 'goal', 'subscription', 'category' => $record->name ?: 'Registo',
            'contract', 'recurring', 'income', 'expense', 'transfer' => $record->description ?: 'Registo',
            'reminder' => $record->title,
            'debt' => $record->person_name,
            'vacation' => $record->notes ?: 'Férias',
            'activity' => ucfirst($record->type),
            'salary_payment' => $record->contractDescription(),
        };
        $lines = match ($type) {
            'bank_account' => [
                'Banco: '.($record->bank_name ?: 'Não indicado'),
                'Saldo registado: '.number_format($balance, 2, ',', ' ').' '.($record->currency ?: 'EUR'),
            ],
            'contract', 'recurring' => ['Valor: '.$money($record->amount), 'Dia: '.$record->day_of_month],
            'income' => ['Valor: '.number_format((float) $record->amount, 2, ',', ' ').' '.($record->currency ?: 'EUR'), 'Data: '.($record->received_at?->format('d/m/Y') ?: 'Não indicada')],
            'expense' => ['Valor: '.number_format((float) $record->amount, 2, ',', ' ').' '.($record->currency ?: 'EUR'), 'Data: '.($record->spent_at?->format('d/m/Y') ?: 'Não indicada')],
            'investment' => ['Capital registado: '.$money($record->quantity * $record->average_price + $record->fees)],
            'goal' => ['Poupado: '.$money($record->current_amount), 'Meta: '.$money($record->target_amount)],
            'reminder' => ['Data: '.($record->remind_at?->format('d/m/Y H:i') ?: 'Não indicada'), 'Notas: '.($record->notes ?: 'Sem notas')],
            'debt', 'subscription' => ['Valor: '.$money($record->amount)],
            'category' => [$record->is_fixed ? 'Categoria fixa' : 'Categoria'],
            'vacation' => ['Início: '.$record->start_date?->format('d/m/Y'), 'Fim: '.$record->end_date?->format('d/m/Y')],
            'activity' => ['Data: '.$record->activity_date?->format('d/m/Y'), 'Duração: '.$record->duration_minutes.' min', 'Notas: '.($record->notes ?: 'Sem notas')],
            'salary_payment' => ['Período: '.sprintf('%02d/%04d', $record->payment_month, $record->payment_year), 'Data de pagamento: '.($record->paid_at?->format('d/m/Y') ?: 'Não indicada'), 'Líquido: '.$money($record->net_received), 'Alimentação: '.$money($record->meal_allowance)],
            'transfer' => ['Valor: '.number_format((float) $record->amount, 2, ',', ' ').' '.($record->currency ?: 'EUR'), 'Data: '.($record->transferred_at?->format('d/m/Y') ?: 'Não indicada')],
        };
        $this->readOnlyRecord = compact('label', 'lines');
        $this->details ??= 'record';
    }

    public function closeReadOnlyRecord(): void
    {
        $this->readOnlyRecord = null;
        if ($this->details === 'record') {
            $this->details = null;
        }
    }

    public function changeDetailsPage(int $direction): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 404);
        $this->detailsPage = max(1, $this->detailsPage + $direction);
    }

    private function detailRecords(): ?array
    {
        if ($this->details === null) {
            return null;
        }

        if ($this->readOnlyRecord) {
            return ['title' => 'Detalhes do registo', 'records' => collect(), 'page' => 1, 'has_more' => false];
        }

        $user = auth()->user();
        if (in_array($this->details, ['bank_history', 'meal_history'], true)) {
            return $this->balanceHistory();
        }
        $query = match ($this->details) {
            'income' => Income::query()->with('salaryContract')->orderByDesc('received_at'),
            'expense' => Expense::query()->orderByDesc('spent_at'),
            'investment' => Investment::query()->orderBy('name'),
            'goal' => Goal::query()->orderBy('name'),
            'reminder' => Reminder::query()->where('is_completed', false)->orderBy('remind_at'),
            'recurring' => RecurringIncome::query()->where('is_active', true)->orderBy('description'),
            'category' => Category::query()->orderBy('name'),
            'vacation' => CalendarVacation::query()->orderByDesc('start_date'),
            'activity' => FitnessActivity::query()->orderByDesc('activity_date'),
            'debt_owe', 'debt_owed' => Debt::query()->where('is_paid', false)
                ->where('type', $this->details === 'debt_owe' ? 'owe' : 'owed')->orderBy('person_name'),
            'subscription_personal', 'subscription_company' => Subscription::query()
                ->where('paid_by_company', $this->details === 'subscription_company')
                ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($q) => $q->where(fn ($q) => $q->whereNull('status')->orWhere('status', ''))->where('is_active', true)))
                ->orderBy('name'),
        };
        $records = $query->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->simplePaginate(20, ['*'], 'detailsPage', $this->detailsPage);
        $type = match (true) {
            str_starts_with($this->details, 'subscription_') => 'subscription',
            str_starts_with($this->details, 'debt_') => 'debt',
            default => $this->details,
        };

        return [
            'title' => match ($this->details) {
                'income' => 'Receitas',
                'expense' => 'Despesas',
                'investment' => 'Investimentos',
                'goal' => 'Objetivos',
                'reminder' => 'Lembretes por concluir',
                'recurring' => 'Rendimentos recorrentes ativos',
                'category' => 'Categorias',
                'vacation' => 'Férias registadas',
                'activity' => 'Atividades de treino',
                'debt_owe' => 'Dívidas por pagar',
                'debt_owed' => 'Valores a receber',
                'subscription_personal' => 'Assinaturas pessoais ativas',
                'subscription_company' => 'Assinaturas pagas pela empresa',
            },
            'records' => collect($records->items())->map(function ($record) use ($type, $user): array {
                $editable = ! $user->isViewer();
                if (in_array($type, ['recurring', 'category', 'vacation', 'activity'], true)) {
                    $editable = false;
                }
                if ($type === 'recurring' && $record->source === 'emprego' && ($record->metadata['income_type'] ?? null) === null) {
                    $type = 'contract';
                    $editable = ! $user->isViewer();
                }
                if ($type === 'expense' && $record->is_company) {
                    $editable = false;
                }
                if ($type === 'income') {
                    $editable = $this->canEditIncome($record);
                }

                $label = match ($type) {
                    'income', 'expense' => $record->description ?: ($type === 'income' ? 'Receita' : 'Despesa'),
                    'recurring', 'contract' => $record->description,
                    'reminder' => $record->title,
                    'debt' => $record->person_name,
                    'vacation' => $record->notes ?: 'Férias',
                    'activity' => ucfirst($record->type),
                    default => $record->name ?: ($record->symbol ?? 'Registo'),
                };
                $detail = match ($type) {
                    'income' => $record->received_at?->format('d/m/Y').' · '.number_format((float) $record->amount, 2, ',', ' ').' '.($record->currency ?: 'EUR'),
                    'expense' => $record->spent_at?->format('d/m/Y').' · '.number_format((float) $record->amount, 2, ',', ' ').' '.($record->currency ?: 'EUR'),
                    'investment' => $user->currentWorkspace->money($record->quantity * $record->average_price + $record->fees),
                    'goal' => $user->currentWorkspace->money($record->current_amount).' / '.$user->currentWorkspace->money($record->target_amount),
                    'reminder' => $record->remind_at?->format('d/m/Y H:i') ?: 'Sem data',
                    'subscription' => $user->currentWorkspace->money($record->amount),
                    'debt' => $user->currentWorkspace->money($record->amount).($record->due_at ? ' · '.$record->due_at->format('d/m/Y') : ''),
                    'recurring', 'contract' => $user->currentWorkspace->money($record->amount).' · Dia '.$record->day_of_month,
                    'category' => $record->is_fixed ? 'Categoria fixa' : 'Categoria',
                    'vacation' => $record->start_date?->format('d/m/Y').' a '.$record->end_date?->format('d/m/Y'),
                    'activity' => $record->activity_date?->format('d/m/Y').' · '.$record->duration_minutes.' min',
                };

                return compact('type', 'label', 'detail', 'editable') + ['id' => $record->id];
            }),
            'page' => $records->currentPage(),
            'has_more' => $records->hasMorePages(),
        ];
    }

    private function canEditIncome(Income $income): bool
    {
        $user = auth()->user();
        if ($user->isViewer() || in_array($income->salary_income_type, ['statement_salary', 'holiday_allowance', 'christmas_allowance'], true)) {
            return false;
        }
        if (! $income->salary_recurring_income_id) {
            return true;
        }
        $contract = $income->salaryContract;

        return $contract && (int) $contract->user_id === (int) $user->id
            && $contract->source === 'emprego' && ($contract->metadata['income_type'] ?? null) === null
            && ($income->salary_income_type !== 'prize' || (int) ($contract->metadata['bonus']['income_id'] ?? 0) === $income->id);
    }

    private function balanceHistory(): array
    {
        $user = auth()->user();
        $scope = fn ($query) => $query->where('workspace_id', $user->current_workspace_id)->where('user_id', $user->id);
        $rows = collect();
        $today = today()->toDateString();
        $limit = $this->detailsPage * 20 + 1;

        if ($this->details === 'meal_history') {
            $contractIds = $scope(RecurringIncome::query())->where('source', 'emprego')->get()
                ->reject(fn (RecurringIncome $contract) => ($contract->metadata['income_type'] ?? null) === 'meal_card_allowance')
                ->modelKeys();
            $payments = $scope(SalaryPayment::with('recurringIncome'))
                ->where(fn ($query) => $query->whereIn('recurring_income_id', $contractIds)->orWhereNull('recurring_income_id'))
                ->where('status', 'paid')->where(fn ($query) => $query->whereNull('paid_at')->orWhereDate('paid_at', '<=', $today))
                ->get()->filter(fn (SalaryPayment $payment) => $payment->isReceivedOnMealCard());
            foreach ($payments as $payment) {
                $date = $payment->paid_at?->toDateString() ?? sprintf('%04d-%02d-01', $payment->payment_year, $payment->payment_month);
                $rows->push(['type' => 'salary_payment', 'id' => $payment->id, 'label' => 'Carregamento · '.$payment->contractDescription(), 'date' => $date, 'detail' => ($payment->paid_at?->format('d/m/Y') ?: 'Data de pagamento não indicada').' · +'.number_format((float) $payment->meal_allowance, 2, ',', ' ').' €', 'editable' => false]);
            }
            $expenses = $scope(Expense::query())->where('metadata->payment_source', 'meal_card')->whereDate('spent_at', '<=', $today)
                ->orderByDesc('spent_at')->orderByDesc('id')->limit($limit)->get();
            foreach ($expenses as $expense) {
                $rows->push(['type' => 'expense', 'id' => $expense->id, 'label' => $expense->description ?: 'Despesa no cartão-refeição', 'date' => $expense->spent_at->toDateString(), 'detail' => $expense->spent_at->format('d/m/Y').' · −'.number_format((float) ($expense->amount_converted ?? $expense->amount), 2, ',', ' ').' €', 'editable' => ! $user->isViewer() && ! $expense->is_company]);
            }
        } else {
            $accounts = $scope(BankAccount::query())->get()->filter(fn (BankAccount $account) => $account->include_in_total && $account->status !== 'archived')->keyBy('id');
            $ids = $accounts->keys()->all();
            $incomes = $scope(Income::with('salaryContract'))->whereIn('bank_account_id', $ids)
                ->where(fn ($query) => $query->whereNull('added_to_salary')->orWhere('added_to_salary', false))
                ->whereDate('received_at', '<=', $today)->orderByDesc('received_at')->orderByDesc('id')->limit($limit)->get();
            foreach ($incomes as $income) {
                $rows->push(['type' => 'income', 'id' => $income->id, 'label' => $income->description ?: 'Receita bancária', 'date' => $income->received_at->toDateString(), 'detail' => $income->received_at->format('d/m/Y').' · '.$accounts[$income->bank_account_id]->name.' · +'.number_format((float) $income->amount, 2, ',', ' ').' '.($income->currency ?: $accounts[$income->bank_account_id]->currency ?: 'EUR').($income->bank_balance_posted ? ' · Já incluída no saldo da conta' : ''), 'editable' => $this->canEditIncome($income)]);
            }
            $expenses = $scope(Expense::query())->whereIn('bank_account_id', $ids)->whereDate('spent_at', '<=', $today)
                ->orderByDesc('spent_at')->orderByDesc('id')->limit($limit)->get();
            foreach ($expenses as $expense) {
                $rows->push(['type' => 'expense', 'id' => $expense->id, 'label' => $expense->description ?: 'Despesa bancária', 'date' => $expense->spent_at->toDateString(), 'detail' => $expense->spent_at->format('d/m/Y').' · '.$accounts[$expense->bank_account_id]->name.' · −'.number_format((float) $expense->amount, 2, ',', ' ').' '.($expense->currency ?: $accounts[$expense->bank_account_id]->currency ?: 'EUR'), 'editable' => ! $user->isViewer() && ! $expense->is_company]);
            }
            $payments = $scope(SalaryPayment::with(['recurringIncome' => fn ($query) => $query->where('workspace_id', $user->current_workspace_id)->where('user_id', $user->id)]))->where('status', 'paid')
                ->where(fn ($query) => $query->whereNull('paid_at')->orWhereDate('paid_at', '<=', $today))
                ->where(fn ($query) => $query->whereIn('bank_account_id', $ids)->orWhereIn('meal_allowance_bank_account_id', $ids))->get();
            foreach ($payments as $payment) {
                foreach (['bank_account_id' => $payment->salaryMovementAmount(), 'meal_allowance_bank_account_id' => (float) $payment->meal_allowance_bank_balance_amount] as $field => $amount) {
                    $account = $accounts->get($payment->{$field});
                    if (! $account || $amount <= 0) {
                        continue;
                    }
                    $date = $payment->paid_at?->toDateString() ?? sprintf('%04d-%02d-01', $payment->payment_year, $payment->payment_month);
                    $balanceNote = $field === 'bank_account_id' && (float) $payment->bank_balance_amount <= 0
                        ? 'Lançamento no saldo não confirmado' : 'Já incluído no saldo da conta';
                    $rows->push(['type' => 'salary_payment', 'id' => $payment->id, 'label' => ($field === 'bank_account_id' ? 'Salário · ' : 'Alimentação · ').$payment->contractDescription(), 'date' => $date, 'detail' => ($payment->paid_at?->format('d/m/Y') ?: 'Data de pagamento não indicada').' · '.$account->name.' · +'.number_format($amount, 2, ',', ' ').' '.($account->currency ?: 'EUR').' · '.$balanceNote, 'editable' => false]);
                }
            }
            $transfers = $scope(BankTransfer::query())->where('status', 'completed')->whereDate('transferred_at', '<=', $today)
                ->where(fn ($query) => $query->whereIn('from_account_id', $ids)->orWhereIn('to_account_id', $ids))
                ->orderByDesc('transferred_at')->orderByDesc('id')->limit($limit)->get();
            foreach ($transfers as $transfer) {
                foreach (['from_account_id' => '−', 'to_account_id' => '+'] as $field => $sign) {
                    $account = $accounts->get($transfer->{$field});
                    if (! $account) {
                        continue;
                    }
                    $rows->push(['type' => 'transfer', 'id' => $transfer->id, 'label' => $transfer->description ?: 'Transferência bancária', 'date' => $transfer->transferred_at->toDateString(), 'detail' => $transfer->transferred_at->format('d/m/Y').' · '.$account->name.' · '.$sign.number_format((float) $transfer->amount, 2, ',', ' ').' '.($transfer->currency ?: $account->currency ?: 'EUR'), 'editable' => false]);
                }
            }
        }

        $rows = $rows->sortByDesc('date')->values();
        $offset = ($this->detailsPage - 1) * 20;

        return [
            'title' => $this->details === 'bank_history' ? 'Histórico bancário' : 'Histórico do cartão-refeição',
            'records' => $rows->slice($offset, 20),
            'page' => $this->detailsPage,
            'has_more' => $rows->count() > $offset + 20,
        ];
    }

    #[On('mobile-summary-requested')]
    public function loadSummary(): void
    {
        $this->loaded = true;
    }

    public function render()
    {
        $user = auth()->user();
        if (! $this->loaded || ! $user->currentWorkspace) {
            return view('livewire.mobile-account-summary', ['summary' => null, 'detailsData' => null]);
        }

        $scope = fn ($query) => $query->where('workspace_id', $user->current_workspace_id)->where('user_id', $user->id);

        $accounts = $scope(BankAccount::query())->withRecordedBalanceTotals()->orderBy('name')->get()
            ->map(function (BankAccount $account): array {
                $parts = $account->recordedBalanceComponents();

                return [
                    'id' => $account->id,
                    'name' => $account->name,
                    'bank' => $account->bank_name,
                    'currency' => $account->currency ?: 'EUR',
                    'status' => $account->status,
                    'included' => $account->include_in_total,
                    'balance' => round($parts['base'] + $parts['incomes'] - $parts['expenses'], 2),
                ];
            });

        $recurring = $scope(RecurringIncome::query())->orderBy('description')->get();
        $contracts = $recurring->where('source', 'emprego')
            ->reject(fn (RecurringIncome $income) => ($income->metadata['income_type'] ?? null) === 'meal_card_allowance');
        $mealCardPayments = $scope(SalaryPayment::with('recurringIncome'))
            ->where(fn ($query) => $query->whereIn('recurring_income_id', $contracts->modelKeys())->orWhereNull('recurring_income_id'))
            ->where('status', 'paid')
            ->where(fn ($query) => $query->whereNull('paid_at')->orWhereDate('paid_at', '<=', today()->toDateString()))
            ->get()
            ->filter(fn (SalaryPayment $payment) => $payment->isReceivedOnMealCard());
        $mealCardExpenses = $scope(Expense::query())
            ->where('metadata->payment_source', 'meal_card')
            ->whereDate('spent_at', '<=', today()->toDateString())
            ->selectRaw('COUNT(*) as record_count, COALESCE(SUM(COALESCE(amount_converted, amount)), 0) as total')
            ->first();
        $subscriptions = $scope(Subscription::query())->get()
            ->filter(fn (Subscription $item) => ($item->status ?: ($item->is_active ? 'active' : 'paused')) === 'active');
        $investments = $scope(Investment::query())->get(['quantity', 'average_price', 'fees']);
        $incomeStats = $scope(Income::query())->selectRaw('COUNT(*) as record_count, COALESCE(SUM(amount), 0) as total')->first();
        $expenseStats = $scope(Expense::query())->selectRaw('COUNT(*) as record_count, COALESCE(SUM(amount), 0) as total')->first();
        $goalStats = $scope(Goal::query())->selectRaw('COUNT(*) as record_count, COALESCE(SUM(current_amount), 0) as saved, COALESCE(SUM(target_amount), 0) as target')->first();
        $debtStats = $scope(Debt::query())->where('is_paid', false)
            ->selectRaw("COUNT(*) as record_count, COALESCE(SUM(CASE WHEN type = 'owe' THEN amount ELSE 0 END), 0) as pay, COALESCE(SUM(CASE WHEN type = 'owed' THEN amount ELSE 0 END), 0) as receive")->first();

        return view('livewire.mobile-account-summary', ['detailsData' => $this->detailRecords(), 'summary' => [
            'workspace' => $user->currentWorkspace,
            'accounts' => $accounts,
            'bank_totals' => $accounts->filter(fn ($account) => $account['included'] && $account['status'] !== 'archived')
                ->groupBy('currency')
                ->map(fn ($group) => round($group->sum('balance'), 2)),
            'meal_card_balance' => round((float) $mealCardPayments->sum('meal_allowance') - (float) $mealCardExpenses->total, 2),
            'meal_card_has_movements' => $mealCardPayments->isNotEmpty() || (int) $mealCardExpenses->record_count > 0,
            'contracts' => $contracts,
            'income_count' => (int) $incomeStats->record_count,
            'income_total' => (float) $incomeStats->total,
            'expense_count' => (int) $expenseStats->record_count,
            'expense_total' => (float) $expenseStats->total,
            'investment_count' => $investments->count(),
            'invested' => $investments->sum(fn (Investment $item) => $item->quantity * $item->average_price + $item->fees),
            'goal_count' => (int) $goalStats->record_count,
            'goal_saved' => (float) $goalStats->saved,
            'goal_target' => (float) $goalStats->target,
            'debt_count' => (int) $debtStats->record_count,
            'debt_pay' => (float) $debtStats->pay,
            'debt_receive' => (float) $debtStats->receive,
            'subscription_count' => $subscriptions->count(),
            'subscription_personal' => $subscriptions->where('paid_by_company', false)->sum(fn ($item) => SubscriptionCycleService::toMonthly((float) $item->amount, $item->cycle)),
            'subscription_company' => $subscriptions->where('paid_by_company', true)->sum(fn ($item) => SubscriptionCycleService::toMonthly((float) $item->amount, $item->cycle)),
            'recurring_count' => $recurring->where('is_active', true)->count(),
            'reminder_count' => $scope(Reminder::query())->where('is_completed', false)->count(),
            'category_count' => $scope(Category::query())->count(),
            'activity_count' => $scope(FitnessActivity::query())->count(),
            'vacation_count' => $scope(CalendarVacation::query())->count(),
        ]]);
    }

    #[On('dashboard-record-created')]
    public function refreshSummary(): void
    {
    }
}
