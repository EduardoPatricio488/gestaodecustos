<?php

use App\Livewire\IncomeHub;
use App\Livewire\Incomes;
use App\Livewire\Dashboard;
use App\Livewire\MovementsHub;
use App\Livewire\PersonalCalendar;
use App\Models\BankAccount;
use App\Models\CalendarVacation;
use App\Models\DailyMealAllowance;
use App\Models\Expense;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Income;
use App\Models\IncomeSimulation;
use App\Models\RecurringIncome;
use App\Models\SalaryDocument;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PortugueseNetPayCalculator;
use App\Services\MealAllowanceWorkingDays;
use App\Services\SalaryPaymentAutomationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('contract scanner suggests explicit days off and saves only confirmed suggestions', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    Storage::fake('local');
    config(['services.openrouter.api_key' => 'fake-test-key']);
    Http::fake(['openrouter.ai/*' => Http::response([
        'choices' => [['message' => ['content' => json_encode([
            'company' => 'Empresa Teste', 'salary_gross' => 1200, 'meal_allowance' => 10, 'start_date' => '2026-11-01',
            'company_days_off' => [
                ['date' => '12-24', 'excerpt' => 'Folga no dia 24 de dezembro'],
                ['date' => '2026-12-31', 'excerpt' => 'Folga em 31 de dezembro de 2026'],
                ['date' => '02-30', 'excerpt' => 'Data inválida'],
                ['date' => '12-23', 'excerpt' => ''],
            ],
        ])]]],
    ])]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $hub = Livewire::test(IncomeHub::class)
        ->call('newEmployment', false)
        ->set('contractScanPhoto', UploadedFile::fake()->image('contrato.jpg'))
        ->call('scanEmploymentContract')
        ->call('saveEmployment', false)
        ->assertSet('showContractScanReview', true)
        ->assertSee('Rever análise do contrato')
        ->assertSee('Folgas sugeridas pela IA')
        ->assertSee('Sub. alimentação diário')
        ->assertSee('Folga no dia 24 de dezembro')
        ->assertDontSee('Data inválida');
    expect(CalendarVacation::count())->toBe(0);

    $hub->call('cancelContractScanReview')
        ->assertSet('showContractScanReview', false)
        ->call('saveEmployment', false)
        ->set('contractScanSelectedDays', ['0'])
        ->call('confirmContractScanReview')
        ->assertHasNoErrors();
    $salary = RecurringIncome::where('source', 'emprego')->whereNull('metadata->income_type')->firstOrFail();
    $period = CalendarVacation::firstOrFail();
    expect(CalendarVacation::count())->toBe(1)
        ->and($period->repeats_annually)->toBeTrue()
        ->and($period->recurring_income_id)->toBe($salary->id)
        ->and($period->notes)->toContain('Folga no dia 24 de dezembro')
        ->and(app(MealAllowanceWorkingDays::class)->dates($salary, \Carbon\Carbon::parse('2026-12-01'))->contains('2026-12-24'))->toBeFalse()
        ->and(app(MealAllowanceWorkingDays::class)->dates($salary, \Carbon\Carbon::parse('2027-12-01'))->contains('2027-12-24'))->toBeFalse();

    $calendar = Livewire::test(PersonalCalendar::class);
    expect($calendar->instance()->dayEvents->get('2026-12-24')->contains('label', 'Folga concedida pela empresa'))->toBeTrue();
    $hub->call('openSalaryPaymentHistory', $salary->id);
    $december = SalaryPayment::where('recurring_income_id', $salary->id)
        ->where('payment_year', 2026)->where('payment_month', 12)->firstOrFail();
    expect($december->status)->toBe('pending')->and((float) $december->meal_allowance)->toBe(190.0);

    $hub->call('editFixed', $salary->id, false)
        ->set('contractScanPhoto', UploadedFile::fake()->image('contrato.jpg'))
        ->call('scanEmploymentContract')
        ->call('saveEmployment', false)
        ->set('contractScanSelectedDays', ['0', '1'])
        ->call('confirmContractScanReview')
        ->assertHasNoErrors();
    expect(CalendarVacation::count())->toBe(2)
        ->and(CalendarVacation::where('repeats_annually', false)->firstOrFail()->start_date->toDateString())->toBe('2026-12-31');

    $calendar->call('deleteVacationPeriod', $period->id);
    expect(app(MealAllowanceWorkingDays::class)->dates($salary, \Carbon\Carbon::parse('2026-12-01'))->contains('2026-12-24'))->toBeTrue();
    $hub->call('openSalaryPaymentHistory', $salary->id);
    expect((float) $december->fresh()->meal_allowance)->toBe(190.0);
});

test('contract review explains when no dated days off were identified', function () {
    Storage::fake('local');
    config(['services.openrouter.api_key' => 'fake-test-key']);
    Http::fake(['openrouter.ai/*' => Http::response([
        'choices' => [['message' => ['content' => json_encode([
            'company' => 'Empresa Teste', 'salary_gross' => 1200,
            'additional_benefits' => ['Uma regalia sem data legível'], 'company_days_off' => [],
        ])]]],
    ])]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $hub = Livewire::test(IncomeHub::class)
        ->call('newEmployment', false)
        ->set('contractScanPhoto', UploadedFile::fake()->image('contrato.jpg'))
        ->call('scanEmploymentContract')
        ->call('saveEmployment', false)
        ->assertSee('Não foi identificada nenhuma folga com data reconhecível')
        ->assertSee('Uma regalia sem data legível');
    expect(RecurringIncome::count())->toBe(0);
    $hub->call('confirmContractScanReview')->assertHasNoErrors();
    expect(RecurringIncome::where('source', 'emprego')->count())->toBe(1)
        ->and(CalendarVacation::count())->toBe(0);
});

test('scanner suggests named company days off and repeats carnival on its actual date', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    Storage::fake('local');
    config(['services.openrouter.api_key' => 'fake-test-key']);
    Http::fake(['openrouter.ai/*' => Http::response([
        'choices' => [['message' => ['content' => json_encode([
            'company' => 'Empresa Teste', 'salary_gross' => 1200, 'meal_allowance' => 10,
            'start_date' => '2026-01-01',
            'additional_benefits' => ['Dispensa no Carnaval e vésperas de Natal e Ano Novo'],
            'company_days_off' => [['date' => '12-24', 'excerpt' => 'vésperas de Natal e Ano Novo']],
        ])]]],
    ])]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $hub = Livewire::test(IncomeHub::class)
        ->call('newEmployment', false)
        ->set('contractScanPhoto', UploadedFile::fake()->image('contrato.jpg'))
        ->call('scanEmploymentContract')
        ->call('saveEmployment', false)
        ->assertSee('24/12 · anual')
        ->assertSee('31/12 · anual')
        ->assertSee('Terça-feira de Carnaval · anual (confirma se é este o dia)');
    expect($hub->get('contractScanSuggestions'))->toHaveCount(3)
        ->and(CalendarVacation::count())->toBe(0);

    $hub->set('contractScanSelectedDays', ['0', '1', '2'])
        ->call('confirmContractScanReview')->assertHasNoErrors();
    $salary = RecurringIncome::where('source', 'emprego')->whereNull('metadata->income_type')->firstOrFail();
    expect(CalendarVacation::count())->toBe(3)
        ->and(CalendarVacation::where('annual_rule', 'carnival')->count())->toBe(1);
    $workingDays = app(MealAllowanceWorkingDays::class);
    expect($workingDays->dates($salary, \Carbon\Carbon::parse('2027-02-01'))->contains('2027-02-09'))->toBeFalse()
        ->and($workingDays->dates($salary, \Carbon\Carbon::parse('2028-02-01'))->contains('2028-02-29'))->toBeFalse()
        ->and($workingDays->dates($salary, \Carbon\Carbon::parse('2027-12-01'))->contains('2027-12-24'))->toBeFalse()
        ->and($workingDays->dates($salary, \Carbon\Carbon::parse('2027-12-01'))->contains('2027-12-31'))->toBeFalse();

    $calendar = Livewire::test(PersonalCalendar::class)->set('year', 2027)->set('month', 2);
    expect($calendar->instance()->dayEvents->get('2027-02-09')->contains('label', 'Folga concedida pela empresa'))->toBeTrue();
});

test('named day suggestions do not infer a holiday from unrelated or denied benefits', function () {
    $suggestions = app(\App\Services\ContractDayOffSuggestions::class)->fromBenefits([
        'Apoio no Carnaval',
        'Sem dispensa no Carnaval e véspera de Natal',
        'Dispensa na véspera de Natal de 2026',
        'Seguro de saúde',
    ]);

    expect($suggestions)->toBe([]);
});

test('an annual company day affects only its active contract and respects contract dates', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Empresa',
        'source' => 'emprego', 'frequency' => 'mensal', 'amount' => 800, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['contract_status' => 'active', 'end_date' => '2027-12-20'],
    ]);
    $other = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Outra empresa',
        'source' => 'emprego', 'frequency' => 'mensal', 'amount' => 800, 'day_of_month' => 26, 'is_active' => true,
    ]);
    CalendarVacation::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $salary->id,
        'start_date' => '2026-12-24', 'end_date' => '2026-12-24', 'repeats_annually' => true,
    ]);
    $periods = app(\App\Services\CalendarVacationPeriods::class);
    expect($periods->forMonth($workspace->id, $user->id, \Carbon\Carbon::parse('2026-12-01'), $salary->id))->toHaveCount(1)
        ->and($periods->forMonth($workspace->id, $user->id, \Carbon\Carbon::parse('2026-12-01'), $other->id))->toHaveCount(0)
        ->and($periods->forMonth($workspace->id, $user->id, \Carbon\Carbon::parse('2027-12-01'), $salary->id))->toHaveCount(0);
    $salary->update(['is_active' => false]);
    expect($periods->forMonth($workspace->id, $user->id, \Carbon\Carbon::parse('2026-12-01'), $salary->id))->toHaveCount(0);
});

test('deleting a salary contract preserves received payments and their history', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta',
        'bank_name' => 'Santander', 'type' => 'corrente', 'balance' => 400, 'include_in_total' => true,
    ]);
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Contrato de teste', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 500, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['meal_allowance_destination' => 'meal_card', 'calculated_sa' => 50],
    ]);
    $mealCard = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Cartão alimentação',
        'source' => 'emprego', 'frequency' => 'mensal', 'amount' => 50, 'day_of_month' => 26,
        'is_active' => true, 'metadata' => ['income_type' => 'meal_card_allowance', 'linked_salary_id' => $contract->id],
    ]);
    $mealCard->forceFill(['created_at' => '2026-12-01 10:00:00'])->saveQuietly();
    $contract->update(['metadata' => array_merge($contract->metadata, ['meal_card_income_id' => $mealCard->id])]);
    $paid = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'bank_account_id' => $account->id, 'payment_year' => 2026, 'payment_month' => 12,
        'status' => 'paid', 'paid_at' => '2026-12-03', 'bank_balance_amount' => 300,
        'net_received' => 350, 'meal_allowance' => 50, 'meal_allowance_destination' => 'meal_card',
    ]);
    $pending = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2027, 'payment_month' => 1, 'status' => 'pending', 'net_received' => 500,
    ]);
    $annual = Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'salary_recurring_income_id' => $contract->id, 'salary_income_type' => 'christmas_allowance',
        'description' => 'Subsídio de Natal', 'amount' => 100, 'received_at' => '2026-12-02',
    ]);
    $annual->forceFill(['bank_balance_posted' => true])->save();
    $holiday = Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id,
        'salary_recurring_income_id' => $contract->id, 'salary_income_type' => 'holiday_allowance',
        'description' => 'Subsídio de férias', 'amount' => 30, 'received_at' => '2026-12-01',
    ]);
    $ordinaryIncome = Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id,
        'description' => 'Outra receita', 'amount' => 20, 'received_at' => '2026-12-01',
    ]);
    Expense::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Refeição',
        'amount' => 10, 'spent_at' => '2026-12-04', 'metadata' => ['payment_source' => 'meal_card'],
    ]);
    $daily = DailyMealAllowance::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'allowance_date' => '2026-12-04', 'expected_amount' => 10, 'received_amount' => 10,
    ]);
    $simulation = IncomeSimulation::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'name' => 'Simulação', 'inputs' => [],
    ]);
    $document = SalaryDocument::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'document_type' => 'contract', 'original_name' => 'contrato.pdf', 'file_path' => 'missing-salary-test-'.\Illuminate\Support\Str::uuid().'.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 1,
    ]);

    $hub = Livewire::test(IncomeHub::class)
        ->assertSee('Os pagamentos e receitas já registados')
        ->call('deleteFixed', $contract->id)
        ->assertHasNoErrors();

    expect(RecurringIncome::find($contract->id))->toBeNull()
        ->and(RecurringIncome::find($mealCard->id))->toBeNull()
        ->and(SalaryPayment::find($pending->id))->toBeNull()
        ->and(DailyMealAllowance::find($daily->id))->toBeNull()
        ->and(IncomeSimulation::find($simulation->id))->toBeNull()
        ->and(SalaryDocument::find($document->id))->toBeNull()
        ->and($paid->fresh()->recurring_income_id)->toBeNull()
        ->and($paid->fresh()->contractDescription())->toBe('Contrato de teste')
        ->and($annual->fresh()->salary_recurring_income_id)->toBeNull()
        ->and($holiday->fresh()->salary_recurring_income_id)->toBeNull()
        ->and((float) $account->fresh()->balance)->toBe(400.0);
    expect((float) $hub->viewData('receivedMealAllowanceTotal'))->toBe(50.0)
        ->and((float) $hub->viewData('receivedSalaryTotal'))->toBe(400.0)
        ->and((float) $hub->viewData('projectedSalaryNetTotal'))->toBe(0.0)
        ->and($hub->viewData('unlinkedExtraIncomes')->modelKeys())->toBe([$ordinaryIncome->id]);
    $hub->assertSee('Contrato de teste')->assertSee('Outra receita')
        ->assertDontSee('editUnlinkedExtraIncome('.$annual->id.')')
        ->assertDontSee('editUnlinkedExtraIncome('.$holiday->id.')');

    $dashboard = Livewire::test(Dashboard::class);
    expect((float) $dashboard->viewData('dashboardBankCardBalance'))->toBe(400.0)
        ->and((float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'))->toBe(50.0)
        ->and((float) $dashboard->viewData('dashboardMealCardExpensesTotal'))->toBe(10.0)
        ->and($dashboard->viewData('dashboardBankCardMovements')->contains('title', 'Subsídio de Natal'))->toBeTrue();
    $dashboard->assertSee('Salário — Contrato de teste')->assertSee('Refeição');
    Livewire::test(MovementsHub::class)->assertSee('Salário — Contrato de teste')->assertSee('+300,00 €')
        ->assertSee('Subsídio de Natal')->assertSee('Subsídio de férias');
});

test('deleting a salary preserves legacy bank meal allowance without turning it into a card loading', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salaryAccount = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Salário',
        'type' => 'corrente', 'balance' => 300, 'include_in_total' => true,
    ]);
    $mealAccount = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Alimentação',
        'type' => 'corrente', 'balance' => 50, 'include_in_total' => true,
    ]);
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $salaryAccount->id,
        'description' => 'Contrato antigo', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 300, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['meal_bank_account_id' => $mealAccount->id],
    ]);
    $payment = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'bank_account_id' => $mealAccount->id, 'payment_year' => 2026, 'payment_month' => 12,
        'status' => 'paid', 'paid_at' => '2026-12-03', 'bank_balance_amount' => 50,
        'net_received' => 50, 'meal_allowance' => 50, 'meal_allowance_destination' => 'meal_card',
    ]);

    Livewire::test(IncomeHub::class)->call('deleteFixed', $contract->id)->assertHasNoErrors();

    expect($payment->fresh()->meal_allowance_destination)->toBe('bank')
        ->and($payment->fresh()->isReceivedOnMealCard())->toBeFalse()
        ->and((float) $salaryAccount->fresh()->balance)->toBe(300.0)
        ->and((float) $mealAccount->fresh()->balance)->toBe(50.0);
    $dashboard = Livewire::test(Dashboard::class);
    expect((float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'))->toBe(0.0);
    Livewire::test(MovementsHub::class)->assertSee('Salário — Contrato antigo');
});

test('employment salary includes holiday and christmas allowances paid in duodecimos', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $mealAccount = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Cartão refeição',
        'type' => 'corrente',
        'balance' => 0,
        'currency' => 'EUR',
    ]);
    $this->actingAs($user);
    $expectedNet = app(PortugueseNetPayCalculator::class)->calculate(1750)['net'];

    Livewire::test(IncomeHub::class)
        ->set('recSalaryGross', 1500)
        ->set('recHolidayAllowanceSameAsSalary', false)
        ->set('recHolidayAllowanceGross', 1200)
        ->set('recChristmasAllowanceSameAsSalary', false)
        ->set('recChristmasAllowanceGross', 1800)
        ->set('recAllowancesInDuodecimos', true)
        ->set('recSalaryDestination', 'bank:'.$mealAccount->id)
        ->set('recBankAccountId', (string) $mealAccount->id)
        ->set('recSalaryReceivedThisMonth', true)
        ->set('recMealDestination', 'bank:'.$mealAccount->id)
        ->assertSet('recAmount', $expectedNet)
        ->set('recDescription', 'Salário')
        ->set('recDay', 25)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $income = RecurringIncome::where('workspace_id', $workspace->id)->firstOrFail();

    expect($income->amount)->toBe(number_format($expectedNet, 2, '.', ''))
        ->and($income->bank_account_id)->toBe($mealAccount->id)
        ->and($income->metadata['holiday_allowance_same_as_salary'])->toBeFalse()
        ->and($income->metadata['holiday_allowance_gross'])->toBe(1200)
        ->and($income->metadata['christmas_allowance_gross'])->toBe(1800)
        ->and($income->metadata['allowances_in_duodecimos'])->toBeTrue()
        ->and($income->metadata['received_month'])->toBe(now()->format('Y-m'))
        ->and($income->metadata['meal_allowance_destination'])->toBe('bank')
        ->and($income->metadata['meal_bank_account_id'])->toBe($mealAccount->id);
});

test('salary contract saves and reloads annual allowance payment dates', function () {
    $this->travelTo(now()->setDate(2026, 4, 10)->setTime(10, 0));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $component = Livewire::test(IncomeHub::class)
        ->call('newEmployment')
        ->assertSee('Data anual do subsídio de férias')
        ->assertSee('Data anual do subsídio de Natal')
        ->assertSeeHtml('aria-label="Escolher dia e mês - Data anual do subsídio de férias"')
        ->assertSeeHtml('aria-label="Escolher dia e mês - Data anual do subsídio de Natal"')
        ->assertSeeHtml('aria-label="Dia - Data anual do subsídio de férias"')
        ->assertSeeHtml('aria-label="Mês - Data anual do subsídio de férias"')
        ->assertSeeHtml('aria-label="Dia - Data anual do subsídio de Natal"')
        ->assertSeeHtml('aria-label="Mês - Data anual do subsídio de Natal"')
        ->set('recDescription', 'Contrato com subsídios anuais')
        ->set('recSalaryGross', 1500)
        ->set('recHolidayAllowancePaymentDate', '15/06')
        ->set('recChristmasAllowancePaymentDate', '15/12')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $salary = RecurringIncome::where('workspace_id', $workspace->id)->firstOrFail();
    expect($salary->metadata['holiday_allowance_payment_month_day'])->toBe('06-15')
        ->and($salary->metadata['christmas_allowance_payment_month_day'])->toBe('12-15');

    $component->call('editFixed', $salary->id)
        ->assertSet('recHolidayAllowancePaymentDate', '15/06')
        ->assertSet('recChristmasAllowancePaymentDate', '15/12');

    $component->set('recHolidayAllowancePaymentDate', '2026-06-15')
        ->call('saveEmployment')
        ->assertHasErrors('recHolidayAllowancePaymentDate');

    $component->set('recHolidayAllowancePaymentDate', '31/02')
        ->call('saveEmployment')
        ->assertHasErrors('recHolidayAllowancePaymentDate');

    $component->set('recHolidayAllowancePaymentDate', '15/')
        ->set('recChristmasAllowancePaymentDate', '/12')
        ->call('saveEmployment')
        ->assertHasErrors(['recHolidayAllowancePaymentDate', 'recChristmasAllowancePaymentDate']);

    $component->set('recHolidayAllowancePaymentDate', '')
        ->set('recChristmasAllowancePaymentDate', '')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    expect($salary->fresh()->metadata['holiday_allowance_payment_month_day'])->toBeNull()
        ->and($salary->fresh()->metadata['christmas_allowance_payment_month_day'])->toBeNull();
});

test('annual allowance payments honor duodecimos start dates and update the bank balance only once', function () {
    $paymentDate = now()->setDate(2026, 7, 20)->setTime(10, 0);
    $this->travelTo($paymentDate);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Conta salário',
        'type' => 'corrente',
        'balance' => 0,
        'currency' => 'EUR',
    ]);

    $metadata = [
        'annual_payments' => 14,
        'contract_status' => 'active',
        'start_date' => '2026-01-01',
        'salary_gross' => 1500,
        'holiday_allowance_same_as_salary' => false,
        'holiday_allowance_gross' => 1200,
        'holiday_allowance_payment_month_day' => '06-15',
        'christmas_allowance_same_as_salary' => false,
        'christmas_allowance_gross' => 1800,
        'christmas_allowance_payment_month_day' => '07-20',
        'allowances_in_duodecimos' => true,
        'duodecimos_percentage' => 50,
        'monthly_duodecimos' => 125,
        'duodecimos_start_date' => '2026-07-01',
        'civil_status' => 'solteiro',
        'dependents' => 0,
        'withholding_status' => 'normal',
        'meal_allowance' => 0,
        'working_days' => 22,
        'meal_allowance_destination' => 'cash',
    ];
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'bank_account_id' => $account->id,
        'description' => 'Salário com duodécimos parciais',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => $metadata,
    ]);

    $calculator = app(PortugueseNetPayCalculator::class);
    $holidayGross = round(1200 * (5 + 9 / 20) / 12, 2);
    $christmasGross = round(1800 * (6 + 14 / 23) / 12 * 0.5, 2);
    $fullHolidayNet = $calculator->calculateEmployment($metadata, 0, $holidayGross)['net']
        - $calculator->calculateEmployment($metadata, 0)['net'];
    $remainingChristmasNet = $calculator->calculateEmployment($metadata, 125, $christmasGross)['net']
        - $calculator->calculateEmployment($metadata, 125)['net'];
    $service = app(SalaryPaymentAutomationService::class);

    $service->processDuePayments($paymentDate);
    $this->actingAs($user);
    Livewire::test(IncomeHub::class)
        ->call('editFixed', $salary->id)
        ->call('saveEmployment')
        ->assertHasNoErrors();
    $service->processDuePayments($paymentDate);

    $holidayIncome = Income::where('salary_recurring_income_id', $salary->id)
        ->where('salary_income_type', 'holiday_allowance')
        ->firstOrFail();
    $christmasIncome = Income::where('salary_recurring_income_id', $salary->id)
        ->where('salary_income_type', 'christmas_allowance')
        ->firstOrFail();

    expect((float) $holidayIncome->amount)->toBe(round($fullHolidayNet, 2))
        ->and($holidayIncome->received_at->toDateString())->toBe('2026-06-15')
        ->and((float) $christmasIncome->amount)->toBe(round($remainingChristmasNet, 2))
        ->and($christmasIncome->received_at->toDateString())->toBe('2026-07-20')
        ->and(Income::where('salary_recurring_income_id', $salary->id)->count())->toBe(2)
        ->and($salary->fresh()->metadata['annual_allowance_records']['2026']['holiday_allowance'])->toBe($holidayIncome->id)
        ->and($salary->fresh()->metadata['annual_allowance_records']['2026']['christmas_allowance'])->toBe($christmasIncome->id)
        ->and((float) $account->fresh()->balance)->toBe(round($fullHolidayNet + $remainingChristmasNet, 2))
        ->and((float) $account->fresh()->current_balance)->toBe(round($fullHolidayNet + $remainingChristmasNet, 2));

    $component = Livewire::test(IncomeHub::class)
        ->call('openSalaryIncomeHistory', $salary->id, 'allowances')
        ->assertSee('Subsídio de férias')
        ->assertSee('Subsídio de Natal');
    $component->call('editAnnualAllowance', $christmasIncome->id)
        ->set('annualAllowanceAmount', 127.50)
        ->call('saveAnnualAllowance')
        ->assertHasNoErrors();

    expect((float) $christmasIncome->fresh()->amount)->toBe(127.5)
        ->and((float) $account->fresh()->balance)->toBe(round($fullHolidayNet + 127.5, 2))
        ->and((float) $account->fresh()->current_balance)->toBe(round($fullHolidayNet + 127.5, 2))
        ->and(Income::where('salary_recurring_income_id', $salary->id)->count())->toBe(2);
    $service->processDuePayments($paymentDate);
    expect((float) $christmasIncome->fresh()->amount)->toBe(127.5)
        ->and((float) $account->fresh()->balance)->toBe(round($fullHolidayNet + 127.5, 2));

    $component->call('editAnnualAllowance', $christmasIncome->id)
        ->call('saveAnnualAllowance')
        ->assertHasNoErrors()
        ->call('editAnnualAllowance', $christmasIncome->id)
        ->set('annualAllowanceAmount', 50)
        ->call('saveAnnualAllowance')
        ->assertHasNoErrors();
    expect((float) $account->fresh()->balance)->toBe(round($fullHolidayNet + 50, 2));
});

test('deleting a received annual allowance reverses its effects and prevents recreation in the same year', function (bool $posted) {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Banco',
        'type' => 'corrente', 'currency' => 'EUR', 'balance' => $posted ? 227.4 : 100,
    ]);
    $salary = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 1000, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['salary_gross' => 1200, 'annual_payments' => 14, 'contract_status' => 'active',
            'start_date' => '2026-01-01', 'christmas_allowance_payment_month_day' => '12-02'],
    ]);
    $income = Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'salary_recurring_income_id' => $salary->id, 'salary_income_type' => 'christmas_allowance',
        'description' => 'Subsídio de Natal', 'amount' => 127.4, 'received_at' => '2026-12-02',
    ]);
    $income->forceFill(['bank_balance_posted' => $posted])->save();
    $salary->update(['metadata' => array_merge($salary->metadata, ['annual_allowance_records' => ['2026' => ['christmas_allowance' => $income->id]]])]);
    $goal = Goal::create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Poupança', 'target_amount' => 100, 'current_amount' => 20]);
    GoalContribution::create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'goal_id' => $goal->id, 'income_id' => $income->id, 'amount' => 20]);

    $hub = Livewire::test(IncomeHub::class)->call('openSalaryIncomeHistory', $salary->id, 'allowances')
        ->assertSee('Eliminar registo do subsídio')
        ->call('editAnnualAllowance', $income->id)->set('annualAllowanceAmount', 150)
        ->call('saveAnnualAllowance')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(250.0);
    $hub->call('deleteAnnualAllowance', $income->id)->assertHasNoErrors()
        ->assertSee('Ainda não existem registos de subsídios');
    expect(Income::find($income->id))->toBeNull()
        ->and((float) $account->fresh()->balance)->toBe(100.0)
        ->and((float) $account->fresh()->current_balance)->toBe(100.0)
        ->and((float) $goal->fresh()->current_amount)->toBe(0.0)
        ->and(GoalContribution::where('goal_id', $goal->id)->count())->toBe(0)
        ->and($salary->fresh()->metadata['annual_allowance_deleted']['2026']['christmas_allowance'])->toBeTrue();
    expect(app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary))->toBe(0);
    $hub->call('editFixed', $salary->id)->call('saveEmployment')->assertHasNoErrors();
    expect(app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary))->toBe(0)
        ->and(Income::where('salary_recurring_income_id', $salary->id)->count())->toBe(0);
    $this->travelTo(\Carbon\Carbon::parse('2027-12-06 12:00:00'));
    expect(app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary))->toBe(1)
        ->and(Income::where('salary_recurring_income_id', $salary->id)->whereYear('received_at', 2027)->count())->toBe(1);
})->with([true, false]);

test('annual allowance deletion only accepts received records from the selected contract and rejects viewers', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $data = ['workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Contrato',
        'source' => 'emprego', 'frequency' => 'mensal', 'amount' => 1000, 'day_of_month' => 26, 'is_active' => false];
    $salary = RecurringIncome::create($data);
    $other = RecurringIncome::create($data);
    $base = ['workspace_id' => $workspace->id, 'user_id' => $user->id, 'salary_income_type' => 'christmas_allowance',
        'description' => 'Subsídio de Natal', 'amount' => 100];
    $future = Income::create($base + ['salary_recurring_income_id' => $salary->id, 'received_at' => '2026-12-20']);
    $otherIncome = Income::create($base + ['salary_recurring_income_id' => $other->id, 'received_at' => '2026-12-02']);
    $hub = Livewire::test(IncomeHub::class)->call('openSalaryIncomeHistory', $salary->id, 'allowances');
    expect(fn () => $hub->call('deleteAnnualAllowance', $future->id))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $hub->call('deleteAnnualAllowance', $otherIncome->id))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $viewer = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($viewer->id, ['role' => 'viewer']);
    Livewire::actingAs($viewer)->test(IncomeHub::class)
        ->set('salaryIncomeHistoryId', $salary->id)->set('salaryIncomeHistoryType', 'allowances')
        ->call('deleteAnnualAllowance', $otherIncome->id)->assertForbidden();
    $this->actingAs($user);
    expect(Income::whereKey([$future->id, $otherIncome->id])->count())->toBe(2);
});

test('deleting an annual allowance already reflected in a statement does not deduct it again', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Banco',
        'type' => 'corrente', 'currency' => 'EUR', 'balance' => 100,
    ]);
    $salary = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'MIND',
        'source' => 'emprego', 'frequency' => 'mensal', 'amount' => 1000, 'day_of_month' => 26, 'is_active' => false,
    ]);
    $income = Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'salary_recurring_income_id' => $salary->id, 'salary_income_type' => 'christmas_allowance',
        'description' => 'Subsídio de Natal', 'amount' => 100, 'received_at' => '2026-12-02',
    ]);
    $account->update([
        'statement_available_balance' => 500, 'statement_balance_date' => '2026-12-06',
        'statement_balance_recorded_at' => now(), 'statement_base_balance' => 100,
        'statement_income_watermark' => $income->id, 'statement_expense_watermark' => 0,
    ]);
    Livewire::test(IncomeHub::class)->call('openSalaryIncomeHistory', $salary->id, 'allowances')
        ->call('deleteAnnualAllowance', $income->id)->assertHasNoErrors();
    expect(Income::find($income->id))->toBeNull()->and((float) $account->fresh()->current_balance)->toBe(500.0);
});

test('a future annual allowance is not credited before its payment date', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Conta salário',
        'type' => 'corrente',
        'balance' => 100,
        'currency' => 'EUR',
    ]);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'bank_account_id' => $account->id,
        'description' => 'Contrato com pagamento futuro',
        'amount' => 1000,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_payments' => 14,
            'contract_status' => 'active',
            'salary_gross' => 1200,
            'start_date' => '2026-11-16',
            'allowances_in_duodecimos' => true,
            'duodecimos_percentage' => 100,
            'monthly_duodecimos' => 200,
            'duodecimos_start_date' => '2027-01-01',
        ],
    ]);
    Income::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'salary_recurring_income_id' => $salary->id,
        'salary_income_type' => 'holiday_allowance',
        'bank_account_id' => $account->id,
        'description' => 'Subsídio futuro',
        'amount' => 80,
        'currency' => 'EUR',
        'received_at' => '2026-12-20',
        'type' => 'Extra',
        'source' => 'emprego',
        'frequency' => 'pontual',
    ]);

    Livewire::test(IncomeHub::class)
        ->call('editFixed', $salary->id)
        ->assertSee('Alterar a data anual não altera nem anula pagamentos já registados.')
        ->set('recChristmasAllowancePaymentDate', '10/12')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $metadata = $salary->fresh()->metadata;
    $metadata['annual_allowance_pending_amounts']['2026']['christmas_allowance'] = 127.50;
    $salary->update(['metadata' => $metadata]);
    Livewire::test(IncomeHub::class)
        ->call('editFixed', $salary->id)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $service = app(SalaryPaymentAutomationService::class);
    $service->processDuePayments();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 10:00:00'));
    $service->processDuePayments();
    expect(Income::where('salary_recurring_income_id', $salary->id)->where('salary_income_type', 'christmas_allowance')->count())->toBe(0)
        ->and((float) $account->fresh()->balance)->toBe(100.0)
        ->and((float) $account->fresh()->current_balance)->toBe(100.0);

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 10:00:00'));
    $service->processDuePayments();
    $income = Income::where('salary_recurring_income_id', $salary->id)
        ->where('salary_income_type', 'christmas_allowance')
        ->firstOrFail();
    $expectedBalance = round(100 + (float) $income->amount, 2);
    expect($income->received_at->toDateString())->toBe('2026-12-10')
        ->and((float) $income->amount)->toBe(127.5)
        ->and($income->bank_balance_posted)->toBeTrue()
        ->and($income->notes)->toContain('Valor líquido corrigido manualmente.')
        ->and((float) $account->fresh()->balance)->toBe($expectedBalance)
        ->and((float) $account->fresh()->current_balance)->toBe($expectedBalance)
        ->and((float) BankAccount::withCurrentBalanceTotals()->findOrFail($account->id)->current_balance)->toBe($expectedBalance);

    $service->processDuePayments();
    expect(Income::where('salary_recurring_income_id', $salary->id)->where('salary_income_type', 'christmas_allowance')->count())->toBe(1)
        ->and((float) $account->fresh()->balance)->toBe($expectedBalance)
        ->and($salary->fresh()->metadata['annual_allowance_pending_amounts']['2026']['christmas_allowance'] ?? null)->toBeNull();
});

test('saving an overdue annual allowance date credits the corrected amount once', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Conta salário',
        'type' => 'corrente',
        'balance' => 100,
        'currency' => 'EUR',
    ]);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'bank_account_id' => $account->id,
        'description' => 'Contrato com subsídio pendente',
        'amount' => 1000,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_payments' => 14,
            'contract_status' => 'active',
            'salary_gross' => 1200,
            'start_date' => '2026-11-16',
            'christmas_allowance_payment_month_day' => '12-10',
            'annual_allowance_pending_amounts' => ['2026' => ['christmas_allowance' => 127.50]],
        ],
    ]);

    $component = Livewire::test(IncomeHub::class)
        ->call('editFixed', $salary->id)
        ->set('recChristmasAllowancePaymentDate', '02/12')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $income = Income::where('salary_recurring_income_id', $salary->id)
        ->where('salary_income_type', 'christmas_allowance')
        ->firstOrFail();
    expect($income->received_at->toDateString())->toBe('2026-12-02')
        ->and((float) $income->amount)->toBe(127.5)
        ->and((float) $account->fresh()->balance)->toBe(227.5)
        ->and((float) $account->fresh()->current_balance)->toBe(227.5)
        ->and($salary->salaryPayments()->count())->toBe(0);

    $component->call('editFixed', $salary->id)->call('saveEmployment')->assertHasNoErrors();
    app(SalaryPaymentAutomationService::class)->processDuePayments();
    expect(Income::where('salary_recurring_income_id', $salary->id)->where('salary_income_type', 'christmas_allowance')->count())->toBe(1)
        ->and((float) $account->fresh()->balance)->toBe(227.5)
        ->and((float) $account->fresh()->current_balance)->toBe(227.5);
});

test('annual allowances accrue only weekdays in the contract through the payment date excluding national holidays', function () {
    $paymentDate = \Illuminate\Support\Carbon::parse('2026-12-02 10:00:00');
    $this->travelTo($paymentDate);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $metadata = [
        'annual_payments' => 14,
        'contract_status' => 'active',
        'start_date' => '2026-11-16',
        'salary_gross' => 1500,
        'holiday_allowance_payment_month_day' => '12-02',
        'christmas_allowance_payment_month_day' => '12-02',
        'allowances_in_duodecimos' => true,
        'duodecimos_percentage' => 100,
        'monthly_duodecimos' => 250,
        'duodecimos_start_date' => '2027-01-01',
        'meal_allowance' => 0,
        'working_days' => 22,
        'meal_allowance_destination' => 'cash',
    ];
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato iniciado em novembro',
        'amount' => 1200,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => $metadata,
    ]);

    $gross = round(1500 * (11 / 21 + 1 / 20) / 12, 2);
    $calculator = app(PortugueseNetPayCalculator::class);
    $expectedNet = round($calculator->calculateEmployment($metadata, 0, $gross)['net']
        - $calculator->calculateEmployment($metadata, 0)['net'], 2);
    $service = app(SalaryPaymentAutomationService::class);
    $service->processDuePayments($paymentDate);
    $service->processDuePayments($paymentDate);

    $payments = Income::where('salary_recurring_income_id', $salary->id)->get();
    expect($gross)->toBe(71.73)
        ->and($payments)->toHaveCount(2);
    foreach ($payments as $payment) {
        expect((float) $payment->amount)->toBe($expectedNet)
            ->and($payment->notes)->toContain('Bruto: 71,73 €');
    }

    $nextYear = \Illuminate\Support\Carbon::parse('2027-12-02 10:00:00');
    $service->processDuePayments($nextYear);
    expect(Income::where('salary_recurring_income_id', $salary->id)->count())->toBe(2);
});

test('scheduled duodecimos start on the first eligible payday and keep previous payments intact', function () {
    $this->travelTo(now()->setDate(2026, 5, 10)->setTime(10, 0));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $calculator = app(PortugueseNetPayCalculator::class);
    $baseNet = $calculator->calculate(1500)['net'];
    $withDuodecimos = $calculator->calculate(1750)['net'];
    $service = app(SalaryPaymentAutomationService::class);

    $component = Livewire::test(IncomeHub::class)
        ->set('recDescription', 'Contrato com início de duodécimos')
        ->set('recSalaryGross', 1500)
        ->set('recAllowancesInDuodecimos', true)
        ->set('recDay', 25)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $salary = RecurringIncome::where('user_id', $user->id)->firstOrFail();
    $service->processSalaryPayment($salary);
    $mayPayment = $salary->salaryPayments()->where('payment_month', 5)->firstOrFail();
    expect((float) $mayPayment->allowances_duodecimos)->toBe(250.0)
        ->and($mayPayment->status)->toBe('pending');

    $component->call('editFixed', $salary->id)
        ->assertSee('Contar duodécimos a partir de')
        ->set('recDuodecimosStartDate', '2026-05-26')
        ->assertSee('A estimativa deste mês ainda não inclui duodécimos.')
        ->assertSet('recAmount', $baseNet)
        ->set('recDay', 26)
        ->assertSet('recAmount', $withDuodecimos)
        ->set('recDay', 25)
        ->assertSet('recAmount', $baseNet)
        ->set('recDuodecimosStartDate', '2026-02-30')
        ->call('saveEmployment')
        ->assertHasErrors('recDuodecimosStartDate')
        ->set('recDuodecimosStartDate', '2026-05-26')
        ->call('saveEmployment')
        ->assertHasNoErrors()
        ->call('editFixed', $salary->id)
        ->assertSet('recDuodecimosStartDate', '2026-05-26')
        ->assertSet('recAmount', $baseNet);

    $salary->refresh();
    expect($salary->metadata['duodecimos_start_date'])->toBe('2026-05-26')
        ->and($salary->duodecimosOn(now()->setDate(2026, 5, 26)))->toBe(250.0);
    $forecast = $component->viewData('fixedIncomes')->firstWhere('id', $salary->id);
    expect((float) $forecast->estimated_salary_amount)->toBe((float) $baseNet)
        ->and((float) $forecast->annual_net_estimate)->toBe(round($baseNet + 11 * $withDuodecimos, 2));

    $service->processSalaryPayment($salary);
    $mayPayment->refresh();
    expect((float) $mayPayment->allowances_duodecimos)->toBe(0.0)
        ->and((float) $mayPayment->net_received)->toBe((float) $baseNet)
        ->and($mayPayment->status)->toBe('pending');

    $service->processSalaryPayment($salary, now()->setDate(2026, 5, 25));
    $service->processSalaryPayment($salary, now()->setDate(2026, 6, 25));
    $junePayment = $salary->salaryPayments()->where('payment_month', 6)->firstOrFail();
    expect((float) $junePayment->allowances_duodecimos)->toBe(250.0)
        ->and((float) $junePayment->net_received)->toBe((float) $withDuodecimos)
        ->and($junePayment->status)->toBe('paid');

    $component->set('recDuodecimosStartDate', '')
        ->assertSet('recAmount', $withDuodecimos)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    expect($salary->fresh()->metadata['duodecimos_start_date'])->toBeNull()
        ->and((float) $mayPayment->fresh()->allowances_duodecimos)->toBe(0.0)
        ->and((float) $mayPayment->fresh()->net_received)->toBe((float) $baseNet);
});

test('salary modal hides removed sections and uses named bank options with end date only for fixed-term contracts', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Banco Exemplo',
        'type' => 'corrente',
        'balance' => 0,
        'currency' => 'EUR',
    ]);
    $this->actingAs($user);

    Livewire::test(IncomeHub::class)
        ->call('newEmployment')
        ->assertSee('Banco Exemplo')
        ->assertDontSee('Composição salarial e retenção')
        ->assertDontSee('Benefícios e benefícios adicionais')
        ->assertDontSee('Ano em que começou a beneficiar')
        ->assertDontSee('Data de fim')
        ->set('recIrsJovem', true)
        ->assertSee('Ano de benefício')
        ->assertDontSee('Ano em que começou a beneficiar')
        ->set('recContractType', 'termo_certo')
        ->assertSee('Data de fim');
});

test('changing IRS Jovem benefit year recalculates and displays its exemption separately from withholding', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $component = Livewire::test(IncomeHub::class)
        ->set('recSalaryGross', 1500)
        ->set('recIrsJovem', true)
        ->set('recIrsJovemYear', 1)
        ->assertSet('calculatedIRSJovemRate', 1.0)
        ->assertSet('calculatedIRSJovemExemptIncome', 1500.0)
        ->assertSee('100% de isenção no 1.º ano')
        ->assertSet('calculatedIRS', 0.0)
        ->set('recIrsJovemYear', 2)
        ->set('recSalaryGross', 5000)
        ->assertSet('calculatedIRSJovemRate', 0.75)
        ->assertSet('calculatedIRSJovemExemptIncome', 2110.15)
        ->assertSee('75% de isenção no 2.º ano')
        ->assertSet('calculatedIRS', app(PortugueseNetPayCalculator::class)->withholding(5000 - 2110.15, 'solteiro', 0, false)['irs']);

    expect((float) $component->get('calculatedIRSJovemSavings'))->toBeGreaterThan(0);
});

test('salary modal shows only requested payroll lines and pins monthly net above save action', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(IncomeHub::class)
        ->call('newEmployment')
        ->set('recSalaryGross', 1500)
        ->assertSee('IRS NORMAL (RETENÇÃO ESTIMADA)')
        ->assertSee('Líquido final mensal')
        ->assertDontSee('POUPANÇA ~')
        ->set('recIrsJovem', true)
        ->assertSee('IRS JOVEM (RETENÇÃO ESTIMADA)')
        ->assertDontSee('IRS NORMAL (RETENÇÃO ESTIMADA)')
        ->set('recAllowancesInDuodecimos', true)
        ->assertSee('DUODÉCIMOS (BRUTO)');
});

test('salary calculation reacts immediately to duodecimos and meal allowance destination changes', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $component = Livewire::test(IncomeHub::class)
        ->set('recSalaryGross', 1500)
        ->set('recHolidayAllowanceSameAsSalary', true)
        ->set('recChristmasAllowanceSameAsSalary', true)
        ->set('recDuodecimosPercentage', 50)
        ->set('recAllowancesInDuodecimos', false)
        ->assertSet('recAmount', 1166.83)
        ->set('recAllowancesInDuodecimos', true)
        ->assertSet('recDuodecimosPercentage', 100)
        ->assertSet('recAmount', app(PortugueseNetPayCalculator::class)->calculate(1750)['net'])
        ->set('recAllowancesInDuodecimos', false)
        ->assertSet('recDuodecimosPercentage', 0)
        ->set('recSalaryGross', 1500)
        ->set('recMealAllowance', 8.15)
        ->set('recWorkingDays', 20)
        ->set('recMealDestination', 'cash')
        ->assertSet('calculatedSS', 169.4)
        ->set('recMealDestination', 'meal_card')
        ->assertSet('calculatedSS', 165.0);

    expect((float) $component->get('calculatedSA'))->toBe(163.0)
        ->and((float) $component->get('recAmount'))->toBe(
            app(PortugueseNetPayCalculator::class)->calculate(
                gross: 1500,
                mealPerDay: 8.15,
                workingDays: 20,
                mealPayment: 'cartao',
            )['net'],
        );
});

test('income page separates meal card allowance from salary and shows combined total', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'meal_allowance_destination' => 'meal_card',
            'calculated_sa' => 150,
        ],
    ]);

    Livewire::test(Incomes::class)
        ->assertSee('Salário: +1 050,00€')
        ->assertSee('Cartão refeição: +150,00€')
        ->assertSee('Total: +1 200,00€');
});

test('income dashboard projects salary and meal allowance in separate cards', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Empresa Exemplo',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'contract_status' => 'active',
            'salary_gross' => 1600,
            'calculated_sa' => 100,
            'working_days' => 20,
        ],
    ]);

    $component = Livewire::test(IncomeHub::class);

    expect((float) $component->viewData('projectedSalaryAnnualTotal'))
        ->toBe((float) $component->viewData('projectedSalaryNetTotal') * 12);
});

test('salary edit modal hides annual payment and withholding settings and the simulation summary', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_payments' => 12,
            'withholding_status' => 'exempt',
            'salary_gross' => 1400,
            'calculated_sa' => 0,
        ],
    ]);

    Livewire::test(IncomeHub::class)
        ->call('editFixed', $salary->id)
        ->assertSee('Editar Salário')
        ->assertDontSee('Pagamentos por ano')
        ->assertDontSee('Estado da retenção')
        ->assertDontSee('Cenário atual')
        ->assertDontSee('Cenário simulado')
        ->assertDontSee('Diferença mensal')
        ->assertDontSee('Simulação com os valores atualmente preenchidos')
        ->assertSet('recAnnualPayments', 12)
        ->assertSet('recWithholdingStatus', 'exempt');
});

test('income dashboard shows this month received total excluding pending salary payments', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1500,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['received_month' => now()->format('Y-m')],
    ]);

    Income::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Serviço extra',
        'amount' => 80,
        'received_at' => now()->toDateString(),
        'source' => 'emprego',
        'currency' => 'EUR',
    ]);

    SalaryPayment::create([
        'recurring_income_id' => $salary->id,
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'payment_month' => now()->month,
        'payment_year' => now()->year,
        'net_received' => 1500,
        'paid_at' => now()->toDateString(),
        'status' => 'paid',
    ]);

    SalaryPayment::create([
        'recurring_income_id' => $salary->id,
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'payment_month' => now()->subMonth()->month,
        'payment_year' => now()->subMonth()->year,
        'net_received' => 1200,
        'status' => 'pending',
    ]);

    Livewire::test(IncomeHub::class)
        ->assertSee('Este mês recebi')
        ->assertSee('1 580,00€')
        ->assertSee(now()->translatedFormat('F Y'));
});

test('income dashboard includes active monthly salary contract when no payment record exists', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1400,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['calculated_sa' => 100],
    ]);
    $mealCard = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Cartão refeição — Salário',
        'amount' => 100,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['income_type' => 'meal_card_allowance', 'linked_salary_id' => $salary->id],
    ]);
    $salary->metadata = array_merge($salary->metadata, ['meal_card_income_id' => $mealCard->id]);
    $salary->save();

    Livewire::test(IncomeHub::class)
        ->assertSee('Este mês recebi')
        ->assertSee('1 500,00€');
});

test('income dashboard includes salary registered as received through the salary form', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $component = Livewire::test(IncomeHub::class)
        ->set('recDescription', 'Salário registado')
        ->set('recDay', 25)
        ->set('recSalaryGross', 1500)
        ->set('recSalaryReceivedThisMonth', true)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $salary = RecurringIncome::where('workspace_id', $workspace->id)->where('source', 'emprego')->firstOrFail();
    $component->assertSet('recSalaryReceivedThisMonth', false);

    $dashboard = Livewire::test(IncomeHub::class);
    expect((float) $dashboard->viewData('thisMonthReceived'))->toBe((float) $salary->amount);
});

test('employment social security uses the cash meal allowance exemption when not paid on a meal card', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(IncomeHub::class)
        ->set('recSalaryGross', 1500)
        ->set('recMealAllowance', 8.15)
        ->set('recWorkingDays', 20)
        ->set('recMealDestination', 'cash')
        ->assertSet('calculatedSS', 169.4)
        ->set('recMealDestination', 'meal_card')
        ->assertSet('calculatedSS', 165.0);
});

test('meal card allowance is saved as a separate recurring income linked to its salary', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $component = Livewire::test(IncomeHub::class)
        ->set('recDescription', 'Salário Empresa')
        ->set('recDay', 25)
        ->set('recSalaryGross', 1500)
        ->set('recMealAllowance', 7.5)
        ->set('recWorkingDays', 22)
        ->set('recMealDestination', 'meal_card')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $salary = RecurringIncome::where('workspace_id', $workspace->id)
        ->whereNull('metadata->income_type')
        ->firstOrFail();
    $mealCardIncome = RecurringIncome::where('workspace_id', $workspace->id)
        ->where('metadata->income_type', 'meal_card_allowance')
        ->firstOrFail();

    expect((float) $salary->amount)->toBe(1166.83)
        ->and((float) $mealCardIncome->amount)->toBe(165.0)
        ->and($salary->metadata['meal_card_income_id'])->toBe($mealCardIncome->id)
        ->and($mealCardIncome->metadata['linked_salary_id'])->toBe($salary->id);

    Livewire::test(Incomes::class)
        ->assertSee('Salário Empresa')
        ->assertSee('Subsídio de alimentação (cartão) — Salário Empresa')
        ->assertSee('1.331,83€');

    Livewire::test(IncomeHub::class)
        ->assertSee('18 150,62€');

    $component->call('editFixed', $salary->id)
        ->set('recMealAllowance', 8)
        ->call('saveEmployment')
        ->assertHasNoErrors();

    expect(RecurringIncome::where('workspace_id', $workspace->id)->count())->toBe(2)
        ->and((float) $mealCardIncome->fresh()->amount)->toBe(176.0);
});

test('salary can be kept without an increase and annual raises are cleared', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário mensal',
        'amount' => 1500,
        'day_of_month' => 1,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_raise' => ['enabled' => true, 'type' => 'fixed', 'value' => 50, 'next_date' => now()->addYear()->toDateString()],
        ],
    ]);

    Livewire::test(IncomeHub::class)
        ->call('openRaiseModal', $salary->id)
        ->set('raiseMode', 'none')
        ->call('applyRaise')
        ->assertHasNoErrors()
        ->assertDispatched('toast', text: 'Salário mantido sem aumento.');

    expect((float) $salary->fresh()->amount)->toBe(1500.0)
        ->and($salary->fresh()->metadata)->not->toHaveKey('annual_raise');
});

test('raise value validation is shown in Portuguese', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário mensal',
        'amount' => 1500,
        'day_of_month' => 1,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
    ]);

    Livewire::test(IncomeHub::class)
        ->call('openRaiseModal', $salary->id)
        ->set('raiseValue', '')
        ->call('applyRaise')
        ->assertHasErrors(['raiseValue' => 'required'])
        ->assertSee('Indica o valor do aumento.');
});

test('annual percentage raise is configured and applied repeatedly to a recurring income', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $income = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Renda mensal',
        'amount' => 1000,
        'day_of_month' => 1,
        'is_active' => true,
        'source' => 'outro',
        'frequency' => 'mensal',
    ]);
    $firstRaiseDate = now()->addDay()->toDateString();

    Livewire::test(IncomeHub::class)
        ->call('openRaiseModal', $income->id)
        ->set('raiseMode', 'annual_percentage')
        ->set('raiseValue', 5)
        ->set('raiseNextDate', $firstRaiseDate)
        ->call('applyRaise')
        ->assertHasNoErrors();

    expect($income->fresh()->metadata['annual_raise'])->toMatchArray([
        'enabled' => true,
        'type' => 'percentage',
        'value' => 5,
        'next_date' => $firstRaiseDate,
    ]);

    $this->travelTo(now()->addDays(2));
    $this->artisan('incomes:apply-annual-raises')->assertSuccessful();
    expect((float) $income->fresh()->amount)->toBe(1050.0)
        ->and($income->fresh()->metadata['annual_raise']['next_date'])->toBe(
            \Illuminate\Support\Carbon::parse($firstRaiseDate)->addYear()->toDateString()
        );

    $this->travelTo(now()->addYear()->addDay());
    $this->artisan('incomes:apply-annual-raises')->assertSuccessful();
    expect((float) $income->fresh()->amount)->toBe(1102.5);
});

test('annual fixed raise updates salary gross and recalculates net pay', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $income = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1166.83,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'meal_allowance' => 0,
            'working_days' => 22,
            'meal_allowance_destination' => 'same',
            'calculated_sa' => 0,
            'calculated_ss' => 165,
            'calculated_irs' => 168.17,
            'annual_raise' => [
                'enabled' => true,
                'type' => 'fixed',
                'value' => 100,
                'next_date' => now()->toDateString(),
            ],
        ],
    ]);

    $this->artisan('incomes:apply-annual-raises')->assertSuccessful();

    expect((float) $income->fresh()->metadata['salary_gross'])->toBe(1600.0)
        ->and((float) $income->fresh()->amount)->toBe(app(PortugueseNetPayCalculator::class)->calculate(1600)['net'])
        ->and((float) $income->fresh()->metadata['calculated_ss'])->toBe(176.0);
});

test('salary bonus calculates net from its editable IRS and social security percentages', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $bonusDate = now()->toDateString();
    $calculator = app(PortugueseNetPayCalculator::class);
    $salaryNet = $calculator->calculate(1500)['net'];
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário Empresa',
        'amount' => $salaryNet,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'meal_allowance' => 0,
            'working_days' => 22,
        ],
    ]);
    $component = Livewire::test(IncomeHub::class)
        ->call('editSalaryBonus', $salary->id)
        ->assertSet('showSalaryBonusModal', true)
        ->set('recBonusGross', 500)
        ->set('recBonusDeductIrs', true)
        ->set('recBonusIrsPercentage', 10)
        ->set('recBonusDeductSocialSecurity', true)
        ->set('recBonusSocialSecurityPercentage', 11)
        ->assertSet('recBonusIrsAmount', 50)
        ->assertSet('recBonusSocialSecurityAmount', 55)
        ->assertSet('recBonusNet', 395)
        ->set('recBonusDate', $bonusDate)
        ->call('saveSalaryBonus')
        ->assertHasNoErrors();

    $bonusIncome = Income::where('workspace_id', $workspace->id)->firstOrFail();

    expect($bonusIncome->description)->toBe('Prémio — Salário Empresa')
        ->and((float) $bonusIncome->amount)->toBe(395.0)
        ->and($bonusIncome->salary_recurring_income_id)->toBe($salary->id)
        ->and($bonusIncome->salary_income_type)->toBe('prize')
        ->and($bonusIncome->received_at->toDateString())->toBe($bonusDate)
        ->and($component->viewData('extraIncomes')->contains('id', $bonusIncome->id))->toBeTrue()
        ->and((float) $salary->fresh()->amount)->toBe((float) $salaryNet)
        ->and($salary->fresh()->metadata['bonus'])->toMatchArray([
            'type' => 'one_off',
            'gross' => 500.0,
            'net' => 395.0,
            'deduct_irs' => true,
            'irs_percentage' => 10.0,
            'irs_amount' => 50.0,
            'deduct_social_security' => true,
            'social_security_percentage' => 11.0,
            'social_security_amount' => 55.0,
            'income_id' => $bonusIncome->id,
        ]);
});

test('salary bonus calculates gross from the entered net and keeps it when deductions change', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Salário Empresa',
        'amount' => 1000, 'day_of_month' => 25, 'is_active' => true, 'source' => 'emprego',
        'frequency' => 'mensal', 'metadata' => ['salary_gross' => 1500],
    ]);

    $component = Livewire::test(IncomeHub::class)->call('editSalaryBonus', $salary->id)
        ->assertSeeHtml('wire:model.live.debounce.300ms="recBonusNet"')
        ->set('recBonusIrsPercentage', 10)->set('recBonusSocialSecurityPercentage', 11)
        ->set('recBonusNet', 395)->assertSet('recBonusGross', 500)
        ->assertSet('recBonusIrsAmount', 50)->assertSet('recBonusSocialSecurityAmount', 55)
        ->set('recBonusDeductIrs', false)->assertSet('recBonusNet', 395)
        ->assertSet('recBonusGross', 443.82)->assertSet('recBonusSocialSecurityAmount', 48.82)
        ->call('saveSalaryBonus')->assertHasNoErrors();

    expect((float) Income::firstOrFail()->amount)->toBe(395.0)
        ->and((float) $salary->fresh()->metadata['bonus']['gross'])->toBe(443.82)
        ->and((float) $salary->fresh()->metadata['bonus']['net'])->toBe(395.0);
    $component->call('editSalaryBonus', $salary->id)->set('recBonusGross', 500)
        ->assertSet('recBonusNet', 445)->call('saveSalaryBonus')->assertHasNoErrors();
    expect((float) Income::firstOrFail()->amount)->toBe(445.0);
    $component->call('editSalaryBonus', $salary->id)->set('recBonusNet', 0)
        ->assertSet('recBonusGross', 0)->call('saveSalaryBonus')->assertHasNoErrors();
    expect(Income::count())->toBe(0);
});

test('salary bonus rejects an impossible net and recalculates it when the rates become valid', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Salário Empresa',
        'amount' => 1000, 'day_of_month' => 25, 'is_active' => true, 'source' => 'emprego',
        'frequency' => 'mensal', 'metadata' => ['salary_gross' => 1500],
    ]);
    $component = Livewire::test(IncomeHub::class)->call('editSalaryBonus', $salary->id)
        ->set('recBonusIrsPercentage', 89)->set('recBonusSocialSecurityPercentage', 11)
        ->set('recBonusNet', 200)->assertHasErrors(['recBonusNet'])
        ->call('saveSalaryBonus')->assertHasErrors(['recBonusNet']);
    expect(Income::count())->toBe(0);
    $component->set('recBonusIrsPercentage', 10)->assertHasNoErrors()
        ->assertSet('recBonusNet', 200)->assertSet('recBonusGross', 253.17)
        ->call('saveSalaryBonus')->assertHasNoErrors();
    expect((float) Income::firstOrFail()->amount)->toBe(200.0);
});

test('salary bonus inversion handles cents and rounding near the maximum gross', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Salário Empresa',
        'amount' => 1000, 'day_of_month' => 25, 'is_active' => true, 'source' => 'emprego',
        'frequency' => 'mensal', 'metadata' => ['salary_gross' => 1500],
    ]);
    $hub = Livewire::test(IncomeHub::class)->call('editSalaryBonus', $salary->id)
        ->set('recBonusIrsPercentage', 10)->set('recBonusSocialSecurityPercentage', 11)
        ->set('recBonusNet', 0.01)->assertSet('recBonusGross', 0.01)
        ->set('recBonusIrsPercentage', 49)->set('recBonusSocialSecurityPercentage', 49)
        ->assertSet('recBonusGross', 0.49)
        ->set('recBonusIrsPercentage', 49.9914)->set('recBonusSocialSecurityPercentage', 49.9994)
        ->set('recBonusNet', 9200)->assertHasNoErrors();
    $gross = (float) $hub->get('recBonusGross');
    expect($gross)->toBeLessThanOrEqual(99999999.99)
        ->and(round($gross - (float) $hub->get('recBonusIrsAmount') - (float) $hub->get('recBonusSocialSecurityAmount'), 2))->toBe(9200.0);
    $hub->call('saveSalaryBonus')->assertHasNoErrors();
    expect((float) Income::firstOrFail()->amount)->toBe(9200.0);
});

test('salary bonus can be saved without deductions and later edited with different settings', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $calculator = app(PortugueseNetPayCalculator::class);
    $salaryNet = $calculator->calculate(1500)['net'];
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com prémio',
        'amount' => $salaryNet,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'meal_allowance' => 0,
            'working_days' => 22,
        ],
    ]);

    $component = Livewire::test(IncomeHub::class)
        ->call('editSalaryBonus', $salary->id)
        ->set('recBonusGross', 500)
        ->set('recBonusDeductIrs', false)
        ->set('recBonusDeductSocialSecurity', false)
        ->assertSet('recBonusNet', 500)
        ->call('saveSalaryBonus')
        ->assertHasNoErrors();

    $salary->refresh();
    $bonusIncome = Income::where('workspace_id', $workspace->id)->firstOrFail();
    expect((float) $salary->amount)->toBe((float) $salaryNet)
        ->and((float) $bonusIncome->amount)->toBe(500.0)
        ->and($salary->metadata['bonus']['deduct_irs'])->toBeFalse()
        ->and($salary->metadata['bonus']['deduct_social_security'])->toBeFalse();

    $component->call('editSalaryBonus', $salary->id)
        ->set('recBonusDeductIrs', true)
        ->set('recBonusIrsPercentage', 10)
        ->set('recBonusDeductSocialSecurity', true)
        ->set('recBonusSocialSecurityPercentage', 8)
        ->assertSet('recBonusNet', 410)
        ->call('saveSalaryBonus')
        ->assertHasNoErrors();

    expect(Income::where('workspace_id', $workspace->id)->count())->toBe(1)
        ->and((float) $bonusIncome->fresh()->amount)->toBe(410.0)
        ->and($salary->fresh()->metadata['bonus']['deduct_irs'])->toBeTrue()
        ->and((float) $salary->fresh()->metadata['bonus']['irs_percentage'])->toBe(10.0)
        ->and((float) $salary->fresh()->metadata['bonus']['social_security_percentage'])->toBe(8.0);

    $component->call('editSalaryBonus', $salary->id)
        ->set('recBonusGross', 0)
        ->call('saveSalaryBonus')
        ->assertHasNoErrors();

    expect(Income::where('workspace_id', $workspace->id)->count())->toBe(0)
        ->and($salary->fresh()->metadata['bonus'])->toBeNull()
        ->and((float) $salary->fresh()->amount)->toBe((float) $salaryNet);
});

test('one-off salary bonus is included in the one-year net estimate', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $calculator = app(PortugueseNetPayCalculator::class);
    $salaryNet = $calculator->calculate(1500)['net'];
    $bonusNet = 395.0;
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com prémio anual',
        'amount' => $salaryNet,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'meal_allowance' => 0,
            'working_days' => 22,
        ],
    ]);
    $component = Livewire::test(IncomeHub::class)
        ->call('editSalaryBonus', $salary->id)
        ->set('recBonusGross', 500)
        ->set('recBonusDeductIrs', true)
        ->set('recBonusIrsPercentage', 10)
        ->set('recBonusDeductSocialSecurity', true)
        ->set('recBonusSocialSecurityPercentage', 11)
        ->call('saveSalaryBonus')
        ->assertHasNoErrors();

    $salary->refresh();
    $incomeCard = $component->viewData('fixedIncomes')->firstWhere('id', $salary->id);
    $expectedAnnualNet = round(($salaryNet * 12) + ($salaryNet * 2) + $bonusNet, 2);

    expect((float) $salary->amount)->toBe($salaryNet)
        ->and((float) $incomeCard->annual_net_estimate)->toBe($expectedAnnualNet)
        ->and(Income::where('workspace_id', $workspace->id)->count())->toBe(1);
});

test('extra income added from a salary contract is linked and counted for the full year', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário Empresa',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['salary_gross' => 1500],
    ]);
    $receivedDate = now()->startOfYear()->addMonths(2)->toDateString();

    $component = Livewire::test(IncomeHub::class)
        ->call('openExtraModal', $salary->id)
        ->assertSet('extraSalaryId', $salary->id)
        ->set('description', 'Serviço técnico')
        ->set('serviceUnitAmount', 125)
        ->set('serviceQuantity', 2)
        ->assertSet('amount', 250)
        ->set('received_at', $receivedDate)
        ->call('saveExtra')
        ->assertHasNoErrors();

    $extra = Income::where('description', 'Serviço técnico')->firstOrFail();
    $component->call('openSalaryIncomeHistory', $salary->id)
        ->assertSet('salaryIncomeHistoryId', $salary->id)
        ->assertSee('Serviço técnico')
        ->assertSee('Serviço extra')
        ->assertSee('2 × 125,00')
        ->assertSee('250,00');

    expect($extra->salary_recurring_income_id)->toBe($salary->id)
        ->and($extra->salary_income_type)->toBe('service')
        ->and((float) $extra->service_unit_amount)->toBe(125.0)
        ->and($extra->service_quantity)->toBe(2)
        ->and((float) $extra->amount)->toBe(250.0)
        ->and($extra->added_to_salary)->toBeTrue()
        ->and($component->viewData('salaryExtraIncomes')->contains('id', $extra->id))->toBeTrue();
});

test('salary service is added to the next month payment and its performed quantity is editable', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-11-05 10:00:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta salário',
            'type' => 'corrente',
            'balance' => 100,
            'currency' => 'EUR',
        ]);

        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Salário Empresa',
            'amount' => 1200,
            'bank_account_id' => $account->id,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [],
        ]);

        $component = Livewire::test(IncomeHub::class)
            ->call('openExtraModal', $salary->id)
            ->set('description', 'Serviço deste mês')
            ->set('serviceUnitAmount', 125)
            ->set('serviceQuantity', 2)
            ->call('saveExtra')
            ->assertSee('Serviços extra a receber no próximo salário')
            ->assertHasNoErrors();

        $extra = Income::where('description', 'Serviço deste mês')->firstOrFail();
        expect($extra->added_to_salary)->toBeTrue()
            ->and((float) $salary->fresh()->amount)->toBe(1200.0)
            ->and((float) $component->viewData('projectedSalaryNetTotal'))->toBe(1200.0);

        Livewire::test(IncomeHub::class)
            ->call('openSalaryIncomeHistory', $salary->id)
            ->call('editSalaryExtraIncome', $extra->id)
            ->assertSet('serviceQuantity', 2)
            ->set('serviceQuantity', 3)
            ->call('saveExtra')
            ->assertHasNoErrors();

        expect((int) $extra->fresh()->service_quantity)->toBe(3)
            ->and((float) $extra->fresh()->amount)->toBe(375.0);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);
        $novemberPayment = $salary->salaryPayments()->where('payment_month', 11)->firstOrFail();
        expect($novemberPayment->status)->toBe('pending')
            ->and((float) $novemberPayment->net_received)->toBe(1200.0)
            ->and((float) $account->fresh()->balance)->toBe(100.0);

        \Illuminate\Support\Carbon::setTestNow('2026-12-25 08:45:00');
        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);
        $decemberPayment = $salary->salaryPayments()->where('payment_month', 12)->firstOrFail();
        expect($decemberPayment->status)->toBe('paid')
            ->and((float) $decemberPayment->other_complements)->toBe(375.0)
            ->and((float) $decemberPayment->net_received)->toBe(1575.0)
            ->and((float) $decemberPayment->bank_balance_amount)->toBe(1575.0)
            ->and((float) $account->fresh()->balance)->toBe(1675.0);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 0.')->assertExitCode(0);
        expect((float) $account->fresh()->balance)->toBe(1675.0);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('salary contract history includes all years and excludes entries linked to other salaries', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato A',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [],
    ]);
    $otherSalary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato B',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [],
    ]);

    foreach ([
        ['description' => 'Entrada deste ano', 'amount' => 125, 'date' => now()->startOfYear()->addMonth()->toDateString(), 'salary' => $salary],
        ['description' => 'Prémio do ano passado', 'amount' => 75, 'date' => now()->subYear()->toDateString(), 'salary' => $salary],
        ['description' => 'Entrada de outro contrato', 'amount' => 300, 'date' => now()->toDateString(), 'salary' => $otherSalary],
    ] as $entry) {
        Income::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $entry['salary']->id,
            'description' => $entry['description'],
            'amount' => $entry['amount'],
            'currency' => 'EUR',
            'received_at' => $entry['date'],
            'type' => 'Extra',
            'source' => 'emprego',
            'frequency' => 'pontual',
        ]);
    }

    $history = Livewire::test(IncomeHub::class)
        ->assertSee('Receitas extra e prémios · '.now()->year)
        ->assertSee('Serviços extra')
        ->assertSee('Adicionar serviço')
        ->assertSee('Prémios')
        ->assertSee('Configurar prémio')
        ->assertSee('125,00')
        ->call('openSalaryIncomeHistory', $salary->id)
        ->assertSee('Entrada deste ano')
        ->assertSee('Prémio do ano passado');

    $historyDescriptions = $history->viewData('salaryIncomeHistory')
        ->pluck('description')
        ->all();

    expect($historyDescriptions)->toContain('Entrada deste ano')
        ->and($historyDescriptions)->toContain('Prémio do ano passado')
        ->and($historyDescriptions)->not->toContain('Entrada de outro contrato');
});

test('received salary bonus contributes to the current month only when received this month and once to annual totals', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato de trabalho',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [],
    ]);

    foreach ([
        ['description' => 'Prémio recebido noutro mês', 'amount' => 100, 'received_at' => now()->startOfYear()->addMonth()->toDateString()],
        ['description' => 'Prémio recebido este mês', 'amount' => 70, 'received_at' => now()->toDateString()],
        ['description' => 'Prémio do ano anterior', 'amount' => 50, 'received_at' => now()->subYear()->toDateString()],
    ] as $bonus) {
        Income::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $salary->id,
            'description' => $bonus['description'],
            'amount' => $bonus['amount'],
            'currency' => 'EUR',
            'received_at' => $bonus['received_at'],
            'type' => 'Extra',
            'source' => 'emprego',
            'frequency' => 'pontual',
        ]);
    }

    $component = Livewire::test(IncomeHub::class);
    $contractExtras = $component->viewData('salaryExtraIncomes')
        ->where('salary_recurring_income_id', $salary->id);
    $receivedThisMonth = $component->viewData('extraIncomes')
        ->where('salary_recurring_income_id', $salary->id);

    expect($receivedThisMonth->sum(fn ($income) => (float) $income->amount))->toBe(70.0)
        ->and($contractExtras->filter(fn ($income) => $income->received_at->year === now()->year)
            ->sum(fn ($income) => (float) $income->amount))->toBe(170.0)
        ->and((float) $component->viewData('totalMonthly'))->toBe(1270.0);
});

test('existing unlinked extra can be associated with an employment contract', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato existente',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [],
    ]);
    $extra = Income::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Prémio antigo',
        'amount' => 180,
        'currency' => 'EUR',
        'received_at' => now()->toDateString(),
        'type' => 'Extra',
        'source' => 'emprego',
        'frequency' => 'pontual',
    ]);

    Livewire::test(IncomeHub::class)
        ->assertSee('Outras entradas extra')
        ->call('associateExtraWithSalary', $extra->id, (string) $salary->id)
        ->assertHasNoErrors();

    expect($extra->fresh()->salary_recurring_income_id)->toBe($salary->id);
});

test('salary contract exposes a dedicated bonus button that opens the bonus section', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário',
        'amount' => 1200,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'meal_allowance' => 0,
        ],
    ]);

    Livewire::test(IncomeHub::class)
        ->assertSee('Prémio')
        ->assertSeeInOrder(['Rendimentos Fixos', 'Rendimentos por Categorias', 'Contratos de Trabalho (Salários)'])
        ->call('editSalaryBonus', $salary->id)
        ->assertDispatched('modal-show-salary-bonus')
        ->assertSee('Prémio do contrato')
        ->assertSee('Valor do prémio')
        ->assertSee('Descontar IRS')
        ->assertSee('Descontar Segurança Social')
        ->assertSet('editingFixedId', null)
        ->assertSet('salaryBonusId', $salary->id)
        ->assertSet('showSalaryBonusModal', true)
        ->assertSet('recBonusType', 'none');
});

test('salary contract saves professional tax and benefit details and exposes its detail tabs', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    Livewire::test(IncomeHub::class)
        ->call('newEmployment')
        ->set('recDescription', 'Empresa Teste')
        ->set('recPosition', 'Analista')
        ->set('recDepartment', 'Financeiro')
        ->set('recSalaryGross', 1800)
        ->set('recDay', 25)
        ->set('recStartDate', '2026-01-01')
        ->set('recAnnualPayments', 14)
        ->set('recDuodecimosPercentage', 50)
        ->set('recOtherComplements', 100)
        ->set('recTaxRegion', 'madeira')
        ->set('recHealthInsurance', 'Plano de saúde')
        ->set('recExpenseAllowance', 75)
        ->set('recAdditionalBenefits', 'Passe de transporte')
        ->set('recNotes', 'Revisão anual em janeiro')
        ->call('saveEmployment')
        ->assertHasNoErrors();

    $salary = RecurringIncome::where('workspace_id', $workspace->id)->firstOrFail();
    expect($salary->metadata)->toMatchArray([
        'position' => 'Analista',
        'department' => 'Financeiro',
        'tax_region' => 'madeira',
        'annual_payments' => 14,
        'duodecimos_percentage' => 50,
        'health_insurance' => 'Plano de saúde',
        'expense_allowance' => 75,
        'additional_benefits' => 'Passe de transporte',
    ])->and($salary->notes)->toBe('Revisão anual em janeiro');

    Livewire::test(IncomeHub::class)
        ->call('openSalaryDetails', $salary->id)
        ->assertSee('Visão geral')
        ->assertSee('Salário')
        ->call('setSalaryDetailsTab', 'professional')
        ->assertSet('salaryDetailsTab', 'professional')
        ->call('setSalaryDetailsTab', 'benefits')
        ->assertSet('salaryDetailsTab', 'benefits');
});

test('salary contract history button opens all monthly payments for editing', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário da MIND',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['salary_gross' => 1600],
    ]);
    foreach ([9, 10] as $month) {
        SalaryPayment::create([
            'recurring_income_id' => $salary->id,
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'payment_month' => $month,
            'payment_year' => 2026,
            'salary_base_gross' => 1600,
            'allowances_duodecimos' => 0,
            'other_complements' => 0,
            'social_security' => 176,
            'irs' => 0,
            'other_deductions' => 0,
            'meal_allowance' => 0,
            'net_received' => 1300,
            'bank_balance_amount' => 0,
            'status' => 'paid',
            'is_automatic' => true,
        ]);
    }

    Livewire::test(IncomeHub::class)
        ->assertSee('Ver histórico de salários')
        ->call('openSalaryPaymentHistory', $salary->id)
        ->assertSet('salaryPaymentHistoryContractId', $salary->id)
        ->assertSet('salaryDetailsId', null)
        ->assertSee('O que são os duodécimos?')
        ->assertSee('Subsídio de alimentação')
        ->assertSee('setembro 2026')
        ->assertSee('outubro 2026')
        ->assertSee('Editar valores');
});

test('salary payments cannot be added manually', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário de teste',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => ['salary_gross' => 1600],
    ]);

    Livewire::test(IncomeHub::class)
        ->call('openSalaryPaymentForm')
        ->call('saveSalaryPayment')
        ->assertDispatched('toast', variant: 'error', text: 'Não é possível adicionar pagamentos. São criados automaticamente.');

    expect($salary->salaryPayments()->count())->toBe(0);
});

test('salary payment is generated pending before due date and automatically paid on the due date', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-11-05 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta salário automática',
            'type' => 'corrente',
            'balance' => 100,
            'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'description' => 'Salário automático',
            'amount' => 1324,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1600],
        ]);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);
        $payment = $salary->salaryPayments()->firstOrFail();
        expect($payment->is_automatic)->toBeTrue()
            ->and($payment->status)->toBe('pending')
            ->and($payment->paid_at)->toBeNull()
            ->and((float) $account->fresh()->balance)->toBe(100.0);

        $details = Livewire::test(IncomeHub::class)
            ->call('openSalaryDetails', $salary->id)
            ->call('setSalaryDetailsTab', 'payments')
            ->assertSee('Automático')
            ->assertSee('Pendente')
            ->assertDontSee('Adicionar pagamento')
            ->assertDontSee('Marcar pago')
            ->call('openSalaryPaymentForm', $payment->id)
            ->set('salaryPaymentForm.net_received', 1400)
            ->call('saveSalaryPayment')
            ->assertHasNoErrors();

        \Illuminate\Support\Carbon::setTestNow('2026-11-25 08:45:00');
        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);

        expect($payment->fresh()->status)->toBe('paid')
            ->and($payment->fresh()->paid_at->toDateString())->toBe('2026-11-25')
            ->and((float) $payment->fresh()->net_received)->toBe(1400.0)
            ->and((float) $payment->fresh()->bank_balance_amount)->toBe(1400.0)
            ->and((float) $account->fresh()->balance)->toBe(1500.0);
        $details->call('setSalaryDetailsTab', 'overview')
            ->call('setSalaryDetailsTab', 'payments')
            ->assertSee('Pago');
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('opening salary history catches up an overdue automatic payment', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-11-01 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta salário automática',
            'type' => 'corrente',
            'balance' => 100,
            'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'description' => 'Salário automático',
            'amount' => 1324,
            'day_of_month' => 2,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1600, 'start_date' => '2026-11-01'],
        ]);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);
        $payment = $salary->salaryPayments()->firstOrFail();
        expect($payment->status)->toBe('pending')
            ->and((float) $account->fresh()->balance)->toBe(100.0);

        $salary->update(['metadata' => ['salary_gross' => 1600, 'start_date' => '2026-11-11']]);
        \Illuminate\Support\Carbon::setTestNow('2026-11-05 23:15:00');
        Livewire::test(IncomeHub::class)
            ->call('openSalaryDetails', $salary->id)
            ->call('setSalaryDetailsTab', 'payments')
            ->assertSee('Pago')
            ->assertDontSee('Pendente');

        expect($payment->fresh()->status)->toBe('paid')
            ->and($payment->fresh()->paid_at->toDateString())->toBe('2026-11-02')
            ->and((float) $account->fresh()->balance)->toBe(1424.0);

        Livewire::test(IncomeHub::class)->call('openSalaryDetails', $salary->id);
        expect((float) $account->fresh()->balance)->toBe(1424.0);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('opening salary history records the overdue prorated first month', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-12-05 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);

        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Salário com primeiro mês proporcional',
            'amount' => 1298.11,
            'day_of_month' => 26,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'salary_gross' => 1200,
                'meal_allowance' => 10.46,
                'start_date' => '2026-11-16',
            ],
        ]);

        Livewire::test(IncomeHub::class)
            ->call('openSalaryPaymentHistory', $salary->id);

        $novemberPayment = $salary->salaryPayments()
            ->where('payment_year', 2026)
            ->where('payment_month', 11)
            ->firstOrFail();
        $decemberPayment = $salary->salaryPayments()
            ->where('payment_year', 2026)
            ->where('payment_month', 12)
            ->firstOrFail();
        $expectedPayroll = app(PortugueseNetPayCalculator::class)->calculateEmployment([
            'salary_gross' => 600,
            'working_days' => 11,
            'meal_allowance' => 10.46,
        ], 0);

        expect($novemberPayment->status)->toBe('paid')
            ->and($novemberPayment->paid_at->toDateString())->toBe('2026-11-26')
            ->and((float) $novemberPayment->salary_base_gross)->toBe(600.0)
            ->and((float) $novemberPayment->social_security)->toBe((float) $expectedPayroll['social_security'])
            ->and((float) $novemberPayment->irs)->toBe((float) $expectedPayroll['irs'])
            ->and((float) $novemberPayment->meal_allowance)->toBe(115.06)
            ->and((float) $novemberPayment->net_received)->toBe(round(
                max(0, $expectedPayroll['gross'] - $expectedPayroll['social_security'] - $expectedPayroll['irs']),
                2
            ))
            ->and($novemberPayment->notes)->toContain('15 de 30 dias do mês')
            ->and($novemberPayment->notes)->toContain('(11 dias úteis)')
            ->and($decemberPayment->status)->toBe('pending')
            ->and($salary->salaryPayments()->count())->toBe(5);

        Livewire::test(IncomeHub::class)->call('openSalaryPaymentHistory', $salary->id);
        expect($salary->salaryPayments()->count())->toBe(5);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('opening salary history preserves a manually recorded first-month payment', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-12-05 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);

        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Salário com pagamento manual',
            'amount' => 1298.11,
            'day_of_month' => 26,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'salary_gross' => 1200,
                'start_date' => '2026-11-16',
            ],
        ]);
        $manualPayment = SalaryPayment::create([
            'recurring_income_id' => $salary->id,
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'payment_month' => 11,
            'payment_year' => 2026,
            'salary_base_gross' => 500,
            'net_received' => 450,
            'paid_at' => '2026-11-26',
            'status' => 'paid',
            'is_automatic' => false,
        ]);

        Livewire::test(IncomeHub::class)
            ->call('openSalaryPaymentHistory', $salary->id);

        expect((float) $manualPayment->fresh()->salary_base_gross)->toBe(500.0)
            ->and((float) $manualPayment->fresh()->net_received)->toBe(450.0)
            ->and($manualPayment->fresh()->is_automatic)->toBeFalse()
            ->and($salary->salaryPayments()->where('payment_month', 11)->count())->toBe(1);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('monthly meal allowance follows holidays and calendar vacations without changing paid or manual payments', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Contrato com dias úteis',
        'amount' => 1067.99,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1200,
            'start_date' => '2026-11-16',
            'meal_allowance' => 10.46,
            'working_days' => 22,
            'calculated_sa' => 230.12,
            'meal_allowance_destination' => 'meal_card',
        ],
    ]);
    $noStartDate = clone $salary;
    $metadataWithoutStart = $salary->metadata;
    unset($metadataWithoutStart['start_date']);
    $noStartDate->metadata = $metadataWithoutStart;
    expect(app(MealAllowanceWorkingDays::class)->dates($noStartDate, now())->count())->toBe(20)
        ->and(app(MealAllowanceWorkingDays::class)->dates($noStartDate, \Illuminate\Support\Carbon::parse('2026-07-01'))->count())->toBe(23);
    $paid = SalaryPayment::create([
        'recurring_income_id' => $salary->id,
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'payment_year' => 2026,
        'payment_month' => 11,
        'meal_allowance' => 219.66,
        'net_received' => 533.99,
        'status' => 'paid',
        'paid_at' => '2026-11-26',
        'is_automatic' => false,
        'meal_allowance_manual_override' => true,
    ]);

    $component = Livewire::test(IncomeHub::class)->call('openSalaryPaymentHistory', $salary->id);
    $december = $salary->salaryPayments()->where('payment_year', 2026)->where('payment_month', 12)->firstOrFail();
    $january = $salary->salaryPayments()->where('payment_year', 2027)->where('payment_month', 1)->firstOrFail();
    $february = $salary->salaryPayments()->where('payment_year', 2027)->where('payment_month', 2)->firstOrFail();
    $march = $salary->salaryPayments()->where('payment_year', 2027)->where('payment_month', 3)->firstOrFail();
    expect((float) $december->meal_allowance)->toBe(209.2)
        ->and((float) $january->meal_allowance)->toBe(209.2)
        ->and((float) $march->meal_allowance)->toBe(230.12);

    $vacation = CalendarVacation::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'start_date' => '2026-12-30',
        'end_date' => '2027-01-05',
    ]);
    CalendarVacation::create([
        'workspace_id' => $workspace->id,
        'user_id' => User::factory()->create()->id,
        'start_date' => '2026-12-03',
        'end_date' => '2026-12-04',
    ]);
    CalendarVacation::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'start_date' => '2027-02-01',
        'end_date' => '2027-02-28',
    ]);
    $component->call('openSalaryPaymentHistory', $salary->id);
    expect((float) $december->fresh()->meal_allowance)->toBe(188.28)
        ->and((float) $december->fresh()->net_received)->toBe(1256.27)
        ->and((float) $january->fresh()->meal_allowance)->toBe(188.28)
        ->and((float) $february->fresh()->meal_allowance)->toBe(0.0)
        ->and((float) $paid->fresh()->meal_allowance)->toBe(219.66);
    $component->assertSee('10,46 € × 18 dias')
        ->assertSee('10,46 € × 0 dias')
        ->assertSee('23 − 3 − 2 = 18 dias')
        ->assertSee('21 − 1 − 2 = 18 dias')
        ->assertSee('20 − 0 − 20 = 0 dias')
        ->assertSee('01/12/2026 · Restauração da Independência')
        ->assertSee('08/12/2026 · Imaculada Conceição')
        ->assertSee('25/12/2026 · Natal')
        ->assertSee('30/12/2026, 31/12/2026')
        ->assertSee('01/01/2027 · Ano Novo')
        ->assertSee('04/01/2027, 05/01/2027')
        ->assertSee('Dias coincidentes são descontados apenas uma vez.')
        ->assertSee('Valor registado: 219,66 €.')
        ->assertSee('não reconstrói o cálculo original deste pagamento.');
    $januaryBreakdown = $component->viewData('salaryPaymentHistoryPayments')
        ->firstWhere('id', $january->id)->meal_working_days_breakdown;
    $novemberBreakdown = $component->viewData('salaryPaymentHistoryPayments')
        ->firstWhere('id', $paid->id)->meal_working_days_breakdown;
    expect($januaryBreakdown['holidays'])->toHaveCount(1)
        ->and($januaryBreakdown['vacation_dates'])->toBe(['2027-01-04', '2027-01-05'])
        ->and($novemberBreakdown['weekdays'])->toBe(11)
        ->and($novemberBreakdown['working_dates'])->toHaveCount(11);

    $january->update(['meal_allowance' => 60, 'meal_allowance_manual_override' => true]);
    $vacation->delete();
    $component->call('openSalaryPaymentHistory', $salary->id);
    expect((float) $december->fresh()->meal_allowance)->toBe(209.2)
        ->and((float) $january->fresh()->meal_allowance)->toBe(60.0)
        ->and((float) $paid->fresh()->meal_allowance)->toBe(219.66);
    $component->assertSee('Valor registado: 60,00 €.')
        ->assertSee('não reconstrói o cálculo original deste pagamento.');

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-26 10:00:00'));
    app(SalaryPaymentAutomationService::class)->processSalaryPayment($salary);
    expect($december->fresh()->status)->toBe('paid')
        ->and($december->fresh()->paid_at->toDateString())->toBe('2026-12-26')
        ->and((float) $december->fresh()->meal_allowance)->toBe(209.2)
        ->and((float) $december->fresh()->net_received)->toBe(1277.19);
});

test('paid first-month meal allowance remains unchanged after calendar vacations change', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 10:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Conta salário',
        'type' => 'corrente',
        'balance' => 100,
        'currency' => 'EUR',
    ]);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'bank_account_id' => $account->id,
        'description' => 'Primeiro mês com férias',
        'amount' => 1000,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1200,
            'start_date' => '2026-12-07',
            'meal_allowance' => 10.46,
            'working_days' => 22,
            'meal_allowance_destination' => 'meal_card',
        ],
    ]);
    $vacation = CalendarVacation::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-23',
    ]);

    $automation = app(SalaryPaymentAutomationService::class);
    $automation->processSalaryPayment($salary);
    $payment = $salary->salaryPayments()->firstOrFail();
    $balance = (float) $account->fresh()->balance;
    expect($payment->status)->toBe('paid')
        ->and((float) $payment->meal_allowance)->toBe(146.44)
        ->and($payment->notes)->toContain('(14 dias úteis)');

    $vacation->delete();
    $automation->processSalaryPayment($salary);
    expect((float) $payment->fresh()->meal_allowance)->toBe(146.44)
        ->and((float) $account->fresh()->balance)->toBe($balance);
});

test('meal allowance paid to a bank uses working days and is credited only once', function (bool $initiallyPending) {
    $this->travelTo(\Illuminate\Support\Carbon::parse($initiallyPending ? '2026-12-05 10:00:00' : '2026-12-26 10:00:00'));
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'name' => 'Conta salário e alimentação',
        'type' => 'corrente',
        'balance' => 0,
        'currency' => 'EUR',
    ]);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'bank_account_id' => $account->id,
        'description' => 'Salário com alimentação no banco',
        'amount' => 1220,
        'day_of_month' => 26,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1200,
            'start_date' => '2026-12-01',
            'meal_allowance' => 10,
            'working_days' => 22,
            'calculated_sa' => 220,
            'meal_allowance_destination' => 'bank',
            'meal_bank_account_id' => $account->id,
        ],
    ]);

    $automation = app(SalaryPaymentAutomationService::class);
    $automation->processSalaryPayment($salary);
    $payment = $salary->salaryPayments()->firstOrFail();
    if ($initiallyPending) {
        expect($payment->status)->toBe('pending')
            ->and((float) $account->fresh()->balance)->toBe(0.0);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-26 10:00:00'));
        $automation->processSalaryPayment($salary);
        $payment->refresh();
    }
    expect((float) $payment->meal_allowance)->toBe(200.0)
        ->and((float) $payment->bank_balance_amount)->toBe(1000.0)
        ->and((float) $payment->meal_allowance_bank_balance_amount)->toBe(200.0)
        ->and((float) $account->fresh()->balance)->toBe(1200.0);

    Livewire::test(IncomeHub::class)
        ->call('openSalaryPaymentHistory', $salary->id)
        ->call('openSalaryPaymentForm', $payment->id)
        ->call('saveSalaryPayment')
        ->assertHasNoErrors();
    $automation->processSalaryPayment($salary);
    expect((float) $account->fresh()->balance)->toBe(1200.0);
})->with([true, false]);

test('manual meal allowance and payment destination persist without counting as card credits', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-12-05 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta salário e subsídio',
            'type' => 'corrente',
            'balance' => 0,
            'currency' => 'EUR',
        ]);

        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'description' => 'Salário com subsídio configurado no cartão',
            'amount' => 1298.11,
            'day_of_month' => 26,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'salary_gross' => 1200,
                'calculated_sa' => 230.12,
                'meal_allowance' => 10.46,
                'meal_allowance_destination' => 'meal_card',
                'working_days' => 22,
                'start_date' => '2026-11-16',
            ],
        ]);
        RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Salário com subsídio transferido',
            'amount' => 1000,
            'day_of_month' => 26,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'salary_gross' => 1000,
                'calculated_sa' => 50,
                'meal_allowance_destination' => 'bank',
            ],
        ]);

        $component = Livewire::test(IncomeHub::class)
            ->call('openSalaryPaymentHistory', $salary->id);
        $novemberPayment = $salary->salaryPayments()
            ->where('payment_year', 2026)
            ->where('payment_month', 11)
            ->firstOrFail();

        $component->call('openSalaryPaymentForm', $novemberPayment->id)
            ->set('salaryPaymentForm.meal_allowance', 219.66)
            ->set('salaryPaymentForm.meal_allowance_destination', 'bank:'.$account->id)
            ->call('saveSalaryPayment')
            ->assertHasNoErrors()
            ->call('openSalaryPaymentHistory', $salary->id);

        $novemberPayment->refresh();
        $decemberPayment = $salary->salaryPayments()
            ->where('payment_year', 2026)
            ->where('payment_month', 12)
            ->firstOrFail();
        $januaryPayment = $salary->salaryPayments()
            ->where('payment_year', 2027)
            ->where('payment_month', 1)
            ->firstOrFail();
        $salaryHistoryPayments = $component->viewData('projectedSalaryHistoryPayments');
        $receivedCardPayments = $component->viewData('receivedMealCardPayments');
        $receivedSalaryPayments = $component->viewData('receivedSalaryPayments');

        expect((float) $novemberPayment->meal_allowance)->toBe(219.66)
            ->and($novemberPayment->meal_allowance_destination)->toBe('bank')
            ->and($novemberPayment->meal_allowance_manual_override)->toBeTrue()
            ->and((float) $novemberPayment->meal_allowance_bank_balance_amount)->toBe(219.66)
            ->and($salaryHistoryPayments->contains('id', $novemberPayment->id))->toBeTrue()
            ->and($salaryHistoryPayments->contains('id', $decemberPayment->id))->toBeFalse()
            ->and($salaryHistoryPayments->count())->toBe(1)
            ->and($receivedCardPayments->count())->toBe(0)
            ->and((float) $component->viewData('receivedMealAllowanceTotal'))->toBe(0.0)
            ->and($receivedSalaryPayments->count())->toBe(1)
            ->and((float) $component->viewData('receivedSalaryTotal'))->toBe(753.65)
            ->and((float) $component->viewData('projectedMealAllowanceTotal'))->toBe(230.12)
            ->and($component->viewData('projectedMealCardContracts')->pluck('id')->all())->toBe([$salary->id]);
        $component->assertSee('Carregado até à data')
            ->assertSee('Carregamentos confirmados')
            ->assertSee('Total recebido')
            ->assertSee('Registos de salário')
            ->assertSee('Ainda não existem pagamentos pagos destinados ao cartão-refeição.')
            ->assertDontSeeHtml('wire:key="meal-card-history-payment-'.$decemberPayment->id.'"')
            ->assertSeeHtml('wire:key="salary-card-history-payment-'.$novemberPayment->id.'"')
            ->assertDontSeeHtml('wire:key="salary-card-history-payment-'.$decemberPayment->id.'"');

        $expectedTotal = round(
            (float) $novemberPayment->salary_base_gross
                + (float) $novemberPayment->allowances_duodecimos
                + (float) $novemberPayment->other_complements
                - (float) $novemberPayment->social_security
                - (float) $novemberPayment->irs
                - (float) $novemberPayment->other_deductions
                + (float) $novemberPayment->meal_allowance,
            2
        );
        $component->assertSee(number_format($expectedTotal, 2, ',', ' ').' €');

        $expectedCardPaymentTotal = round(
            (float) $decemberPayment->salary_base_gross
                + (float) $decemberPayment->allowances_duodecimos
                + (float) $decemberPayment->other_complements
                - (float) $decemberPayment->social_security
                - (float) $decemberPayment->irs
                - (float) $decemberPayment->other_deductions
                + (float) $decemberPayment->meal_allowance,
            2
        );
        $component->assertSee(number_format($expectedCardPaymentTotal, 2, ',', ' ').' €');

        $decemberPayment->update(['status' => 'paid']);
        $component->call('$refresh')
            ->assertSeeHtml('wire:key="meal-card-history-payment-'.$decemberPayment->id.'"')
            ->assertDontSeeHtml('wire:key="meal-card-history-payment-'.$januaryPayment->id.'"')
            ->assertDontSeeHtml('wire:key="meal-card-history-payment-'.$novemberPayment->id.'"');
        expect($component->viewData('receivedMealCardPayments'))->toHaveCount(1)
            ->and((float) $component->viewData('receivedMealAllowanceTotal'))->toBe((float) $decemberPayment->meal_allowance);
        $decemberPayment->update(['status' => 'pending']);

        $novemberPayment->update(['status' => 'pending']);
        $component->call('$refresh')
            ->assertSee('Ainda não existem pagamentos salariais pagos.')
            ->assertDontSeeHtml('wire:key="salary-card-history-payment-'.$novemberPayment->id.'"');
        expect($component->viewData('projectedSalaryHistoryPayments'))->toHaveCount(0)
            ->and($salary->salaryPayments()->where('status', 'pending')->count())->toBe(5);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('annual allowance appears as a separate received payment in salary history without counting future payments', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-12-05 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Santander',
            'type' => 'corrente',
            'balance' => 0,
            'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'description' => 'MIND',
            'amount' => 1067.99,
            'day_of_month' => 26,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1200, 'start_date' => '2026-11-16'],
        ]);
        SalaryPayment::create([
            'recurring_income_id' => $salary->id,
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'meal_allowance_destination' => 'bank',
            'meal_allowance_bank_account_id' => $account->id,
            'payment_year' => 2026,
            'payment_month' => 11,
            'salary_base_gross' => 600,
            'social_security' => 66,
            'irs' => 0.01,
            'meal_allowance' => 219.66,
            'net_received' => 533.99,
            'bank_balance_amount' => 533.99,
            'meal_allowance_bank_balance_amount' => 219.66,
            'status' => 'paid',
            'paid_at' => '2026-11-26',
            'is_automatic' => false,
        ]);
        $allowance = Income::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $salary->id,
            'salary_income_type' => 'christmas_allowance',
            'bank_account_id' => $account->id,
            'description' => 'Subsídio de Natal — MIND',
            'amount' => 51.07,
            'currency' => 'EUR',
            'received_at' => '2026-12-02',
            'type' => 'Extra',
            'source' => 'emprego',
            'frequency' => 'pontual',
        ]);
        $future = Income::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $salary->id,
            'salary_income_type' => 'holiday_allowance',
            'bank_account_id' => $account->id,
            'description' => 'Subsídio de férias — MIND',
            'amount' => 100,
            'currency' => 'EUR',
            'received_at' => '2026-12-20',
            'type' => 'Extra',
            'source' => 'emprego',
            'frequency' => 'pontual',
        ]);

        $component = Livewire::test(IncomeHub::class)
            ->call('openSalaryPaymentHistory', $salary->id);
        expect((float) $component->viewData('receivedSalaryTotal'))->toBe(804.72)
            ->and($component->viewData('receivedAnnualAllowances')->pluck('id')->all())->toBe([$allowance->id]);
        $component->assertSee('585,06 €')->assertSee('804,72 €');

        $html = $component->html();
        expect(preg_match('/<tr wire:key="salary-annual-allowance-'.$allowance->id.'".*?<\/tr>/s', $html, $receivedRow))->toBe(1)
            ->and($receivedRow[0])->toContain('Subsídio de Natal', '02/12/2026', '51,07 €', 'aria-label="Recebido"', 'aria-label="Editar valor do subsídio"', 'Santander')
            ->and(preg_match('/<tr wire:key="salary-annual-allowance-'.$future->id.'".*?<\/tr>/s', $html, $futureRow))->toBe(1)
            ->and($futureRow[0])->toContain('Subsídio de férias', '20/12/2026', 'aria-label="Pendente"')
            ->and($futureRow[0])->not->toContain('aria-label="Editar valor do subsídio"')
            ->and(preg_match('/<tr class="[^"]*">(?:(?!<\/tr>).)*dezembro 2026(?:(?!<\/tr>).)*<\/tr>/is', $html, $salaryRow))->toBe(1)
            ->and($salaryRow[0])->not->toContain('51,07 €');

        $component->call('editAnnualAllowance', $allowance->id)
            ->assertSet('annualAllowanceAmount', 51.07)
            ->assertSee('Valor líquido recebido')
            ->set('annualAllowanceAmount', 0)
            ->call('saveAnnualAllowance')
            ->assertHasErrors('annualAllowanceAmount')
            ->set('annualAllowanceAmount', 127.50)
            ->call('saveAnnualAllowance')
            ->assertHasNoErrors()
            ->assertSee('881,15 €')
            ->call('openSalaryPaymentHistory', $salary->id);

        expect((float) $allowance->fresh()->amount)->toBe(127.5)
            ->and((float) $account->fresh()->balance)->toBe(0.0)
            ->and((float) $component->viewData('receivedSalaryTotal'))->toBe(881.15)
            ->and(Income::where('salary_recurring_income_id', $salary->id)->where('salary_income_type', 'christmas_allowance')->count())->toBe(1);
        expect(fn () => $component->call('editAnnualAllowance', $future->id))
            ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('monthly salary payments are created once automatically and balance remains editable', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-11-25 08:45:00');
    try {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Finanças pessoais',
            'owner_id' => $user->id,
            'type' => 'personal',
        ]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);
        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta salário',
            'type' => 'corrente',
            'balance' => 100,
            'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'bank_account_id' => $account->id,
            'description' => 'Salário Empresa',
            'amount' => 1324,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'salary_gross' => 1600,
                'calculated_ss' => 176,
                'calculated_irs' => 100,
                'calculated_sa' => 100,
                'meal_allowance' => 5,
                'working_days' => 20,
            ],
        ]);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 1.')->assertExitCode(0);

        $payment = $salary->salaryPayments()->firstOrFail();
        expect($payment->status)->toBe('paid')
            ->and($payment->is_automatic)->toBeTrue()
            ->and((float) $payment->salary_base_gross)->toBe(1600.0)
            ->and((float) $payment->meal_allowance)->toBe(105.0)
            ->and((float) $payment->bank_balance_amount)->toBe(1329.0)
            ->and((float) $account->fresh()->balance)->toBe(1429.0)
            ->and((float) $account->fresh()->current_balance)->toBe(1429.0);

        $this->artisan('salary:process-monthly-payments')->expectsOutput('Pagamentos salariais criados: 0.')->assertExitCode(0);
        expect($salary->salaryPayments()->count())->toBe(1);

        Livewire::test(IncomeHub::class)
            ->call('openSalaryDetails', $salary->id)
            ->call('setSalaryDetailsTab', 'payments')
            ->assertSee('Automático')
            ->call('openSalaryPaymentForm', $payment->id)
            ->set('salaryPaymentForm.net_received', 1500)
            ->call('saveSalaryPayment')
            ->assertHasNoErrors();

        expect((float) $account->fresh()->balance)->toBe(1600.0)
            ->and((float) $account->fresh()->current_balance)->toBe(1600.0)
            ->and((float) $payment->fresh()->bank_balance_amount)->toBe(1500.0);
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
});

test('annual salary estimate includes the remaining half of partially paid duodecimos', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $calculator = app(PortugueseNetPayCalculator::class);
    $monthlyNet = $calculator->calculate(1625)['net'];
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com duodécimos parciais',
        'amount' => $monthlyNet,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'salary_gross' => 1500,
            'annual_payments' => 14,
            'duodecimos_percentage' => 50,
            'allowances_in_duodecimos' => true,
            'monthly_duodecimos' => 125,
            'holiday_allowance_same_as_salary' => true,
            'christmas_allowance_same_as_salary' => true,
            'meal_allowance' => 0,
        ],
    ]);

    $incomeCard = Livewire::test(IncomeHub::class)
        ->viewData('fixedIncomes')
        ->firstWhere('id', $salary->id);

    expect((float) $incomeCard->annual_net_estimate)
        ->toBe(round(($monthlyNet * 12) + ($calculator->calculate(750)['net'] * 2), 2));
});

test('annual salary estimate includes meal allowance for eleven months in cash or separate card', function () {
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);

    $monthlySalaryNet = app(PortugueseNetPayCalculator::class)->calculate(1500)['net'];
    $mealAllowance = 140.0;
    $cashSalary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com alimentação em dinheiro',
        'amount' => $monthlySalaryNet + $mealAllowance,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_payments' => 12,
            'calculated_sa' => $mealAllowance,
            'salary_gross' => 1500,
        ],
    ]);
    $mealCardSalary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com cartão de alimentação',
        'amount' => $monthlySalaryNet,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
        'metadata' => [
            'annual_payments' => 12,
            'calculated_sa' => $mealAllowance,
            'meal_card_income_id' => 123,
            'salary_gross' => 1500,
        ],
    ]);

    $incomeCards = Livewire::test(IncomeHub::class)->viewData('fixedIncomes');

    expect((float) $incomeCards->firstWhere('id', $cashSalary->id)->annual_net_estimate)
        ->toBe(round(($monthlySalaryNet + $mealAllowance) * 12 - $mealAllowance, 2))
        ->and((float) $incomeCards->firstWhere('id', $mealCardSalary->id)->annual_net_estimate)
        ->toBe(round($monthlySalaryNet * 12 + $mealAllowance * 11, 2));
});

test('salary documents are private and can be previewed downloaded and deleted', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Finanças pessoais',
        'owner_id' => $user->id,
        'type' => 'personal',
    ]);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    $this->actingAs($user);
    $salary = RecurringIncome::create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário com documento',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
    ]);

    $component = Livewire::test(IncomeHub::class)
        ->call('openSalaryDetails', $salary->id)
        ->set('salaryDocumentType', 'payslip')
        ->set('salaryDocumentFile', UploadedFile::fake()->createWithContent('recibo.pdf', '%PDF-1.4 test'))
        ->call('uploadSalaryDocument')
        ->assertHasNoErrors();
    $document = $salary->salaryDocuments()->firstOrFail();
    Storage::disk('local')->assertExists($document->file_path);
    $this->get(route('salary-documents.preview', $document))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $component->call('downloadSalaryDocument', $document->id)
        ->assertFileDownloaded('recibo.pdf')
        ->call('deleteSalaryDocument', $document->id)
        ->assertHasNoErrors();
    expect($salary->salaryDocuments()->count())->toBe(0);
    Storage::disk('local')->assertMissing($document->file_path);
});

test('salary documents and contract details are isolated between workspace users', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::create([
        'name' => 'Empresa partilhada',
        'owner_id' => $owner->id,
        'type' => 'company',
    ]);
    $workspace->users()->attach($member->id, ['role' => 'member']);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();
    $member->forceFill(['current_workspace_id' => $workspace->id])->save();
    $salary = RecurringIncome::create([
        'user_id' => $member->id,
        'workspace_id' => $workspace->id,
        'description' => 'Salário privado',
        'amount' => 1300,
        'day_of_month' => 25,
        'is_active' => true,
        'source' => 'emprego',
        'frequency' => 'mensal',
    ]);
    $filePath = 'salary-documents/'.$workspace->id.'/'.$member->id.'/'.$salary->id.'/receipt.pdf';
    Storage::disk('local')->put($filePath, '%PDF-1.4 private');
    $document = SalaryDocument::create([
        'recurring_income_id' => $salary->id,
        'user_id' => $member->id,
        'workspace_id' => $workspace->id,
        'document_type' => 'payslip',
        'original_name' => 'recibo.pdf',
        'file_path' => $filePath,
        'mime_type' => 'application/pdf',
        'file_size' => 16,
    ]);

    $this->actingAs($owner)
        ->get(route('salary-documents.preview', $document))
        ->assertNotFound();

    Livewire::test(IncomeHub::class)->assertDontSee('Salário privado');
    expect(fn () => Livewire::test(IncomeHub::class)->call('openSalaryDetails', $salary->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});
