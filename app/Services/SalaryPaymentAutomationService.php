<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Income;
use App\Models\RecurringIncome;
use App\Models\SalaryPayment;
use App\Models\Workspace;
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

                    $this->processAnnualAllowances($salary, $date);
                }
            });

        return $created;
    }

    public function processSalaryPayment(RecurringIncome $salary, ?CarbonInterface $date = null): bool
    {
        $date = $date?->copy() ?? now();
        $firstPaymentProcessed = $this->processOverdueFirstPayment($salary, $date);
        $currentPaymentProcessed = $this->ensureMonthlyPayment($salary->id, $date);
        $annualAllowancesProcessed = $this->processAnnualAllowances($salary, $date) > 0;

        return $firstPaymentProcessed || $currentPaymentProcessed || $annualAllowancesProcessed;
    }

    public function scheduleUpcomingSalaryPayment(RecurringIncome $salary, ?CarbonInterface $date = null): bool
    {
        $targetDate = $date?->copy() ?? now()->addMonthNoOverflow()->startOfMonth();

        return $this->ensureMonthlyPayment($salary->id, $targetDate, true);
    }

    public function restoreCurrentMonthForecast(RecurringIncome $salary): bool
    {
        return $this->ensureMonthlyPayment($salary->id, now(), true, true);
    }

    private function processOverdueFirstPayment(RecurringIncome $salary, CarbonInterface $date): bool
    {
        $startDateValue = ($salary->metadata ?? [])['start_date'] ?? null;
        if (! $startDateValue) {
            return false;
        }

        $startDate = Carbon::parse($startDateValue)->startOfDay();
        $firstPaymentDate = $salary->paymentDateInMonth($startDate);
        if ($firstPaymentDate->lt($startDate)
            || $firstPaymentDate->greaterThanOrEqualTo($date)
            || $firstPaymentDate->greaterThanOrEqualTo($date->copy()->startOfMonth())) {
            return false;
        }

        $existingPayment = SalaryPayment::query()
            ->where('recurring_income_id', $salary->id)
            ->where('payment_year', $firstPaymentDate->year)
            ->where('payment_month', $firstPaymentDate->month)
            ->first();

        if ($existingPayment && ! $existingPayment->is_automatic) {
            return false;
        }

        return $this->ensureMonthlyPayment($salary->id, $firstPaymentDate);
    }

    private function ensureMonthlyPayment(int $salaryId, CarbonInterface $date, bool $forcePending = false, bool $restoreForecast = false): bool
    {
        return DB::transaction(function () use ($salaryId, $date, $forcePending, $restoreForecast): bool {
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

            $hasStatementSalary = ! $payment && Income::query()
                ->where('workspace_id', $salary->workspace_id)
                ->where('user_id', $salary->user_id)
                ->where('salary_recurring_income_id', $salary->id)
                ->where('salary_income_type', 'statement_salary')
                ->whereYear('received_at', $date->year)
                ->whereMonth('received_at', $date->month)
                ->exists();

            if ($restoreForecast && ($payment || ! $hasStatementSalary || ! $salary->is_active
                || ! $this->isEligible($salary, $paymentDate)
                || $paymentDate->toDateString() <= $date->toDateString())) {
                return false;
            }

            if (! $payment && $hasStatementSalary && ! $restoreForecast) {
                return false;
            }

            $metadata = $salary->metadata ?? [];
            $duodecimos = $salary->duodecimosOn($paymentDate);
            $workingDays = $payment?->status !== 'paid' && is_numeric($metadata['meal_allowance'] ?? null)
                ? app(MealAllowanceWorkingDays::class)->dates($salary, $paymentDate)->count()
                : null;
            $monthlyMealAllowance = $workingDays === null
                ? null
                : round(max(0, (float) $metadata['meal_allowance']) * $workingDays, 2);
            $partialMonth = $this->calculatePartialMonth($metadata, $paymentDate, $duodecimos, 0, $workingDays);

            if ($payment?->status === 'paid') {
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

            if ($payment?->is_automatic && ! $payment->meal_allowance_manual_override
                && $monthlyMealAllowance !== null && ! $partialMonth) {
                $mealDifference = round($monthlyMealAllowance - (float) $payment->meal_allowance, 2);
                $payment->meal_allowance = $monthlyMealAllowance;
                $payment->net_received = round(max(0, (float) $payment->net_received + $mealDifference), 2);
                $payment->save();
            }

            if ($payment && ! $due) {
                if ($payment->is_automatic && $partialMonth) {
                    $payment->salary_base_gross = $partialMonth['salary_gross'];
                    $payment->social_security = $partialMonth['social_security'];
                    $payment->irs = $partialMonth['irs'];
                    if (! $payment->meal_allowance_manual_override) {
                        $payment->meal_allowance = $partialMonth['meal_allowance'];
                    }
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
                    if (! $payment->meal_allowance_manual_override) {
                        $payment->meal_allowance = $partialMonth['meal_allowance'];
                    }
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
                    ? round(max(0, (float) $payment->net_received - ($partialMonth || (! $mealCard && ! $payment->meal_allowance_bank_account_id) ? 0 : (float) $payment->meal_allowance)), 2)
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
            $partialMonth = $this->calculatePartialMonth($metadata, $paymentDate, $duodecimos, $salaryServiceAdditions, $workingDays);
            $payrollMetadata = $partialMonth['metadata'] ?? $metadata;
            $payroll = $this->calculator->calculateEmployment($payrollMetadata, $duodecimos, $salaryServiceAdditions);
            $scheduledPayroll = $duodecimos !== $configuredDuodecimos
                ? $this->calculator->calculateEmployment($metadata, $duodecimos, $monthlyBonus)
                : null;
            $mealAllowance = $partialMonth['meal_allowance'] ?? $monthlyMealAllowance ?? (float) ($metadata['calculated_sa'] ?? $payroll['meal_total']);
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
                    : round($depositAmount + $salaryServiceAdditions + ($mealCard
                        ? $mealAllowance
                        : $mealAllowance - (float) ($metadata['calculated_sa'] ?? $payroll['meal_total'])), 2),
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
                    ? (float) $payment->net_received
                    : ($payment->net_received - (($mealCard || $mealBankAccountId) ? $mealAllowance : 0)))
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

    public function processAnnualAllowances(RecurringIncome $salary, ?CarbonInterface $date = null): int
    {
        $date = $date?->copy() ?? now();

        return DB::transaction(function () use ($salary, $date): int {
            $salary = RecurringIncome::withoutGlobalScopes()
                ->whereKey($salary->id)
                ->lockForUpdate()
                ->first();

            if (! $salary || ! $salary->is_active) {
                return 0;
            }

            $metadata = $salary->metadata ?? [];
            if (($metadata['contract_status'] ?? 'active') !== 'active'
                || (int) ($metadata['annual_payments'] ?? 14) !== 14) {
                return 0;
            }

            $created = 0;
            foreach ([
                'holiday_allowance' => 'holiday_allowance_payment_month_day',
                'christmas_allowance' => 'christmas_allowance_payment_month_day',
            ] as $allowanceType => $dateKey) {
                $monthDay = $metadata[$dateKey] ?? null;
                if (! is_string($monthDay)
                    || ! preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $monthDay)) {
                    continue;
                }

                [$month, $day] = array_map('intval', explode('-', $monthDay));
                $monthStart = Carbon::create((int) $date->year, $month, 1)->startOfDay();
                $paymentDate = $monthStart->copy()->day(min($day, $monthStart->daysInMonth));
                if ($paymentDate->greaterThan($date->copy()->startOfDay()) || ! $this->isEligible($salary, $paymentDate)) {
                    continue;
                }

                $year = (string) $paymentDate->year;
                if ($metadata['annual_allowance_deleted'][$year][$allowanceType] ?? false) {
                    continue;
                }
                $incomeId = $metadata['annual_allowance_records'][$year][$allowanceType] ?? null;
                $alreadyRecorded = $incomeId || Income::query()
                    ->where('workspace_id', $salary->workspace_id)
                    ->where('user_id', $salary->user_id)
                    ->where('salary_recurring_income_id', $salary->id)
                    ->where('salary_income_type', $allowanceType)
                    ->whereYear('received_at', $paymentDate->year)
                    ->exists();
                if ($alreadyRecorded) {
                    continue;
                }

                $grossAllowance = $allowanceType === 'holiday_allowance'
                    ? (float) (($metadata['holiday_allowance_same_as_salary'] ?? true)
                        ? ($metadata['salary_gross'] ?? 0)
                        : ($metadata['holiday_allowance_gross'] ?? 0))
                    : (float) (($metadata['christmas_allowance_same_as_salary'] ?? true)
                        ? ($metadata['salary_gross'] ?? 0)
                        : ($metadata['christmas_allowance_gross'] ?? 0));
                $duodecimos = $salary->duodecimosOn($paymentDate);
                $percentage = $duodecimos > 0
                    ? max(0, min(100, (int) ($metadata['duodecimos_percentage'] ?? (! empty($metadata['allowances_in_duodecimos']) ? 100 : 0))))
                    : 0;
                $accruedMonths = $this->annualAllowanceAccruedMonths($metadata, $paymentDate);
                $grossAllowance = round($grossAllowance * $accruedMonths / 12 * (100 - $percentage) / 100, 2);
                $pendingAmount = $metadata['annual_allowance_pending_amounts'][$year][$allowanceType] ?? null;
                if ($grossAllowance <= 0 && $pendingAmount === null) {
                    continue;
                }

                $basePayroll = $this->calculator->calculateEmployment($metadata, $duodecimos);
                $allowancePayroll = $this->calculator->calculateEmployment($metadata, $duodecimos, $grossAllowance);
                $netAllowance = round(max(0, $allowancePayroll['net'] - $basePayroll['net']), 2);
                if ($pendingAmount !== null) {
                    if (! is_numeric($pendingAmount) || (float) $pendingAmount <= 0) {
                        throw new \RuntimeException('O valor pendente do subsídio é inválido.');
                    }
                    $netAllowance = round((float) $pendingAmount, 2);
                }
                if ($netAllowance <= 0) {
                    continue;
                }

                $workspaceCurrency = Workspace::withoutGlobalScopes()
                    ->whereKey($salary->workspace_id)
                    ->value('currency') ?: 'EUR';
                $income = new Income([
                    'user_id' => $salary->user_id,
                    'workspace_id' => $salary->workspace_id,
                    'salary_recurring_income_id' => $salary->id,
                    'salary_income_type' => $allowanceType,
                    'bank_account_id' => $salary->bank_account_id,
                    'description' => mb_substr(
                        ($allowanceType === 'holiday_allowance' ? 'Subsídio de férias — ' : 'Subsídio de Natal — ').$salary->description,
                        0,
                        255,
                    ),
                    'amount' => $netAllowance,
                    'currency' => $workspaceCurrency,
                    'received_at' => $paymentDate->toDateString(),
                    'type' => 'Extra',
                    'source' => 'emprego',
                    'frequency' => 'pontual',
                    'notes' => sprintf(
                        'Pagamento automático estimado: %.4f meses proporcionais até %s, considerando dias úteis e feriados nacionais, sem ausências. Bruto: %s €. IRS estimado: %s €. Segurança Social estimada: %s €.',
                        $accruedMonths,
                        $paymentDate->format('d/m/Y'),
                        number_format($grossAllowance, 2, ',', ' '),
                        number_format(max(0, $allowancePayroll['irs'] - $basePayroll['irs']), 2, ',', ' '),
                        number_format(max(0, $allowancePayroll['social_security'] - $basePayroll['social_security']), 2, ',', ' '),
                    ),
                ]);
                $income->bank_balance_posted = (bool) $salary->bank_account_id;
                if ($pendingAmount !== null) {
                    $income->notes .= ' Valor líquido corrigido manualmente.';
                }
                $income->save();

                if ($income->bank_account_id) {
                    $updated = BankAccount::withoutGlobalScopes()
                        ->where('workspace_id', $salary->workspace_id)
                        ->whereKey($income->bank_account_id)
                        ->increment('balance', $netAllowance);
                    if (! $updated) {
                        throw new \RuntimeException('Não foi possível atualizar o saldo da conta associada ao subsídio.');
                    }
                }

                $metadata['annual_allowance_records'][$year][$allowanceType] = $income->id;
                unset($metadata['annual_allowance_pending_amounts'][$year][$allowanceType]);
                $salary->metadata = $metadata;
                $salary->save();
                $created++;
            }

            return $created;
        });
    }

    private function annualAllowanceAccruedMonths(array $metadata, CarbonInterface $paymentDate): float
    {
        $yearStart = $paymentDate->copy()->startOfYear()->startOfDay();
        $start = ! empty($metadata['start_date'])
            ? Carbon::parse($metadata['start_date'])->startOfDay()
            : $yearStart->copy();
        if ($start->lessThan($yearStart)) {
            $start = $yearStart->copy();
        }

        $holidays = app(PortugalPublicHolidays::class)->nationalDateKeys((int) $paymentDate->year);
        $months = 0.0;
        for ($month = $yearStart->copy(); $month->lessThanOrEqualTo($paymentDate); $month->addMonth()) {
            $totalDays = 0;
            $workedDays = 0;
            for ($day = $month->copy(); $day->month === $month->month; $day->addDay()) {
                if (! $day->isWeekday() || isset($holidays[$day->toDateString()])) {
                    continue;
                }

                $totalDays++;
                if ($day->greaterThanOrEqualTo($start) && $day->lessThanOrEqualTo($paymentDate)) {
                    $workedDays++;
                }
            }
            if ($totalDays > 0) {
                $months += $workedDays / $totalDays;
            }
        }

        return $months;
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
    private function calculatePartialMonth(array $metadata, CarbonInterface $paymentDate, float $duodecimos, float $additionalGross, ?int $workingDays = null): ?array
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
        $daysInContractMonth = $startDate->diffInDays($monthEnd->copy()->startOfDay()) + 1;
        $factor = $daysInContractMonth / $calendarDays;
        $salaryGross = round((float) ($metadata['salary_gross'] ?? 0) * $factor, 2);

        if ($workingDays === null) {
            $workingDays = 0;
            for ($day = $startDate->copy(); $day->lte($monthEnd); $day->addDay()) {
                if ($day->isWeekday()) {
                    $workingDays++;
                }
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
