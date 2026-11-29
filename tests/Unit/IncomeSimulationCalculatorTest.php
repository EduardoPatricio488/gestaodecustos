<?php

use App\Services\IncomeSimulationCalculator;
use App\Services\PortugueseNetPayCalculator;

beforeEach(function () {
    $this->calculator = new IncomeSimulationCalculator(new PortugueseNetPayCalculator);
});

it('does not assume IRS withholding or IRS Jovem eligibility in a new simulation', function () {
    $defaults = $this->calculator->defaults();

    expect($defaults['irs_enabled'])->toBeFalse()
        ->and($defaults['irs_automatic'])->toBeFalse()
        ->and($defaults['irs_jovem'])->toBeFalse();
});

it('calculates the 1200 euro salary with full duodecimos and meal allowance', function () {
    $input = array_replace($this->calculator->defaults(), [
        'salary_gross_monthly' => 1200,
        'salary_gross_annual' => 16800,
        'annual_payments' => 14,
        'duodecimos_enabled' => true,
        'vacation_duodecimos_percent' => 100,
        'christmas_duodecimos_percent' => 100,
        'meal_daily' => 10.46,
        'meal_days_month' => 22,
        'meal_days_year' => 220,
        'meal_payment' => 'card',
        'irs_enabled' => true,
        'irs_automatic' => true,
        'irs_jovem' => true,
        'irs_jovem_year' => 1,
    ]);

    $result = $this->calculator->calculate($input);

    expect($result['monthly_gross'])->toBe(1400.00)
        ->and($result['monthly_duodecimos'])->toBe(200.00)
        ->and($result['annual_gross'])->toBe(16800.00)
        ->and($result['meal_monthly'])->toBe(230.12)
        ->and($result['meal_annual'])->toBe(2301.20)
        ->and($result['irs_monthly'])->toBe(0.00)
        ->and($result['social_security_monthly'])->toBe(154.01)
        ->and($result['monthly_net_total'])->toBe(1476.11);
});

it('keeps the annual gross unchanged when subsidies move into full duodecimos', function () {
    $calculator = $this->calculator;
    $base = array_replace($calculator->defaults(), [
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]);

    $separate = $calculator->calculate($base);
    $monthly = $calculator->calculate(array_replace($base, ['duodecimos_enabled' => true]));

    expect($separate['annual_gross'])->toBe(16800.00)
        ->and($monthly['annual_gross'])->toBe(16800.00)
        ->and($separate['separate_subsidies'])->toBe(2400.00)
        ->and($monthly['monthly_duodecimos'])->toBe(200.00)
        ->and($monthly['separate_subsidies'])->toBe(0.00);
});

it('converts an annual gross amount into a monthly base with custom subsidies', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'salary_gross_monthly' => 0,
        'salary_gross_annual' => 16900,
        'vacation_subsidy_gross' => 1000,
        'christmas_subsidy_gross' => 1500,
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]));

    expect($result['base_gross'])->toBe(1200.00)
        ->and($result['annual_gross'])->toBe(16900.00);
});

it('supports partial duodecimos and leaves the remaining subsidy separate', function () {
    $input = array_replace($this->calculator->defaults(), [
        'duodecimos_enabled' => true,
        'vacation_duodecimos_percent' => 50,
        'christmas_duodecimos_percent' => 100,
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]);

    $result = $this->calculator->calculate($input);

    expect($result['monthly_duodecimos'])->toBe(150.00)
        ->and($result['annual_duodecimos'])->toBe(1800.00)
        ->and($result['separate_subsidies'])->toBe(600.00)
        ->and($result['annual_subsidies'])->toBe(2400.00)
        ->and($result['annual_gross'])->toBe(16800.00);
});

it('uses independent gross amounts for holiday and Christmas subsidies', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'vacation_subsidy_gross' => 1000,
        'christmas_subsidy_gross' => 1500,
        'duodecimos_enabled' => true,
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]));

    expect($result['annual_gross'])->toBe(16900.00)
        ->and($result['vacation_subsidy_gross'])->toBe(1000.00)
        ->and($result['christmas_subsidy_gross'])->toBe(1500.00)
        ->and($result['monthly_duodecimos'])->toBe(208.33)
        ->and($result['annual_subsidies'])->toBe(2500.00);
});

it('allows negative percentage changes for salary reductions', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'increase_percent' => -10,
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]));

    expect($result['adjusted_base_gross'])->toBe(1080.00);
});

it('converts a known net salary back to gross including duodecimos', function () {
    $base = array_replace($this->calculator->defaults(), [
        'duodecimos_enabled' => true,
        'irs_enabled' => true,
        'irs_automatic' => true,
        'irs_jovem' => true,
    ]);
    $grossResult = $this->calculator->calculate($base);
    $netInput = array_replace($base, [
        'salary_input_type' => 'net',
        'salary_net_monthly' => $grossResult['monthly_net_salary'],
    ]);

    $netResult = $this->calculator->calculate($netInput);

    expect($netResult['monthly_gross'])->toBe($grossResult['monthly_gross'])
        ->and($netResult['monthly_net_salary'])->toBe($grossResult['monthly_net_salary']);
});

it('calculates hourly, daily and weekly values from configured work hours and work days', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'duodecimos_enabled' => true,
        'irs_enabled' => false,
        'irs_automatic' => false,
        'irs_jovem' => false,
    ]));

    expect($result['hourly_gross'])->toBe(7.95)
        ->and($result['daily_gross'])->toBe(63.64)
        ->and($result['weekly_gross'])->toBe(318.18)
        ->and($result['annualized_hourly_gross'])->toBe(9.55)
        ->and($result['annualized_daily_gross'])->toBe(76.36)
        ->and($result['annualized_weekly_gross'])->toBe(381.82)
        ->and($result['meal_weekly'])->toBe(52.30);
});

it('does not apply continental IRS tables to island tax regions', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'tax_region' => 'madeira',
        'irs_enabled' => true,
        'irs_automatic' => true,
        'irs_value' => 0,
    ]));

    expect($result['tax_year_supported'])->toBeFalse()
        ->and($result['meal_exemption_known'])->toBeFalse()
        ->and($result['meal_exempt_monthly'])->toBe(0.00)
        ->and($result['irs_monthly'])->toBe(0.00)
        ->and($result['irs_label'])->toBe('Não calculado · tabela não disponível');
});

it('does not apply automatic IRS tables to a year without configured tables', function () {
    $result = $this->calculator->calculate(array_replace($this->calculator->defaults(), [
        'tax_year' => 2027,
        'irs_enabled' => true,
        'irs_automatic' => true,
        'irs_value' => 0,
    ]));

    expect($result['tax_year_supported'])->toBeFalse()
        ->and($result['irs_monthly'])->toBe(0.00)
        ->and($result['irs_label'])->toBe('Não calculado · tabela não disponível');
});
