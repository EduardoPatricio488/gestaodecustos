<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryPayment extends Model
{
    protected $fillable = [
        'recurring_income_id',
        'contract_description',
        'meal_card_reference_date',
        'user_id',
        'workspace_id',
        'bank_account_id',
        'meal_allowance_bank_account_id',
        'meal_allowance_destination',
        'meal_allowance_bank_balance_amount',
        'payment_month',
        'payment_year',
        'salary_base_gross',
        'allowances_duodecimos',
        'other_complements',
        'social_security',
        'irs',
        'other_deductions',
        'meal_allowance',
        'meal_allowance_manual_override',
        'net_received',
        'bank_balance_amount',
        'paid_at',
        'status',
        'is_automatic',
        'notes',
    ];

    protected $casts = [
        'salary_base_gross' => 'decimal:2',
        'allowances_duodecimos' => 'decimal:2',
        'other_complements' => 'decimal:2',
        'social_security' => 'decimal:2',
        'irs' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'meal_allowance' => 'decimal:2',
        'meal_allowance_manual_override' => 'boolean',
        'net_received' => 'decimal:2',
        'bank_balance_amount' => 'decimal:2',
        'meal_allowance_bank_balance_amount' => 'decimal:2',
        'paid_at' => 'date',
        'meal_card_reference_date' => 'date',
        'is_automatic' => 'boolean',
    ];

    public function salaryMovementAmount(): float
    {
        return (float) $this->bank_balance_amount > 0
            ? (float) $this->bank_balance_amount
            : (float) $this->net_received;
    }

    public function contractDescription(): string
    {
        return $this->recurringIncome?->description ?: ($this->contract_description ?: 'Contrato');
    }

    public function isReceivedOnMealCard(): bool
    {
        $salary = $this->recurringIncome;
        $legacyMealBankId = (int) ($salary?->metadata['meal_bank_account_id'] ?? 0);
        $legacyMealDestination = $salary !== null
            && $legacyMealBankId > 0
            && (int) $this->bank_account_id === $legacyMealBankId
            && (int) $salary->bank_account_id !== $legacyMealBankId;

        return $this->status === 'paid'
            && ($this->meal_allowance_destination ?? 'meal_card') === 'meal_card'
            && ! $legacyMealDestination;
    }

    public function recurringIncome(): BelongsTo
    {
        return $this->belongsTo(RecurringIncome::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function mealAllowanceBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'meal_allowance_bank_account_id');
    }
}
