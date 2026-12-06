<?php

namespace App\Livewire;

use App\Models\BankAccount;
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

    public function openDetails(string $type): void
    {
        abort_unless(in_array($type, ['income', 'expense', 'investment', 'goal', 'reminder', 'debt_owe', 'debt_owed', 'subscription_personal', 'subscription_company'], true), 404);
        $this->details = $type;
        $this->detailsPage = 1;
    }

    public function closeDetails(): void
    {
        $this->details = null;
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

        $user = auth()->user();
        $query = match ($this->details) {
            'income' => Income::query()->with('salaryContract')->orderByDesc('received_at'),
            'expense' => Expense::query()->orderByDesc('spent_at'),
            'investment' => Investment::query()->orderBy('name'),
            'goal' => Goal::query()->orderBy('name'),
            'reminder' => Reminder::query()->where('is_completed', false)->orderBy('remind_at'),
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
                'debt_owe' => 'Dívidas por pagar',
                'debt_owed' => 'Valores a receber',
                'subscription_personal' => 'Assinaturas pessoais ativas',
                'subscription_company' => 'Assinaturas pagas pela empresa',
            },
            'records' => collect($records->items())->map(function ($record) use ($type, $user): array {
                $editable = ! $user->isViewer();
                if ($type === 'expense' && $record->is_company) {
                    $editable = false;
                }
                if ($type === 'income' && (
                    in_array($record->salary_income_type, ['statement_salary', 'holiday_allowance', 'christmas_allowance'], true)
                    || ($record->salary_recurring_income_id && ! $record->salaryContract)
                    || ($record->salary_income_type === 'prize' && (int) ($record->salaryContract?->metadata['bonus']['income_id'] ?? 0) !== $record->id)
                )) {
                    $editable = false;
                }

                $label = match ($type) {
                    'income', 'expense' => $record->description ?: ($type === 'income' ? 'Receita' : 'Despesa'),
                    'reminder' => $record->title,
                    'debt' => $record->person_name,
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
                };

                return compact('type', 'label', 'detail', 'editable') + ['id' => $record->id];
            }),
            'page' => $records->currentPage(),
            'has_more' => $records->hasMorePages(),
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
