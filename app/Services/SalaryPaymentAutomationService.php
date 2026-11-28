<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Income;
use App\Models\RecurringIncome;
use App\Models\SalaryPayment;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SalaryPaymentAutomationService
{
    public function __construct(private PortugueseNetPayCalculator $calculator)
    {
    }

    public function processDuePayments(?CarbonInterface $date = null): int
    {
        $date = $date?->copy() ?? now();
        $created = 0;

        RecurringIncome::withoutGlobalScopes()
            ->where('source', 'emprego')
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(100, function ($salaries) use ($date, &$created): void {
                foreach ($salaries as $salary) {
                    if ($this->ensureMonthlyPayment($salary->id, $date)) {
                        $created++;
                    }
                }
            });

        return $created;
    }

    public function processSalaryPayment(RecurringIncome $salary, ?CarbonInterface $date = null): bool
    {
        return $this->ensureMonthlyPayment($salary->id, $date?->copy() ?? now());
    }

    public function scheduleUpcomingSalaryPayment(RecurringIncome $salary, ?CarbonInterface $date = null): bool
    {
        $targetDate = $date?->copy() ?? now()->addMonthNoOverflow()->startOfMonth();

        return $this->ensureMonthlyPayment($salary->id, $targetDate, true);
    }

    private function ensureMonthlyPayment(int $salaryId, CarbonInterface $date, bool $forcePending = false): bool
    {
        return DB::transaction(function () use ($salaryId, $date, $forcePending): bool {
            $salary = RecurringIncome::withoutGlobalScopes()
                ->whereKey($salaryId)
                ->lockForUpdate()
                ->first();

            if (! $salary) {
                return false;
            }

            $paymentDate = $salary->paymentDateInMonth($date);
            $due = ! $forcePending && $date->greaterThanOrEqualTo($paymentDate);
            $payment = SalaryPayment::query()
                ->where('recurring_income_id', $salary->id)
                ->where('payment_year', $date->year)
                ->where('payment_month', $date->month)
                ->lockForUpdate()
                ->first();

            $metadata = $salary->metadata ?? [];
            $duodecimos = $salary->duodecimosOn($paymentDate);
            $partialMonth = $this->calculatePartialMonth($metadata, $paymentDate, $duodecimos, 0);

            if ($payment?->status === 'paid') {
                if ($payment->is_automatic && $partialMonth) {
                    $previousBalanceAmount = (float) $payment->bank_balance_amount;
                    $previousMealAccountId = $payment->meal_allowance_bank_account_id;
                    $previousMealBalanceAmount = (float) $payment->meal_allowance_bank_balance_amount;
                    $payment->salary_base_gross = $partialMonth['salary_gross'];
                    $payment->social_security = $partialMonth['social_security'];
                    $payment->irs = $partialMonth['irs'];
                    $payment->meal_allowance = $partialMonth['meal_allowance'];
                    $payment->net_received = $partialMonth['salary_net'];
                    $payment->notes = $partialMonth['note'];

                    $mealCard = ($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card';
                    $targetBalanceAmount = $payment->bank_account_id
                        ? round(max(0, $payment->net_received + ($mealCard ? 0 : $payment->meal_allowance)), 2)
                        : 0;
                    $balanceDelta = round($targetBalanceAmount - $previousBalanceAmount, 2);

                    if ($payment->bank_account_id && $balanceDelta > 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->bank_account_id)
                            ->increment('balance', $balanceDelta);
                    } elseif ($payment->bank_account_id && $balanceDelta < 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->bank_account_id)
                            ->decrement('balance', abs($balanceDelta));
                    }

                    $payment->bank_balance_amount = $targetBalanceAmount;

                    $targetMealBalanceAmount = ($payment->meal_allowance_destination ?? 'meal_card') === 'bank'
                        && $payment->meal_allowance_bank_account_id
                        ? round(max(0, (float) $payment->meal_allowance), 2)
                        : 0;
                    if ($previousMealAccountId === $payment->meal_allowance_bank_account_id && $payment->meal_allowance_bank_account_id) {
                        $mealDelta = round($targetMealBalanceAmount - $previousMealBalanceAmount, 2);
                        if ($mealDelta > 0) {
                            BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                                ->whereKey($payment->meal_allowance_bank_account_id)->increment('balance', $mealDelta);
                        } elseif ($mealDelta < 0) {
                            BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                                ->whereKey($payment->meal_allowance_bank_account_id)->decrement('balance', abs($mealDelta));
                        }
                    } else {
                        if ($previousMealAccountId && $previousMealBalanceAmount > 0) {
                            BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                                ->whereKey($previousMealAccountId)->decrement('balance', $previousMealBalanceAmount);
                        }
                        if ($payment->meal_allowance_bank_account_id && $targetMealBalanceAmount > 0) {
                            BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                                ->whereKey($payment->meal_allowance_bank_account_id)->increment('balance', $targetMealBalanceAmount);
                        }
                    }
                    $payment->meal_allowance_bank_balance_amount = $targetMealBalanceAmount;
                    $payment->save();
                }

                return false;
            }

            if (! $payment && ! $this->isEligible($salary, $paymentDate)) {
                return false;
            }
            $configuredDuodecimos = (float) ($metadata['monthly_duodecimos'] ?? 0);
            $bonus = $metadata['bonus'] ?? [];
            $monthlyBonus = ($bonus['type'] ?? null) === 'monthly' ? (float) ($bonus['gross'] ?? 0) : 0;

            if ($payment?->is_automatic && array_key_exists('duodecimos_start_date', $metadata)
                && (float) $payment->allowances_duodecimos !== $duodecimos) {
                $oldPayroll = $this->calculator->calculateEmployment($metadata, (float) $payment->allowances_duodecimos, $monthlyBonus);
                $newPayroll = $this->calculator->calculateEmployment($metadata, $duodecimos, $monthlyBonus);

                $payment->allowances_duodecimos = $duodecimos;
                $payment->social_security = round(max(0, (float) $payment->social_security + $newPayroll['social_security'] - $oldPayroll['social_security']), 2);
                $payment->irs = round(max(0, (float) $payment->irs + $newPayroll['irs'] - $oldPayroll['irs']), 2);
                $payment->net_received = round(max(0, (float) $payment->net_received + $newPayroll['net'] - $oldPayroll['net']), 2);

                if (! $due) {
                    $payment->save();
                }
            }

            if ($payment && ! $due) {
                if ($payment->is_automatic && $partialMonth) {
                    $payment->salary_base_gross = $partialMonth['salary_gross'];
                    $payment->social_security = $partialMonth['social_security'];
                    $payment->irs = $partialMonth['irs'];
                    $payment->meal_allowance = $partialMonth['meal_allowance'];
                    $payment->net_received = $partialMonth['salary_net'];
                    $payment->notes = $partialMonth['note'];
                    $payment->save();
                }

                return false;
            }

            $serviceMonth = $date->copy()->subMonthNoOverflow();
            $salaryServiceAdditions = (float) Income::query()
                ->where('workspace_id', $salary->workspace_id)
                ->where('user_id', $salary->user_id)
                ->where('salary_recurring_income_id', $salary->id)
                ->where('salary_income_type', 'service')
                ->where('added_to_salary', true)
                ->whereMonth('received_at', $serviceMonth->month)
                ->whereYear('received_at', $serviceMonth->year)
                ->sum(DB::raw('COALESCE(amount_converted, amount)'));

            if ($payment) {
                if ($payment->is_automatic && $partialMonth) {
                    $payment->salary_base_gross = $partialMonth['salary_gross'];
                    $payment->social_security = $partialMonth['social_security'];
                    $payment->irs = $partialMonth['irs'];
                    $payment->meal_allowance = $partialMonth['meal_allowance'];
                    $payment->net_received = $partialMonth['salary_net'];
                    $payment->notes = $partialMonth['note'];
                }

                $previousAccountId = $payment->bank_account_id;
                $previousBalanceAmount = (float) $payment->bank_balance_amount;
                $previousMealAccountId = $payment->meal_allowance_bank_account_id;
                $previousMealBalanceAmount = (float) $payment->meal_allowance_bank_balance_amount;
                $baseComplements = (float) ($metadata['other_complements'] ?? 0)
                    + (float) ($metadata['productivity_bonus'] ?? 0)
                    + (float) ($metadata['overtime'] ?? 0)
                    + (float) ($metadata['other_income'] ?? 0);
                $previousServiceAdditions = max(0, (float) $payment->other_complements - $baseComplements);
                $mealCard = ($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card';
                $mealAllowance = (float) ($metadata['calculated_sa'] ?? $payment->meal_allowance);
                $payment->status = 'paid';
                $payment->is_automatic = true;
                $payment->paid_at = $paymentDate->toDateString();
                $payment->bank_account_id = $salary->bank_account_id;
                $payment->other_complements = round($baseComplements + $salaryServiceAdditions, 2);
                $payment->net_received = round((float) $payment->net_received + $salaryServiceAdditions - $previousServiceAdditions, 2);
                $payment->save();

                $targetBalanceAmount = $payment->bank_account_id
                    ? round(max(0, (float) $payment->net_received - ($partialMonth ? 0 : ($mealCard ? (float) $payment->meal_allowance : 0))), 2)
                    : 0;

                if ($previousAccountId === $payment->bank_account_id && $payment->bank_account_id) {
                    $balanceDelta = round($targetBalanceAmount - $previousBalanceAmount, 2);
                    if ($balanceDelta > 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->bank_account_id)
                            ->increment('balance', $balanceDelta);
                    } elseif ($balanceDelta < 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->bank_account_id)
                            ->decrement('balance', abs($balanceDelta));
                    }
                } else {
                    if ($previousAccountId && $previousBalanceAmount > 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($previousAccountId)
                            ->decrement('balance', $previousBalanceAmount);
                    }
                    if ($payment->bank_account_id && $targetBalanceAmount > 0) {
                        BankAccount::withoutGlobalScopes()
                            ->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->bank_account_id)
                            ->increment('balance', $targetBalanceAmount);
                    }
                }

                $payment->bank_balance_amount = $targetBalanceAmount;

                $targetMealBalanceAmount = ($payment->meal_allowance_destination ?? 'meal_card') === 'bank'
                    && $payment->meal_allowance_bank_account_id
                    ? round(max(0, (float) $payment->meal_allowance), 2)
                    : 0;
                if ($previousMealAccountId === $payment->meal_allowance_bank_account_id && $payment->meal_allowance_bank_account_id) {
                    $mealDelta = round($targetMealBalanceAmount - $previousMealBalanceAmount, 2);
                    if ($mealDelta > 0) {
                        BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->meal_allowance_bank_account_id)->increment('balance', $mealDelta);
                    } elseif ($mealDelta < 0) {
                        BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->meal_allowance_bank_account_id)->decrement('balance', abs($mealDelta));
                    }
                } else {
                    if ($previousMealAccountId && $previousMealBalanceAmount > 0) {
                        BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                            ->whereKey($previousMealAccountId)->decrement('balance', $previousMealBalanceAmount);
                    }
                    if ($payment->meal_allowance_bank_account_id && $targetMealBalanceAmount > 0) {
                        BankAccount::withoutGlobalScopes()->where('workspace_id', $salary->workspace_id)
                            ->whereKey($payment->meal_allowance_bank_account_id)->increment('balance', $targetMealBalanceAmount);
                    }
                }
                $payment->meal_allowance_bank_balance_amount = $targetMealBalanceAmount;
                $payment->save();

                return true;
            }

            $otherComplements = (float) ($metadata['other_complements'] ?? 0)
                + (float) ($metadata['productivity_bonus'] ?? 0)
                + (float) ($metadata['overtime'] ?? 0)
                + (float) ($metadata['other_income'] ?? 0)
                + $salaryServiceAdditions;
            $partialMonth = $this->calculatePartialMonth($metadata, $paymentDate, $duodecimos, $salaryServiceAdditions);
            $payrollMetadata = $partialMonth['metadata'] ?? $metadata;
            $payroll = $this->calculator->calculateEmployment($payrollMetadata, $duodecimos, $salaryServiceAdditions);
            $scheduledPayroll = $duodecimos !== $configuredDuodecimos
                ? $this->calculator->calculateEmployment($metadata, $duodecimos, $monthlyBonus)
                : null;
            $mealAllowance = $partialMonth['meal_allowance'] ?? (float) ($metadata['calculated_sa'] ?? $payroll['meal_total']);
            $irs = ($metadata['withholding_status'] ?? 'normal') === 'exempt'
                ? 0
                : (float) ($scheduledPayroll['irs'] ?? $metadata['calculated_irs'] ?? $payroll['irs']);
            $mealCard = ($metadata['meal_allowance_destination'] ?? null) === 'meal_card';
            $mealBankAccountId = ($metadata['meal_allowance_destination'] ?? null) === 'bank' ? (int) ($metadata['meal_bank_account_id'] ?? 0) : null;
            $depositAmount = $salary->amountOnPaymentDate($paymentDate);
            $attributes = [
                'recurring_income_id' => $salary->id,
                'user_id' => $salary->user_id,
                'workspace_id' => $salary->workspace_id,
                'bank_account_id' => $salary->bank_account_id,
                'meal_allowance_destination' => $mealBankAccountId ? 'bank' : 'meal_card',
                'meal_allowance_bank_account_id' => $mealBankAccountId ?: null,
                'payment_month' => $date->month,
                'payment_year' => $date->year,
                'salary_base_gross' => $partialMonth['salary_gross'] ?? (float) ($metadata['salary_gross'] ?? 0),
                'allowances_duodecimos' => $duodecimos,
                'other_complements' => $otherComplements,
                'social_security' => $partialMonth['social_security'] ?? (float) ($scheduledPayroll['social_security'] ?? $metadata['calculated_ss'] ?? $payroll['social_security']),
                'irs' => $partialMonth['irs'] ?? (float) $irs,
                'other_deductions' => 0,
                'meal_allowance' => $mealAllowance,
                'net_received' => $partialMonth
                    ? round(max(0, $payroll['gross'] - $payroll['social_security'] - $payroll['irs']), 2)
                    : round($depositAmount + $salaryServiceAdditions + ($mealCard ? $mealAllowance : 0), 2),
                'paid_at' => $due ? $paymentDate->toDateString() : null,
                'status' => $due ? 'paid' : 'pending',
                'notes' => $partialMonth
                    ? $partialMonth['note']
                    : ($payment?->notes ?: 'Pagamento criado automaticamente pelo sistema.'),
                'bank_balance_amount' => 0,
                'meal_allowance_bank_balance_amount' => 0,
                'is_automatic' => true,
            ];
            $payment = new SalaryPayment($attributes);
            $payment->save();

            $balanceAmount = $due && $payment->bank_account_id
                ? ($partialMonth
                    ? (float) $payment->net_received + ($mealCard ? 0 : $mealAllowance)
                    : ($payment->net_received - ($mealCard ? $mealAllowance : 0)))
                : 0;
            if ($payment->bank_account_id && $balanceAmount > 0) {
                BankAccount::withoutGlobalScopes()
                    ->where('workspace_id', $salary->workspace_id)
                    ->whereKey($payment->bank_account_id)
                    ->increment('balance', $balanceAmount - (float) $payment->bank_balance_amount);
            }
            $payment->bank_balance_amount = round(max(0, $balanceAmount), 2);

            $mealBankBalanceAmount = $due && $payment->meal_allowance_destination === 'bank' && $payment->meal_allowance_bank_account_id
                ? round(max(0, (float) $payment->meal_allowance), 2)
                : 0;
            if ($payment->meal_allowance_bank_account_id && $mealBankBalanceAmount > 0) {
                BankAccount::withoutGlobalScopes()
                    ->where('workspace_id', $salary->workspace_id)
                    ->whereKey($payment->meal_allowance_bank_account_id)
                    ->increment('balance', $mealBankBalanceAmount - (float) $payment->meal_allowance_bank_balance_amount);
            }
            $payment->meal_allowance_bank_balance_amount = $mealBankBalanceAmount;
            $payment->save();

            return true;
        });
    }

    private function isEligible(RecurringIncome $salary, CarbonInterface $date): bool
    {
        $metadata = $salary->metadata ?? [];
        if (($metadata['income_type'] ?? null) === 'meal_card_allowance'
            || ($metadata['contract_status'] ?? 'active') !== 'active') {
            return false;
        }

        if (! empty($metadata['start_date']) && $date->toDateString() < $metadata['start_date']) {
            return false;
        }

        return empty($metadata['end_date']) || $date->toDateString() <= $metadata['end_date'];
    }
    /**
     * Calcula o primeiro mês de contrato proporcionalmente aos dias de calendário
     * e o subsídio de refeição pelos dias úteis efetivamente abrangidos.
     */
    private function calculatePartialMonth(array $metadata, CarbonInterface $paymentDate, float $duodecimos, float $additionalGross): ?array
    {
        $startDateValue = $metadata['start_date'] ?? null;
        if (! $startDateValue) {
            return null;
        }

        $startDate = Carbon::parse($startDateValue)->startOfDay();
        $monthStart = $paymentDate->copy()->startOfMonth();
        $monthEnd = $paymentDate->copy()->endOfMonth();

        if ($startDate->year !== $paymentDate->year
            || $startDate->month !== $paymentDate->month
            || $startDate->day <= 1
            || $startDate->greaterThan($monthEnd)) {
            return null;
        }

        $calendarDays = $monthStart->daysInMonth;
        $daysInContractMonth = $startDate->diffInDays($monthEnd) + 1;
        $factor = $daysInContractMonth / $calendarDays;
        $salaryGross = round((float) ($metadata['salary_gross'] ?? 0) * $factor, 2);

        $workingDays = 0;
        for ($day = $startDate->copy(); $day->lte($monthEnd); $day->addDay()) {
            if ($day->isWeekday()) {
                $workingDays++;
            }
        }

        $payrollMetadata = $metadata;
        $payrollMetadata['salary_gross'] = $salaryGross;
        $payrollMetadata['working_days'] = $workingDays;
        unset($payrollMetadata['calculated_ss'], $payrollMetadata['calculated_irs'], $payrollMetadata['calculated_sa']);

        $payroll = $this->calculator->calculateEmployment($payrollMetadata, $duodecimos, $additionalGross);
        $mealAllowance = round((float) ($metadata['meal_allowance'] ?? 0) * $workingDays, 2);
        $salaryNet = round(max(0, $payroll['gross'] - $payroll['social_security'] - $payroll['irs']), 2);

        return [
            'metadata' => $payrollMetadata,
            'salary_gross' => $salaryGross,
            'social_security' => $payroll['social_security'],
            'irs' => $payroll['irs'],
            'meal_allowance' => $mealAllowance,
            'salary_net' => $salaryNet,
            'note' => sprintf(
                'Pagamento proporcional: %s a %s (%d de %d dias do mês). Salário bruto: %s €. Subsídio de alimentação estimado: %s € (%d dias úteis).',
                $startDate->format('d/m/Y'),
                $monthEnd->format('d/m/Y'),
                $daysInContractMonth,
                $calendarDays,
                number_format($salaryGross, 2, ',', ' '),
                number_format($mealAllowance, 2, ',', ' '),
                $workingDays
            ),
        ];
    }

}
