<?php

namespace App\Models;

use App\Services\AutoSavingsService;
use App\Services\CurrencyService;
use App\Traits\BelongsToWorkspace;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\DomainException;

class Income extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = [
        'user_id', 'workspace_id', 'bank_statement_import_id', 'recurring_income_id', 'salary_recurring_income_id', 'salary_income_type', 'service_unit_amount', 'service_quantity',
        'bank_account_id', 'category_id', 'added_to_salary', 'description', 'amount', 'currency',
        'amount_converted', 'received_at', 'type', 'source', 'frequency', 'tax_estimate', 'notes',
    ];

    protected $casts = [
        'received_at' => 'date',
        'amount' => 'decimal:2',
        'amount_converted' => 'decimal:2',
        'service_unit_amount' => 'decimal:2',
        'service_quantity' => 'integer',
        'added_to_salary' => 'boolean',
        'bank_balance_posted' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Income $income): void {
            if (! $income->workspace_id || ! is_numeric($income->amount)) {
                return;
            }

            $amount = round((float) $income->amount, 2);
            if ($amount <= 0) {
                throw new DomainException('O valor da receita deve ser superior a zero.');
            }

            if ($income->category_id) {
                $workspace = Workspace::withoutGlobalScopes()->find($income->workspace_id);
                $categoryQuery = Category::withoutGlobalScopes()
                    ->whereKey($income->category_id)
                    ->where('workspace_id', $income->workspace_id);
                if ($workspace?->type === 'personal') {
                    $categoryQuery->where('user_id', $income->user_id);
                }
                if (! $categoryQuery->exists()) {
                    throw new DomainException('A categoria selecionada não pertence ao utilizador ou à empresa.');
                }
            }

            $workspaceCurrency = strtoupper((string) (Workspace::find($income->workspace_id)?->currency ?? 'EUR'));
            $transactionCurrency = strtoupper((string) ($income->currency ?: $workspaceCurrency));

            $income->currency = $transactionCurrency;
            $income->forceFill([
                'amount' => $amount,
                'amount_converted' => round((float) CurrencyService::convert($amount, $transactionCurrency, $workspaceCurrency), 2),
            ]);
        });

        static::created(function (Income $income): void {
            app(AutoSavingsService::class)->applyForIncome($income);
        });
    }

    public function scopeContributingToCurrentBalance($query)
    {
        return $query->where('bank_balance_posted', false)
            ->where(function ($query): void {
                $query->whereNull('salary_income_type')
                    ->orWhereNotIn('salary_income_type', ['holiday_allowance', 'christmas_allowance'])
                    ->orWhereDate('received_at', '<=', now()->toDateString());
            });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function recurringIncome(): BelongsTo
    {
        return $this->belongsTo(RecurringIncome::class, 'recurring_income_id');
    }

    public function salaryContract(): BelongsTo
    {
        return $this->belongsTo(RecurringIncome::class, 'salary_recurring_income_id');
    }

    public function goalContributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class);
    }
}
