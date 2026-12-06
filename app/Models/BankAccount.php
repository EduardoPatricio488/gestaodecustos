<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id', 'user_id', 'name', 'type', 'is_business', 'color', 'icon', 'status', 'description', 'opened_at', 'include_in_total', 'alert_below',
        'bank_name', 'country', 'iban', 'account_number', 'swift', 'holder_name', 'currency', 'balance', 'credit_limit', 'forecast_balance', 'risk_score', 'tags', 'notes',
        'statement_available_balance', 'statement_balance_date', 'statement_balance_recorded_at', 'statement_base_balance', 'statement_income_watermark', 'statement_expense_watermark',
    ];

    protected $casts = [
        'tags' => 'array', 'is_business' => 'boolean', 'include_in_total' => 'boolean', 'balance' => 'float', 'credit_limit' => 'float', 'forecast_balance' => 'float', 'alert_below' => 'float', 'risk_score' => 'integer', 'opened_at' => 'date',
        'statement_balance_date' => 'date', 'statement_balance_recorded_at' => 'datetime',
    ];

    /**
     * Restricts account selectors and bank totals to actual bank/cash accounts.
     * XTB and AforroNet are investment providers, not bank accounts.
     */
    public function scopeOnlyBankAccounts($query)
    {
        return $query
            ->whereNotIn('type', ['investimento', 'investimentos'])
            ->whereRaw("LOWER(CONCAT(COALESCE(name, ''), ' ', COALESCE(bank_name, ''))) NOT LIKE ?", ['%xtb%'])
            ->whereRaw("REPLACE(LOWER(CONCAT(COALESCE(name, ''), ' ', COALESCE(bank_name, ''))), ' ', '') NOT LIKE ?", ['%aforronet%']);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function recurringIncomes(): HasMany
    {
        return $this->hasMany(RecurringIncome::class);
    }

    public function reserves(): HasMany
    {
        return $this->hasMany(BankReserve::class);
    }

    public function transfersOut(): HasMany
    {
        return $this->hasMany(BankTransfer::class, 'from_account_id');
    }

    public function transfersIn(): HasMany
    {
        return $this->hasMany(BankTransfer::class, 'to_account_id');
    }

    public function getCurrentBalanceAttribute(): float
    {
        $snapshot = $this->statementBalanceComponents();
        if ($snapshot !== null) {
            return round($snapshot['base'] + $snapshot['incomes'] - $snapshot['expenses'], 2);
        }

        $incomes = $this->attributes['current_balance_income_total']
            ?? (float) $this->incomes()->contributingToCurrentBalance()->sum('amount');
        $expenses = $this->attributes['current_balance_expense_total']
            ?? (float) $this->expenses()->sum('amount');
        $recurringDue = $this->attributes['current_balance_recurring_due']
            ?? (float) $this->recurringIncomes()
                ->where('is_active', true)
                ->where('day_of_month', '<=', now()->day)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('salary_payments')
                        ->whereColumn('salary_payments.recurring_income_id', 'recurring_incomes.id')
                        ->whereColumn('salary_payments.bank_account_id', 'recurring_incomes.bank_account_id')
                        ->where('salary_payments.payment_month', now()->month)
                        ->where('salary_payments.payment_year', now()->year)
                        ->where('salary_payments.status', 'paid')
                        ->where('salary_payments.bank_balance_amount', '>', 0);
                })
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('incomes')
                        ->whereColumn('incomes.salary_recurring_income_id', 'recurring_incomes.id')
                        ->where('incomes.salary_income_type', 'statement_salary')
                        ->whereBetween('incomes.received_at', [now()->startOfMonth()->toDateString(), now()->toDateString()]);
                })
                ->sum('amount');

        return (float) $this->balance + (float) $incomes - (float) $expenses + (float) $recurringDue;
    }

    public function statementBalanceComponents(): ?array
    {
        if ($this->statement_available_balance === null) {
            return null;
        }

        $date = $this->statement_balance_date->toDateString();
        $recordedDate = $this->statement_balance_recorded_at->toDateString();
        $incomes = $this->incomes()->contributingToCurrentBalance()
            ->where(fn ($query) => $query->where('id', '>', $this->statement_income_watermark)
                ->orWhereDate('received_at', '>', $recordedDate))
            ->whereDate('received_at', '>=', $date)->whereDate('received_at', '<=', now()->toDateString())
            ->where(fn ($query) => $query->whereDate('received_at', '>', $date)->orWhereNull('bank_statement_import_id'))
            ->sum('amount');
        $expenses = $this->expenses()
            ->where(fn ($query) => $query->where('id', '>', $this->statement_expense_watermark)
                ->orWhereDate('spent_at', '>', $recordedDate))
            ->whereDate('spent_at', '>=', $date)->whereDate('spent_at', '<=', now()->toDateString())
            ->where(fn ($query) => $query->whereDate('spent_at', '>', $date)->orWhereNull('bank_statement_import_id'))
            ->sum('amount');

        return [
            'base' => (float) $this->statement_available_balance + (float) $this->balance - (float) $this->statement_base_balance,
            'incomes' => (float) $incomes,
            'expenses' => (float) $expenses,
        ];
    }

    public function recordedBalanceComponents(): array
    {
        $snapshot = $this->statementBalanceComponents();
        if ($snapshot !== null) {
            return $snapshot;
        }

        return [
            'base' => (float) $this->balance,
            'incomes' => array_key_exists('recorded_income_total', $this->attributes)
                ? (float) $this->attributes['recorded_income_total']
                : (float) $this->incomes()->contributingToCurrentBalance()->whereDate('received_at', '<=', now()->toDateString())->sum('amount'),
            'expenses' => array_key_exists('recorded_expense_total', $this->attributes)
                ? (float) $this->attributes['recorded_expense_total']
                : (float) $this->expenses()->whereDate('spent_at', '<=', now()->toDateString())->sum('amount'),
        ];
    }

    public function scopeWithRecordedBalanceTotals($query)
    {
        return $query
            ->withSum(['incomes as recorded_income_total' => fn ($q) => $q->contributingToCurrentBalance()->whereDate('received_at', '<=', now()->toDateString())], 'amount')
            ->withSum(['expenses as recorded_expense_total' => fn ($q) => $q->whereDate('spent_at', '<=', now()->toDateString())], 'amount');
    }

    public function expenseAffectsCurrentBalance(?Expense $expense, string $date): bool
    {
        if ($this->statement_available_balance === null) {
            return true;
        }

        $statementDate = $this->statement_balance_date->toDateString();
        $recordedDate = $this->statement_balance_recorded_at->toDateString();
        if ($date < $statementDate || $date > now()->toDateString()) {
            return false;
        }
        if ($expense?->exists && $expense->id <= $this->statement_expense_watermark && $date <= $recordedDate) {
            return false;
        }

        return $date !== $statementDate || ! $expense?->bank_statement_import_id;
    }

    /**
     * Scope used by dashboard/list views that need the current balance for many
     * accounts at once. Reconciled accounts calculate subsequent movements separately.
     */
    public function scopeWithCurrentBalanceTotals($query)
    {
        $today = now()->day;
        $month = now()->month;
        $year = now()->year;

        return $query
            ->withSum([
                'incomes as current_balance_income_total' => function ($query): void {
                    $query->contributingToCurrentBalance();
                },
            ], 'amount')
            ->withSum('expenses as current_balance_expense_total', 'amount')
            ->withSum([
                'recurringIncomes as current_balance_recurring_due' => function ($q) use ($today, $month, $year) {
                    $q->where('is_active', true)
                        ->where('day_of_month', '<=', $today)
                        ->whereNotExists(function ($query) use ($month, $year): void {
                            $query->selectRaw('1')
                                ->from('salary_payments')
                                ->whereColumn('salary_payments.recurring_income_id', 'recurring_incomes.id')
                                ->whereColumn('salary_payments.bank_account_id', 'recurring_incomes.bank_account_id')
                                ->where('salary_payments.payment_month', $month)
                                ->where('salary_payments.payment_year', $year)
                                ->where('salary_payments.status', 'paid')
                                ->where('salary_payments.bank_balance_amount', '>', 0);
                        })
                        ->whereNotExists(function ($query): void {
                            $query->selectRaw('1')->from('incomes')
                                ->whereColumn('incomes.salary_recurring_income_id', 'recurring_incomes.id')
                                ->where('incomes.salary_income_type', 'statement_salary')
                                ->whereBetween('incomes.received_at', [now()->startOfMonth()->toDateString(), now()->toDateString()]);
                        });
                },
            ], 'amount');
    }

    public function getCreditUsedAttribute(): float
    {
        if ($this->type !== 'credito' || ! $this->credit_limit) {
            return 0;
        }

        return abs($this->current_balance);
    }

    public function getCreditUsagePercentAttribute(): float
    {
        if ($this->type !== 'credito' || ! $this->credit_limit) {
            return 0;
        }

        return round(($this->credit_used / $this->credit_limit) * 100, 2);
    }

    public function getForecastAttribute(): float
    {
        return (float) ($this->forecast_balance ?? $this->current_balance);
    }

    public function getIcon(): string
    {
        return match ($this->type) {
            'poupanca' => 'wallet','cash' => 'banknotes','credito' => 'credit-card','tesouraria' => 'building-office','operacoes' => 'cog','salarios' => 'users','impostos' => 'document-currency-euro',default => 'building-library',
        };
    }
}
