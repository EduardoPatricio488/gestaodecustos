<?php

namespace App\Models;

use App\Services\PortugueseNetPayCalculator;
use App\Traits\BelongsToWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringIncome extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'user_id', 'workspace_id', 'bank_account_id', 'description', 'amount', 'day_of_month',
        'is_active', 'source', 'frequency', 'tax_estimate', 'notes', 'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'is_active' => 'boolean',
        'amount' => 'decimal:2',
        'tax_estimate' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (RecurringIncome $income): void {
            if (! $income->workspace_id) {
                return;
            }

            $workspace = Workspace::withoutGlobalScopes()->find($income->workspace_id);
            if (! $workspace) {
                throw new \DomainException('O workspace do rendimento não existe.');
            }

            if ($income->bank_account_id) {
                $account = BankAccount::withoutGlobalScopes()
                    ->whereKey($income->bank_account_id)
                    ->where('workspace_id', $income->workspace_id)
                    ->first();

                if (! $account) {
                    throw new \DomainException('A conta bancária selecionada não pertence ao workspace.');
                }

                if ($workspace->type === 'personal' && (int) $account->user_id !== (int) $income->user_id) {
                    throw new \DomainException('A conta bancária selecionada não pertence ao utilizador.');
                }
            }

            if ($income->user_id) {
                $isMember = $workspace->users()->whereKey($income->user_id)->exists()
                    || (int) $workspace->owner_id === (int) $income->user_id;

                if (! $isMember) {
                    throw new \DomainException('O utilizador do rendimento não pertence ao workspace.');
                }
            }

            $actor = auth()->user();
            if ($actor && $income->exists && (int) $income->user_id !== (int) $actor->id && in_array($workspace->type, ['business', 'company'], true)) {
                app(\App\Services\BusinessAccessService::class)->assert('manage_financials', $actor, $workspace);
            }
        });
    }

    public function paymentDateInMonth(CarbonInterface $month): CarbonInterface
    {
        return $month->copy()->startOfMonth()->day(max(1, min($month->daysInMonth, (int) $this->day_of_month)));
    }

    public function duodecimosOn(CarbonInterface $paymentDate): float
    {
        $start = $this->metadata['duodecimos_start_date'] ?? null;

        return $start && $paymentDate->toDateString() < $start
            ? 0.0
            : (float) ($this->metadata['monthly_duodecimos'] ?? 0);
    }

    public function amountOnPaymentDate(CarbonInterface $paymentDate): float
    {
        $amount = (float) $this->amount;
        $metadata = $this->metadata ?? [];
        $configuredDuodecimos = (float) ($metadata['monthly_duodecimos'] ?? 0);

        if ($configuredDuodecimos <= 0 || $this->duodecimosOn($paymentDate) > 0) {
            return $amount;
        }

        // Keep the configured net amount and remove the net effect of the instalments before their start.
        $calculator = app(PortugueseNetPayCalculator::class);
        $bonus = $metadata['bonus'] ?? [];
        $monthlyBonus = ($bonus['type'] ?? null) === 'monthly' ? (float) ($bonus['gross'] ?? 0) : 0;
        $withDuodecimos = $calculator->calculateEmployment($metadata, $configuredDuodecimos, $monthlyBonus);
        $withoutDuodecimos = $calculator->calculateEmployment($metadata, 0, $monthlyBonus);

        return round(max(0, $amount + $withoutDuodecimos['net'] - $withDuodecimos['net']), 2);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function salaryPayments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }

    public function salaryDocuments(): HasMany
    {
        return $this->hasMany(SalaryDocument::class);
    }
}
