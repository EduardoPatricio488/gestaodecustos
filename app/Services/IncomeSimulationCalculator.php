<?php

namespace App\Services;

use InvalidArgumentException;

class IncomeSimulationCalculator
{
    public function __construct(private readonly PortugueseNetPayCalculator $netPay)
    {
    }

    public function defaults(): array
    {
        return [
            'name' => 'Nova simulação',
            'tax_year' => 2026,
            'tax_region' => 'continente',
            'salary_input_type' => 'gross',
            'salary_gross_monthly' => 1200,
            'salary_gross_annual' => 16800,
            'salary_net_monthly' => 0,
            'annual_payments' => 14,
            'vacation_subsidy_gross' => 0,
            'christmas_subsidy_gross' => 0,
            'working_days_month' => 22,
            'working_days_year' => 220,
            'hours_day' => 8,
            'hours_week' => 40,
            'duodecimos_enabled' => false,
            'vacation_duodecimos_percent' => 100,
            'christmas_duodecimos_percent' => 100,
            'meal_daily' => 10.46,
            'meal_days_month' => 22,
            'meal_days_year' => 220,
            'meal_payment' => 'card',
            'meal_include' => true,
            'increase_percent' => 0,
            'bonus_percent' => 0,
            'other_monthly_income' => 0,
            'social_security_enabled' => true,
            'social_security_mode' => 'percent',
            'social_security_value' => 11,
            'irs_enabled' => false,
            'irs_mode' => 'percent',
            'irs_value' => 0,
            'irs_automatic' => false,
            'civil_status' => 'solteiro',
            'dependents' => 0,
            'is_disabled' => false,
            'irs_jovem' => false,
            'irs_jovem_year' => 1,
            'other_withholding_mode' => 'amount',
            'other_withholding_value' => 0,
            'other_deductions_mode' => 'amount',
            'other_deductions_value' => 0,
        ];
    }

    public function calculate(array $raw): array
    {
        $input = array_replace($this->defaults(), $raw);
        $this->validate($input);

        $payments = (int) $input['annual_payments'];
        $daysMonth = (int) $input['working_days_month'];
        $daysYear = (int) $input['working_days_year'];
        $hoursDay = (float) $input['hours_day'];
        $hoursWeek = (float) $input['hours_week'];

        $baseGross = $input['salary_input_type'] === 'net'
            ? $this->grossFromNet((float) $input['salary_net_monthly'], $input)
            : (float) $input['salary_gross_monthly'];

        if ($input['salary_input_type'] === 'gross' && (float) $input['salary_gross_annual'] > 0 && (float) $input['salary_gross_monthly'] <= 0) {
            $annualInput = (float) $input['salary_gross_annual'];
            if ($payments === 14) {
                $vacationInput = (float) $input['vacation_subsidy_gross'];
                $christmasInput = (float) $input['christmas_subsidy_gross'];
                if ($vacationInput > 0 && $christmasInput > 0) {
                    $baseGross = ($annualInput - $vacationInput - $christmasInput) / 12;
                } elseif ($vacationInput > 0 || $christmasInput > 0) {
                    $baseGross = ($annualInput - max($vacationInput, $christmasInput)) / 13;
                } else {
                    $baseGross = $annualInput / 14;
                }
            } else {
                $baseGross = $annualInput / 12;
            }

            if ($baseGross < 0) {
                throw new InvalidArgumentException('O salário anual é inferior à soma dos subsídios configurados.');
            }
        }

        $baseGross = $this->money($baseGross);
        $increase = (float) $input['increase_percent'];
        $adjustedBase = $this->money($baseGross * (1 + ($increase / 100)));
        $bonus = $this->money($adjustedBase * ((float) $input['bonus_percent'] / 100));
        $otherIncome = $this->money((float) $input['other_monthly_income']);
        $vacationPercent = (float) $input['vacation_duodecimos_percent'];
        $christmasPercent = (float) $input['christmas_duodecimos_percent'];
        $vacationSubsidyGross = (float) $input['vacation_subsidy_gross'] > 0
            ? $this->money((float) $input['vacation_subsidy_gross'])
            : $adjustedBase;
        $christmasSubsidyGross = (float) $input['christmas_subsidy_gross'] > 0
            ? $this->money((float) $input['christmas_subsidy_gross'])
            : $adjustedBase;
        $vacationDuodecimosMonthly = $input['duodecimos_enabled'] && $payments === 14
            ? $this->money($vacationSubsidyGross * $vacationPercent / 1200)
            : 0.0;
        $christmasDuodecimosMonthly = $input['duodecimos_enabled'] && $payments === 14
            ? $this->money($christmasSubsidyGross * $christmasPercent / 1200)
            : 0.0;
        $monthlyDuodecimos = $this->money($vacationDuodecimosMonthly + $christmasDuodecimosMonthly);

        $regularGross = $this->money($adjustedBase + $monthlyDuodecimos + $bonus + $otherIncome);
        $separateVacationSubsidy = $payments === 14
            ? $this->money($vacationSubsidyGross * (1 - ($input['duodecimos_enabled'] ? $vacationPercent : 0) / 100))
            : 0.0;
        $separateChristmasSubsidy = $payments === 14
            ? $this->money($christmasSubsidyGross * (1 - ($input['duodecimos_enabled'] ? $christmasPercent : 0) / 100))
            : 0.0;
        $annualBaseGross = $payments === 14
            ? $this->money(($adjustedBase * 12) + $vacationSubsidyGross + $christmasSubsidyGross)
            : $this->money($adjustedBase * 12);
        // O valor anual base mantém-se igual com ou sem duodécimos: muda apenas a distribuição mensal.
        $annualGross = $this->money($annualBaseGross + ($bonus + $otherIncome) * 12);
        $annualDuodecimos = $input['duodecimos_enabled'] && $payments === 14
            ? $this->money(($vacationSubsidyGross * $vacationPercent / 100) + ($christmasSubsidyGross * $christmasPercent / 100))
            : 0.0;

        $mealMonthly = $input['meal_include'] ? $this->money((float) $input['meal_daily'] * (int) $input['meal_days_month']) : 0.0;
        $mealAnnual = $input['meal_include'] ? $this->money((float) $input['meal_daily'] * (int) $input['meal_days_year']) : 0.0;
        $workDaysPerWeek = $hoursDay > 0 ? $hoursWeek / $hoursDay : 0;
        $workWeeksYear = $workDaysPerWeek > 0 ? $daysYear / $workDaysPerWeek : 0;
        $hoursYear = $daysYear * $hoursDay;
        $mealWeekly = $input['meal_include'] && $workWeeksYear > 0
            ? $this->money((float) $input['meal_daily'] * ((int) $input['meal_days_year'] / $workWeeksYear))
            : 0.0;

        $taxYearSupported = (int) $input['tax_year'] === 2026 && $input['tax_region'] === 'continente';
        // Só classificamos a alimentação como isenta/tributável quando o limite legal da região e ano está configurado.
        $mealExemptionKnown = $taxYearSupported;
        $automaticTaxRequested = (bool) $input['irs_automatic'];
        $automaticTaxAvailable = $taxYearSupported && $automaticTaxRequested;
        $mealPayment = $input['meal_payment'] === 'cash' ? 'numerario' : 'cartao';

        $taxableMeal = 0.0;
        $mealExempt = $mealExemptionKnown ? $mealMonthly : 0.0;
        if ($input['meal_include'] && $taxYearSupported) {
            $dailyLimit = $mealPayment === 'numerario'
                ? PortugueseNetPayCalculator::MEAL_EXEMPT_CASH
                : PortugueseNetPayCalculator::MEAL_EXEMPT_CARD;
            $taxableMeal = $this->money(max(0, (float) $input['meal_daily'] - $dailyLimit) * (int) $input['meal_days_month']);
            $mealExempt = $this->money($mealMonthly - $taxableMeal);
        }
        $ssMonthly = 0.0;
        $irsMonthly = 0.0;
        $irsLabel = 'Não calculado';
        $taxTable = null;
        $irsJovemSavings = 0.0;

        if ($automaticTaxAvailable && (bool) $input['irs_enabled']) {
            $tax = $this->netPay->calculate(
                gross: $regularGross,
                civilStatus: $input['civil_status'],
                dependents: (int) $input['dependents'],
                isDisabled: (bool) $input['is_disabled'],
                mealPerDay: $input['meal_include'] ? (float) $input['meal_daily'] : 0,
                workingDays: $input['meal_include'] ? (int) $input['meal_days_month'] : 0,
                mealPayment: $mealPayment,
                irsJovem: (bool) $input['irs_jovem'],
                irsJovemYear: (int) $input['irs_jovem_year'],
            );
            $ssMonthly = (bool) $input['social_security_enabled']
                ? ($input['social_security_mode'] === 'percent'
                    ? $this->money(($regularGross + $taxableMeal) * ((float) $input['social_security_value'] / 100))
                    : $this->money((float) $input['social_security_value']))
                : 0.0;
            $irsMonthly = (float) $tax['irs'];
            $taxableMeal = (float) $tax['meal_taxable'];
            $mealExempt = (float) $tax['meal_exempt'];
            $irsLabel = 'Estimativa automática · tabelas 2026';
            $taxTable = $tax['table'];
            $irsJovemSavings = (float) $tax['irs_jovem_estimated_savings'];
        } else {
            if ($input['social_security_enabled']) {
                $ssBase = $regularGross + $taxableMeal;
                $ssMonthly = $input['social_security_mode'] === 'percent'
                    ? $this->money($ssBase * ((float) $input['social_security_value'] / 100))
                    : $this->money((float) $input['social_security_value']);
            }

            if ($input['irs_enabled']) {
                if ($automaticTaxRequested && ! $taxYearSupported) {
                    // Não substituímos silenciosamente uma tabela fiscal em falta por uma taxa manual (ou 0%).
                    $irsMonthly = 0.0;
                    $irsLabel = 'Não calculado · tabela não disponível';
                } else {
                    $irsMonthly = $input['irs_mode'] === 'percent'
                        ? $this->money(($regularGross + $taxableMeal) * ((float) $input['irs_value'] / 100))
                        : $this->money((float) $input['irs_value']);
                    $irsLabel = 'Estimativa manual';
                }
            }
        }

        $otherWithholding = $this->configuredAmount($regularGross, $input['other_withholding_mode'], (float) $input['other_withholding_value']);
        $otherDeductions = $this->configuredAmount($regularGross, $input['other_deductions_mode'], (float) $input['other_deductions_value']);

        $taxableMealAnnual = 0.0;
        if ($input['meal_include'] && $mealExemptionKnown) {
            $dailyLimit = $mealPayment === 'numerario'
                ? PortugueseNetPayCalculator::MEAL_EXEMPT_CASH
                : PortugueseNetPayCalculator::MEAL_EXEMPT_CARD;
            $taxableMealAnnual = $this->money(max(0, (float) $input['meal_daily'] - $dailyLimit) * (int) $input['meal_days_year']);
        }
        $mealTaxableAnnualAdjustment = $this->money($taxableMealAnnual - ($taxableMeal * 12));
        $ssMealAdjustment = $input['social_security_enabled'] && $input['social_security_mode'] === 'percent'
            ? $this->money($mealTaxableAnnualAdjustment * ((float) $input['social_security_value'] / 100))
            : 0.0;
        $irsMealRate = 0.0;
        if ($input['irs_enabled'] && $automaticTaxAvailable && $regularGross + $taxableMeal > 0) {
            $irsMealRate = $irsMonthly / ($regularGross + $taxableMeal);
        } elseif ($input['irs_enabled'] && ! $automaticTaxRequested && $input['irs_mode'] === 'percent') {
            $irsMealRate = (float) $input['irs_value'] / 100;
        }
        $irsMealAdjustment = $this->money($mealTaxableAnnualAdjustment * $irsMealRate);
        $monthlyNetSalary = max(0, $this->money($regularGross - $ssMonthly - $irsMonthly - $otherWithholding - $otherDeductions));
        $monthlyNetTotal = $this->money($monthlyNetSalary + $mealMonthly);

        $separateSubsidies = $this->money($separateVacationSubsidy + $separateChristmasSubsidy);
        $deductionRate = $regularGross > 0
            ? min(1, ($ssMonthly + $irsMonthly + $otherWithholding + $otherDeductions) / $regularGross)
            : 0;

        $separateSubsidiesNet = 0.0;
        $separateSubsidiesSs = 0.0;
        $separateSubsidiesIrs = 0.0;
        $separateSubsidiesOther = 0.0;

        foreach ([$separateVacationSubsidy, $separateChristmasSubsidy] as $subsidyGross) {
            if ($subsidyGross <= 0) {
                continue;
            }

            $subsidySs = 0.0;
            if ($input['social_security_enabled']) {
                $subsidySs = $input['social_security_mode'] === 'percent'
                    ? $this->money($subsidyGross * ((float) $input['social_security_value'] / 100))
                    : $this->money((float) $input['social_security_value']);
            }

            $subsidyIrs = 0.0;
            if ($input['irs_enabled']) {
                if ($automaticTaxRequested && ! $taxYearSupported) {
                    $subsidyIrs = 0.0;
                } elseif ($automaticTaxAvailable) {
                    $subsidyTax = $this->netPay->calculate(
                        gross: $subsidyGross,
                        civilStatus: $input['civil_status'],
                        dependents: (int) $input['dependents'],
                        isDisabled: (bool) $input['is_disabled'],
                        mealPerDay: 0,
                        workingDays: 0,
                        mealPayment: $mealPayment,
                        irsJovem: (bool) $input['irs_jovem'],
                        irsJovemYear: (int) $input['irs_jovem_year'],
                    );
                    $subsidyIrs = (float) $subsidyTax['irs'];
                } else {
                    $subsidyIrs = $input['irs_mode'] === 'percent'
                        ? $this->money($subsidyGross * ((float) $input['irs_value'] / 100))
                        : $this->money((float) $input['irs_value']);
                }
            }

            $subsidyOther = $this->configuredAmount($subsidyGross, $input['other_withholding_mode'], (float) $input['other_withholding_value'])
                + $this->configuredAmount($subsidyGross, $input['other_deductions_mode'], (float) $input['other_deductions_value']);

            $separateSubsidiesSs += $subsidySs;
            $separateSubsidiesIrs += $subsidyIrs;
            $separateSubsidiesOther += $subsidyOther;
            $separateSubsidiesNet += max(0, $this->money($subsidyGross - $subsidySs - $subsidyIrs - $subsidyOther));
        }

        $separateSubsidiesNet = $this->money($separateSubsidiesNet);
        $annualSs = $this->money(($ssMonthly * 12) + $separateSubsidiesSs + $ssMealAdjustment);
        $annualIrs = $this->money(($irsMonthly * 12) + $separateSubsidiesIrs + $irsMealAdjustment);
        $annualOtherDeductions = $this->money((($otherWithholding + $otherDeductions) * 12) + $separateSubsidiesOther);
        $duodecimosRoundingAdjustment = $annualDuodecimos - ($monthlyDuodecimos * 12);
        $annualNetSalary = max(0, $this->money(($monthlyNetSalary * 12) + $separateSubsidiesNet + ($duodecimosRoundingAdjustment * (1 - $deductionRate)) - $ssMealAdjustment - $irsMealAdjustment));
        $annualNetTotal = $this->money($annualNetSalary + $mealAnnual);

        // Os valores regulares por hora/dia/semana partem do pagamento mensal e dos dias úteis definidos.
        $hoursMonth = $daysMonth * $hoursDay;
        $salaryDaily = $daysMonth > 0 ? $this->money($regularGross / $daysMonth) : 0.0;
        $salaryHourly = $hoursMonth > 0 ? $this->money($regularGross / $hoursMonth) : 0.0;
        $salaryWeekly = $hoursMonth > 0 ? $this->money(($regularGross / $hoursMonth) * $hoursWeek) : 0.0;
        $netDaily = $daysMonth > 0 ? $this->money($monthlyNetSalary / $daysMonth) : 0.0;
        $netHourly = $hoursMonth > 0 ? $this->money($monthlyNetSalary / $hoursMonth) : 0.0;
        $netWeekly = $hoursMonth > 0 ? $this->money(($monthlyNetSalary / $hoursMonth) * $hoursWeek) : 0.0;
        $annualizedDailyGross = $daysYear > 0 ? $this->money($annualGross / $daysYear) : 0.0;
        $annualizedHourlyGross = $hoursYear > 0 ? $this->money($annualGross / $hoursYear) : 0.0;
        $annualizedWeeklyGross = $workWeeksYear > 0 ? $this->money($annualGross / $workWeeksYear) : 0.0;
        $annualizedDailyNet = $daysYear > 0 ? $this->money($annualNetSalary / $daysYear) : 0.0;
        $annualizedHourlyNet = $hoursYear > 0 ? $this->money($annualNetSalary / $hoursYear) : 0.0;
        $annualizedWeeklyNet = $workWeeksYear > 0 ? $this->money($annualNetSalary / $workWeeksYear) : 0.0;
        $mealDaily = $input['meal_include'] && (int) $input['meal_days_year'] > 0
            ? $this->money((float) $input['meal_daily'])
            : 0.0;
        $dailyTotal = $this->money($netDaily + $mealDaily);
        $weeklyTotal = $this->money($netWeekly + $mealWeekly);
        $annualSubsidies = $this->money($annualDuodecimos + $separateSubsidies);
        $hourlyAdditional = $hoursMonth > 0
            ? $this->money(($monthlyDuodecimos + $bonus + $otherIncome) / $hoursMonth)
            : 0.0;
        $annualizedHourlyAdditional = $hoursYear > 0
            ? $this->money(($annualSubsidies + (($bonus + $otherIncome) * 12)) / $hoursYear)
            : 0.0;
        $annualNetSubsidies = $this->money(($annualDuodecimos * (1 - $deductionRate)) + $separateSubsidiesNet);

        $scenarios = [
            'base' => $this->scenarioSummary($baseGross, $adjustedBase, $regularGross, $monthlyNetSalary, $mealMonthly, $annualGross, $annualNetTotal),
            'adjusted' => $this->scenarioSummary($baseGross, $adjustedBase, $regularGross, $monthlyNetSalary, $mealMonthly, $annualGross, $annualNetTotal),
        ];

        return [
            'input' => $input,
            'base_gross' => $baseGross,
            'adjusted_base_gross' => $adjustedBase,
            'regular_gross' => $regularGross,
            'monthly_duodecimos' => $monthlyDuodecimos,
            'vacation_subsidy_gross' => $payments === 14 ? $vacationSubsidyGross : 0.0,
            'christmas_subsidy_gross' => $payments === 14 ? $christmasSubsidyGross : 0.0,
            'vacation_duodecimos_monthly' => $vacationDuodecimosMonthly,
            'christmas_duodecimos_monthly' => $christmasDuodecimosMonthly,
            'separate_vacation_subsidy' => $separateVacationSubsidy,
            'separate_christmas_subsidy' => $separateChristmasSubsidy,
            'annual_duodecimos' => $annualDuodecimos,
            'annual_subsidies' => $annualSubsidies,
            'separate_subsidies' => $separateSubsidies,
            'bonus_monthly' => $bonus,
            'other_income_monthly' => $otherIncome,
            'annual_bonus' => $this->money($bonus * 12),
            'annual_other_income' => $this->money($otherIncome * 12),
            'meal_daily' => $mealDaily,
            'meal_weekly' => $mealWeekly,
            'meal_monthly' => $mealMonthly,
            'meal_annual' => $mealAnnual,
            'meal_exempt_monthly' => $mealExempt,
            'meal_taxable_monthly' => $taxableMeal,
            'meal_taxable_annual' => $taxableMealAnnual,
            'meal_exemption_known' => $mealExemptionKnown,
            'social_security_monthly' => $ssMonthly,
            'irs_monthly' => $irsMonthly,
            'irs_label' => $irsLabel,
            'irs_table' => $taxTable,
            'irs_jovem_savings' => $irsJovemSavings,
            'other_withholding_monthly' => $otherWithholding,
            'other_deductions_monthly' => $otherDeductions,
            'monthly_net_salary' => $monthlyNetSalary,
            'monthly_net_total' => $monthlyNetTotal,
            'annual_gross' => $annualGross,
            'annual_net_salary' => $annualNetSalary,
            'annual_net_total' => $annualNetTotal,
            'annual_ss' => $annualSs,
            'annual_irs' => $annualIrs,
            'annual_other_deductions' => $annualOtherDeductions,
            'annual_meal' => $mealAnnual,
            'annual_subsidies_net_estimate' => $annualNetSubsidies,
            'hourly_gross' => $salaryHourly,
            'hourly_net' => $netHourly,
            'hourly_additional' => $hourlyAdditional,
            'annualized_hourly_gross' => $annualizedHourlyGross,
            'annualized_hourly_net' => $annualizedHourlyNet,
            'annualized_hourly_additional' => $annualizedHourlyAdditional,
            'daily_gross' => $salaryDaily,
            'daily_net' => $netDaily,
            'daily_total' => $dailyTotal,
            'annualized_daily_gross' => $annualizedDailyGross,
            'annualized_daily_net' => $annualizedDailyNet,
            'weekly_gross' => $salaryWeekly,
            'weekly_net' => $netWeekly,
            'weekly_total' => $weeklyTotal,
            'annualized_weekly_gross' => $annualizedWeeklyGross,
            'annualized_weekly_net' => $annualizedWeeklyNet,
            'monthly_gross' => $regularGross,
            'monthly_total' => $this->money($regularGross + $mealMonthly),
            'annual_total' => $this->money($annualGross + $mealAnnual),
            'hours_month' => $hoursMonth,
            'work_days_week' => $workDaysPerWeek,
            'work_weeks_year' => $workWeeksYear,
            'hours_year' => $hoursYear,
            'tax_year_supported' => $taxYearSupported,
            'tax_estimate' => $automaticTaxAvailable || (bool) $input['irs_enabled'] || (bool) $input['social_security_enabled'],
            'scenarios' => $scenarios,
        ];
    }

    private function grossFromNet(float $net, array $input): float
    {
        if ($net <= 0) {
            return 0;
        }

        $payments = max(1, (int) $input['annual_payments']);
        $vacationGrossForNet = (float) $input['vacation_subsidy_gross'] > 0 ? (float) $input['vacation_subsidy_gross'] : null;
        $christmasGrossForNet = (float) $input['christmas_subsidy_gross'] > 0 ? (float) $input['christmas_subsidy_gross'] : null;
        $increaseFactor = 1 + ((float) $input['increase_percent'] / 100);
        $mealPayment = $input['meal_payment'] === 'cash' ? 'numerario' : 'cartao';
        $taxYearSupported = (int) $input['tax_year'] === 2026 && ($input['tax_region'] ?? 'continente') === 'continente';
        $automaticTaxAvailable = $taxYearSupported && ! empty($input['irs_automatic']);
        $mealTaxable = 0.0;

        if (! empty($input['meal_include']) && $taxYearSupported) {
            $dailyLimit = $mealPayment === 'numerario'
                ? PortugueseNetPayCalculator::MEAL_EXEMPT_CASH
                : PortugueseNetPayCalculator::MEAL_EXEMPT_CARD;
            $mealTaxable = max(0, (float) $input['meal_daily'] - $dailyLimit) * (int) $input['meal_days_month'];
        }

        $low = 0.0;
        $high = max(1000, $net * 4);

        for ($i = 0; $i < 52; $i++) {
            $base = ($low + $high) / 2;
            $adjusted = $base * $increaseFactor;
            $vacationGross = $vacationGrossForNet ?? $adjusted;
            $christmasGross = $christmasGrossForNet ?? $adjusted;
            $duodecimos = ! empty($input['duodecimos_enabled']) && $payments === 14
                ? ($vacationGross * (float) $input['vacation_duodecimos_percent'] / 1200)
                    + ($christmasGross * (float) $input['christmas_duodecimos_percent'] / 1200)
                : 0.0;
            $bonus = $adjusted * ((float) $input['bonus_percent'] / 100);
            $regularGross = $adjusted + $duodecimos + $bonus + (float) $input['other_monthly_income'];

            $ssBase = $regularGross + $mealTaxable;
            $ss = ! empty($input['social_security_enabled'])
                ? ($input['social_security_mode'] === 'percent'
                    ? $ssBase * ((float) $input['social_security_value'] / 100)
                    : (float) $input['social_security_value'])
                : 0.0;

            if (! empty($input['irs_enabled']) && ! empty($input['irs_automatic']) && ! $taxYearSupported) {
                $irs = 0.0;
            } elseif (! empty($input['irs_enabled']) && $automaticTaxAvailable) {
                $tax = $this->netPay->calculate(
                    gross: $regularGross,
                    civilStatus: $input['civil_status'],
                    dependents: (int) $input['dependents'],
                    isDisabled: (bool) $input['is_disabled'],
                    mealPerDay: ! empty($input['meal_include']) ? (float) $input['meal_daily'] : 0,
                    workingDays: ! empty($input['meal_include']) ? (int) $input['meal_days_month'] : 0,
                    mealPayment: $mealPayment,
                    irsJovem: (bool) $input['irs_jovem'],
                    irsJovemYear: (int) $input['irs_jovem_year'],
                );
                $irs = (float) $tax['irs'];
            } elseif (! empty($input['irs_enabled'])) {
                $irs = $input['irs_mode'] === 'percent'
                    ? ($regularGross + $mealTaxable) * ((float) $input['irs_value'] / 100)
                    : (float) $input['irs_value'];
            } else {
                $irs = 0.0;
            }

            $other = $this->configuredAmount($regularGross, $input['other_withholding_mode'], (float) $input['other_withholding_value'])
                + $this->configuredAmount($regularGross, $input['other_deductions_mode'], (float) $input['other_deductions_value']);
            $estimatedNet = $regularGross - $ss - $irs - $other;

            if ($estimatedNet < $net) {
                $low = $base;
            } else {
                $high = $base;
            }
        }

        return $this->money(($low + $high) / 2);
    }

    private function configuredAmount(float $base, string $mode, float $value): float
    {
        return $this->money($mode === 'percent' ? $base * ($value / 100) : $value);
    }

    private function validate(array $input): void
    {
        if (! in_array((int) $input['annual_payments'], [12, 14], true)) {
            throw new InvalidArgumentException('O número de pagamentos anuais tem de ser 12 ou 14.');
        }

        foreach (['salary_gross_monthly', 'salary_gross_annual', 'salary_net_monthly', 'vacation_subsidy_gross', 'christmas_subsidy_gross', 'meal_daily', 'bonus_percent', 'other_monthly_income', 'social_security_value', 'irs_value', 'other_withholding_value', 'other_deductions_value', 'vacation_duodecimos_percent', 'christmas_duodecimos_percent'] as $field) {
            if (! is_numeric($input[$field]) || (float) $input[$field] < 0 || (float) $input[$field] > 100000000) {
                throw new InvalidArgumentException('Um dos valores introduzidos está fora do intervalo permitido.');
            }
        }

        if (! is_numeric($input['increase_percent']) || (float) $input['increase_percent'] < -100 || (float) $input['increase_percent'] > 500) {
            throw new InvalidArgumentException('A percentagem de aumento ou redução deve estar entre -100% e 500%.');
        }

        if ((float) $input['vacation_duodecimos_percent'] > 100 || (float) $input['christmas_duodecimos_percent'] > 100) {
            throw new InvalidArgumentException('Cada subsídio pode ser distribuído entre 0% e 100% em duodécimos.');
        }

        if ((int) $input['meal_days_month'] < 0 || (int) $input['meal_days_month'] > 31
            || (int) $input['meal_days_year'] < 0 || (int) $input['meal_days_year'] > 366) {
            throw new InvalidArgumentException('Os dias de subsídio de alimentação são inválidos.');
        }

        if (! in_array($input['salary_input_type'], ['gross', 'net'], true)
            || ! in_array($input['meal_payment'], ['card', 'cash'], true)
            || ! in_array($input['social_security_mode'], ['percent', 'amount'], true)
            || ! in_array($input['irs_mode'], ['percent', 'amount'], true)
            || ! in_array($input['other_withholding_mode'], ['percent', 'amount'], true)
            || ! in_array($input['other_deductions_mode'], ['percent', 'amount'], true)) {
            throw new InvalidArgumentException('Uma das opções selecionadas é inválida.');
        }

        if (! in_array((int) $input['tax_year'], [2025, 2026, 2027], true)
            || ! in_array($input['tax_region'], ['continente', 'madeira', 'acores'], true)
            || ! in_array($input['civil_status'], ['solteiro', 'casado_1', 'casado_2'], true)
            || (int) $input['dependents'] < 0 || (int) $input['dependents'] > 20
            || (int) $input['irs_jovem_year'] < 1 || (int) $input['irs_jovem_year'] > 10) {
            throw new InvalidArgumentException('Os parâmetros fiscais selecionados são inválidos.');
        }

        if ((int) $input['working_days_month'] < 1 || (int) $input['working_days_month'] > 31
            || (int) $input['working_days_year'] < 1 || (int) $input['working_days_year'] > 366
            || (float) $input['hours_day'] <= 0 || (float) $input['hours_day'] > 24
            || (float) $input['hours_week'] <= 0 || (float) $input['hours_week'] > 168
            || ((float) $input['hours_week'] / max(0.01, (float) $input['hours_day'])) < 1
            || ((float) $input['hours_week'] / max(0.01, (float) $input['hours_day'])) > 7) {
            throw new InvalidArgumentException('Os dias e as horas de trabalho têm valores inválidos.');
        }
    }

    private function scenarioSummary(float $base, float $adjusted, float $gross, float $net, float $meal, float $annualGross, float $annualNet): array
    {
        return [
            'base' => $this->money($base),
            'adjusted' => $this->money($adjusted),
            'monthly_gross' => $this->money($gross),
            'monthly_net' => $this->money($net + $meal),
            'annual_gross' => $this->money($annualGross),
            'annual_net' => $this->money($annualNet),
        ];
    }

    private function money(float $value): float
    {
        return round($value, 2, PHP_ROUND_HALF_UP);
    }
}
