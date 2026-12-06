<?php

use App\Livewire\Dashboard;
use App\Livewire\IncomeHub;
use App\Livewire\ManageExpense;
use App\Livewire\MovementsHub;
use App\Livewire\StatementImportHub;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransfer;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PendingStatementSalary;
use App\Models\RecurringIncome;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SalaryPaymentAutomationService;
use App\Services\StatementSalaryImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function statementSalarySetup(): array
{
    $disk = 'statement-'.\Illuminate\Support\Str::uuid();
    Storage::fake($disk);
    config(['livewire.temporary_file_upload.disk' => $disk, 'services.openrouter.api_key' => null]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
    $workspace->users()->updateExistingPivot($user->id, ['role' => 'admin']);
    $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    test()->actingAs($user);
    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Banco',
        'type' => 'corrente', 'currency' => 'EUR', 'balance' => 100, 'include_in_total' => true,
    ]);

    return [$user, $workspace, $account];
}

function statementSalaryContract(User $user, Workspace $workspace, BankAccount $account): RecurringIncome
{
    return RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => false,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'suspended'],
    ]);
}

test('statement salaries associate multiple payments with an existing contract without duplicating reimports', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = statementSalaryContract($user, $workspace, $account);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n03/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;200.00\n";

    $preview = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertHasNoErrors()
        ->assertSet('preview.rows.0.type', 'salary')
        ->assertSet('salaryContractChoice', (string) $contract->id)
        ->assertDontSee('Criar contrato provisório');
    $preview->call('importStatement')->assertHasNoErrors()->assertSet('previewReady', false);

    expect($contract->is_active)->toBeFalse()
        ->and(Income::where('salary_recurring_income_id', $contract->id)->count())->toBe(2)
        ->and((float) $account->fresh()->current_balance)->toBe(600.0);
    $dashboard = Livewire::test(Dashboard::class);
    expect((float) $dashboard->viewData('dashboardBankCardBalance'))->toBe(600.0);
    $incomeHub = Livewire::test(IncomeHub::class);
    expect((float) $incomeHub->viewData('receivedSalaryTotal'))->toBe(500.0)
        ->and((float) $incomeHub->viewData('thisMonthPaidSalaryTotal'))->toBe(500.0)
        ->and((float) $incomeHub->viewData('thisMonthSalaryExtras'))->toBe(0.0)
        ->and((float) $incomeHub->viewData('projectedSalaryNetTotal'))->toBe(0.0);
    $incomeHub->call('openSalaryPaymentHistory', $contract->id)->assertSee('Ordenado importado');
    Livewire::test(MovementsHub::class)->assertSee('Ordenado De Mind')->assertSee('Salário');

    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSet('salaryContractChoice', (string) $contract->id)
        ->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(2)
        ->and(RecurringIncome::where('source', 'emprego')->count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(600.0);
});

test('imported salary suppresses duplicate forecasts and can be moved to another account', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'active'],
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(400.0)
        ->and(app(SalaryPaymentAutomationService::class)->processSalaryPayment($contract))->toBeFalse()
        ->and(SalaryPayment::where('recurring_income_id', $contract->id)->count())->toBe(0);

    $other = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Outra conta',
        'type' => 'corrente', 'currency' => 'EUR', 'balance' => 50, 'include_in_total' => true,
    ]);
    $salary = Income::where('salary_income_type', 'statement_salary')->firstOrFail();
    Livewire::test(MovementsHub::class)->call('editMovement', 'income', $salary->id)
        ->set('editingAccountId', (string) $other->id)->call('saveMovement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(100.0)
        ->and((float) $other->fresh()->current_balance)->toBe(350.0);
});

test('a separate imported payment can coexist with a restored salary forecast', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'active', 'salary_gross' => 1000],
    ]);
    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'salary_recurring_income_id' => $contract->id, 'salary_income_type' => 'statement_salary',
        'description' => 'Ordenado importado', 'amount' => 127.50, 'currency' => 'EUR', 'received_at' => '2026-12-02',
    ]);

    $hub = Livewire::test(IncomeHub::class)
        ->call('openSalaryPaymentHistory', $contract->id)
        ->assertSee('Repor previsão deste mês')
        ->call('restoreCurrentSalaryForecast')
        ->assertDispatched('toast', text: 'Previsão salarial reposta. O ordenado importado mantém-se separado.')
        ->assertDontSee('Repor previsão deste mês')
        ->assertSee('26/12/2026');

    $payment = SalaryPayment::where('recurring_income_id', $contract->id)
        ->where('payment_year', 2026)->where('payment_month', 12)->firstOrFail();
    expect($payment->status)->toBe('pending')
        ->and($payment->paid_at)->toBeNull()
        ->and((float) $account->fresh()->balance)->toBe(100.0)
        ->and((float) $hub->viewData('thisMonthReceived'))->toBe(127.5);

    $hub->call('restoreCurrentSalaryForecast')->assertDispatched('toast', variant: 'error');
    expect(SalaryPayment::where('recurring_income_id', $contract->id)
        ->where('payment_year', 2026)->where('payment_month', 12)->count())->toBe(1);
});

test('a salary forecast cannot be restored on or after the configured payday', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-26 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 26, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'active'],
    ]);
    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'salary_recurring_income_id' => $contract->id, 'salary_income_type' => 'statement_salary',
        'description' => 'Ordenado importado', 'amount' => 127.50, 'currency' => 'EUR', 'received_at' => '2026-12-02',
    ]);

    expect(app(SalaryPaymentAutomationService::class)->restoreCurrentMonthForecast($contract))->toBeFalse()
        ->and(SalaryPayment::where('recurring_income_id', $contract->id)->count())->toBe(0)
        ->and((float) $account->fresh()->balance)->toBe(100.0);
});

test('importing a salary matches an existing contract and prevents duplicate automatic pay', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'active'],
    ]);
    $existing = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'bank_account_id' => $account->id, 'payment_year' => 2026, 'payment_month' => 12,
        'status' => 'paid', 'paid_at' => '2026-12-02', 'net_received' => 300, 'bank_balance_amount' => 300,
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n03/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;200.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSet('salaryContractChoice', (string) $contract->id)
        ->call('importStatement')->assertHasNoErrors();

    expect(Income::where('salary_recurring_income_id', $contract->id)->count())->toBe(1)
        ->and((float) Income::where('salary_recurring_income_id', $contract->id)->firstOrFail()->amount)->toBe(200.0)
        ->and($existing->fresh()->status)->toBe('paid')
        ->and(app(SalaryPaymentAutomationService::class)->processSalaryPayment($contract))->toBeFalse();
});

test('only positive transactions with the specified employer are proposed as salaries', function () {
    $service = app(StatementSalaryImportService::class);
    expect($service->recognizes('Ordenado De Mind - Software Multimedia Industrial, S.a.', 100))->toBeTrue()
        ->and($service->recognizes('Ordenado De Mind - Software Multimedia Industrial, S.a.', -100))->toBeFalse()
        ->and($service->recognizes('Ordenado De Outra Empresa', 100))->toBeFalse();
});

test('a salary without a matching contract is skipped while other movements are imported', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Outra empresa', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 100, 'day_of_month' => 2, 'is_active' => false,
        'metadata' => ['company_name' => 'Outra empresa'],
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n03/12/2026;Cafe;-20.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSee('O ordenado ficará pendente')
        ->assertDontSee('Criar contrato provisório')
        ->call('importStatement')->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'warning');
    expect(RecurringIncome::count())->toBe(1)
        ->and(Income::count())->toBe(0)
        ->and(SalaryPayment::count())->toBe(0)
        ->and(PendingStatementSalary::count())->toBe(1)
        ->and(BankTransfer::count())->toBe(0)
        ->and(Expense::count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(100.0)
        ->and(BankStatementImport::firstOrFail()->transactions_imported)->toBe(1);
});

test('a salary-only statement with no matching contract remains pending without financial records', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSee('O ordenado ficará pendente')
        ->set('preview.rows.0.type', 'transfer')
        ->call('importStatement')->assertDispatched('toast', variant: 'warning');
    expect(RecurringIncome::count())->toBe(0)->and(Income::count())->toBe(0)
        ->and(SalaryPayment::count())->toBe(0)->and(BankTransfer::count())->toBe(0)->and(BankStatementImport::count())->toBe(1)
        ->and(PendingStatementSalary::count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(100.0);
});

test('a pending statement salary suggests the company and is associated only after confirmation', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    foreach ([1, 2] as $_) {
        Livewire::test(StatementImportHub::class)
            ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
            ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    }
    expect(PendingStatementSalary::count())->toBe(1);

    $hub = Livewire::test(IncomeHub::class)
        ->call('newEmployment')->assertSee('Sugestão do extrato:')
        ->assertSee(StatementSalaryImportService::COMPANY)
        ->call('usePendingStatementCompany')->assertSet('recDescription', StatementSalaryImportService::COMPANY)
        ->set('recSalaryGross', 1500)
        ->set('recContractStatus', 'suspended')->set('recDay', 25)
        ->call('saveEmployment')->assertSet('showPendingStatementSalaryPrompt', true)
        ->assertSee('Queres associar os ordenados pendentes');
    expect(RecurringIncome::count())->toBe(0)->and(Income::count())->toBe(0);

    $hub->call('resolvePendingStatementSalaries', true)->assertHasNoErrors();
    $salary = Income::where('salary_income_type', 'statement_salary')->firstOrFail();
    expect($salary->salary_recurring_income_id)->toBe(RecurringIncome::firstOrFail()->id)
        ->and($salary->bank_account_id)->toBe($account->id)
        ->and(PendingStatementSalary::count())->toBe(0)
        ->and((float) $account->fresh()->current_balance)->toBe(400.0);
});

test('scanner review precedes the pending salary association prompt', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    config(['services.openrouter.api_key' => 'fake-test-key']);
    \Illuminate\Support\Facades\Http::fake(['openrouter.ai/*' => \Illuminate\Support\Facades\Http::response([
        'choices' => [['message' => ['content' => json_encode([
            'company' => 'MIND', 'salary_gross' => 1500,
            'company_days_off' => [['date' => '12-24', 'excerpt' => 'Folga a 24 de dezembro']],
        ])]]],
    ])]);

    $hub = Livewire::test(IncomeHub::class)
        ->call('newEmployment')
        ->set('contractScanPhoto', UploadedFile::fake()->image('contrato.jpg'))
        ->call('scanEmploymentContract')
        ->call('saveEmployment')
        ->assertSet('showContractScanReview', true)
        ->assertSet('showPendingStatementSalaryPrompt', false);
    expect(RecurringIncome::count())->toBe(0);

    $hub->set('contractScanSelectedDays', ['0'])
        ->call('confirmContractScanReview')
        ->assertSet('showContractScanReview', false)
        ->assertSet('showPendingStatementSalaryPrompt', true);
    expect(RecurringIncome::count())->toBe(0);
    $hub->call('resolvePendingStatementSalaries', true)->assertHasNoErrors();
    expect(PendingStatementSalary::count())->toBe(0)
        ->and(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1)
        ->and(\App\Models\CalendarVacation::count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(400.0);
});

test('declining association saves the contract while leaving the salary pending', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement');
    Livewire::test(IncomeHub::class)->call('newEmployment')
        ->set('recDescription', 'MIND')->set('recSalaryGross', 1500)
        ->set('recContractStatus', 'suspended')->set('recDay', 25)
        ->call('saveEmployment')->assertSet('showPendingStatementSalaryPrompt', true)
        ->call('resolvePendingStatementSalaries', false)->assertHasNoErrors();

    expect(RecurringIncome::count())->toBe(1)->and(PendingStatementSalary::count())->toBe(1)
        ->and(Income::count())->toBe(0)->and((float) $account->fresh()->current_balance)->toBe(100.0);
});

test('pending salaries are private to the user and removed with their statement import', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement');
    $import = BankStatementImport::firstOrFail();

    auth()->logout();
    $other = User::factory()->create();
    $otherWorkspace = Workspace::factory()->create(['owner_id' => $other->id, 'type' => 'personal']);
    $other->forceFill(['current_workspace_id' => $otherWorkspace->id])->save();
    $this->actingAs($other);
    Livewire::test(IncomeHub::class)->call('newEmployment')
        ->assertDontSee(StatementSalaryImportService::COMPANY)
        ->assertSee('Sem sugestões do extrato.');

    $this->actingAs($user);
    app(\App\Services\BankImportService::class)->deleteImport($import);
    expect(PendingStatementSalary::where('workspace_id', $workspace->id)->count())->toBe(0);
});

test('associating a pending salary requires a decision for an existing forecast', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement');
    $contract = statementSalaryContract($user, $workspace, $account);
    $payment = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2026, 'payment_month' => 12, 'status' => 'pending', 'net_received' => 800,
    ]);
    $hub = Livewire::test(IncomeHub::class)->call('editFixed', $contract->id)
        ->call('saveEmployment')->assertSet('showPendingStatementSalaryPrompt', true)
        ->call('resolvePendingStatementSalaries', true)->assertHasErrors(['pendingStatementSalary']);
    expect(PendingStatementSalary::count())->toBe(1)->and(Income::count())->toBe(0);

    $key = app(StatementSalaryImportService::class)->pendingChoiceKey($payment->fresh());
    $hub->set('pendingStatementSalaryChoices.'.$key, 'replace')
        ->call('resolvePendingStatementSalaries', true)->assertHasNoErrors();
    expect($payment->fresh())->toBeNull()->and(PendingStatementSalary::count())->toBe(0)
        ->and(Income::where('salary_recurring_income_id', $contract->id)->count())->toBe(1);
});

test('an unmatched salary is ignored but the PDF available balance is still applied', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Saldo disponível 420,00€ (com data 6 dez 2026)</p><p>02 dez 2026 D. valor: 02 dez 2026 Ordenado De Mind - Software Multimedia Industrial, S.a. 300,00 400,00</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertSee('O ordenado ficará pendente')
        ->assertSee('pode já incluir este ordenado')
        ->call('importStatement')->assertHasNoErrors()->assertDispatched('toast', variant: 'warning');
    expect(RecurringIncome::count())->toBe(0)->and(Income::count())->toBe(0)
        ->and(SalaryPayment::count())->toBe(0)->and(BankTransfer::count())->toBe(0)
        ->and(PendingStatementSalary::count())->toBe(1)->and((float) $account->fresh()->current_balance)->toBe(420.0);
    Livewire::test(IncomeHub::class)->call('newEmployment')
        ->set('recDescription', 'MIND')->set('recSalaryGross', 1500)
        ->set('recContractStatus', 'suspended')->set('recDay', 25)
        ->call('saveEmployment')->assertSet('showPendingStatementSalaryPrompt', true)
        ->call('resolvePendingStatementSalaries', true)->assertHasNoErrors();
    expect(PendingStatementSalary::count())->toBe(0)
        ->and(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(420.0);
});

test('multiple matching contracts require an explicit choice', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $chosen = statementSalaryContract($user, $workspace, $account);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";

    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSet('salaryContractChoice', '')
        ->call('importStatement')->assertHasErrors(['salaryContractChoice'])
        ->set('salaryContractChoice', (string) $chosen->id)
        ->call('importStatement')->assertHasNoErrors();

    expect(Income::firstOrFail()->salary_recurring_income_id)->toBe($chosen->id)
        ->and(RecurringIncome::count())->toBe(2);
});

test('a client cannot request a new contract during salary import', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->set('salaryContractChoice', 'new')
        ->call('importStatement')->assertHasErrors(['salaryImport']);
    expect(RecurringIncome::count())->toBe(1)->and(Income::count())->toBe(0);
});

test('a Santander PDF previews and imports the detected salary', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>02 dez 2026 D. valor: 02 dez 2026 Ordenado De Mind - Software Multimedia Industrial, S.a. 300,00 400,00</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasNoErrors()->assertSet('preview.rows.0.type', 'salary')
        ->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1);
});

test('the available balance in a Santander statement becomes the account and dashboard balance', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Receita anterior', 'amount' => 80, 'received_at' => '2026-12-02',
    ]);
    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Receita futura', 'amount' => 60, 'received_at' => '2026-12-07',
    ]);
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Saldo disponível 1.234,56€ (com data 6 dez 2026)</p><p>02 dez 2026 D. valor: 02 dez 2026 Ordenado De Mind - Software Multimedia Industrial, S.a. 300,00 400,00</p>');
    $pdf->render();
    $contents = $pdf->output();
    $hub = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $contents))
        ->call('generatePreview')->assertHasNoErrors()->assertSee('1 234,56')
        ->assertSet('statementBalanceAccountId', (string) $account->id)
        ->call('importStatement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(1234.56)
        ->and((float) BankAccount::withCurrentBalanceTotals()->findOrFail($account->id)->current_balance)->toBe(1234.56)
        ->and((float) Livewire::test(Dashboard::class)->viewData('dashboardBankCardBalance'))->toBe(1234.56);
    Livewire::test(\App\Livewire\BancoHub::class)->call('openAccountModal', $account->id)->assertSet('acc_current_balance', 1234.56);

    Income::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'Receita posterior', 'amount' => 50, 'received_at' => '2026-12-06',
    ]);
    Expense::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'title' => 'Despesa posterior', 'description' => 'Despesa posterior', 'amount' => 20, 'spent_at' => '2026-12-06',
    ]);
    expect((float) $account->fresh()->current_balance)->toBe(1264.56)
        ->and((float) Livewire::test(Dashboard::class)->viewData('dashboardBankCardBalance'))->toBe(1264.56);
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $contents))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(1264.56);

    $importId = Income::where('salary_income_type', 'statement_salary')->firstOrFail()->bank_statement_import_id;
    $hub->call('deleteImport', $importId);
    expect((float) $account->fresh()->current_balance)->toBe(1264.56);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00'));
    expect((float) $account->fresh()->current_balance)->toBe(1324.56);
});

test('an older statement cannot overwrite a more recent available balance', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $account->update([
        'statement_available_balance' => 500, 'statement_balance_date' => '2026-12-05',
        'statement_balance_recorded_at' => now(),
        'statement_base_balance' => 100, 'statement_income_watermark' => 0, 'statement_expense_watermark' => 0,
    ]);
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Saldo disponível 200,00€ (com data 2 dez 2026)</p><p>02 dez 2026 D. valor: 02 dez 2026 Ordenado De Mind - Software Multimedia Industrial, S.a. 300,00 200,00</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->call('importStatement')->assertHasErrors(['statementImport']);
    expect((float) $account->fresh()->current_balance)->toBe(500.0)
        ->and(Income::where('salary_income_type', 'statement_salary')->count())->toBe(0);
});

test('a statement with a balance but no movements can update the selected account', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Saldo disponível 0,00€ (com data 6 dez 2026)</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasNoErrors()
        ->assertSet('statementBalanceAccountId', (string) $account->id)
        ->call('importStatement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(0.0)
        ->and((float) Livewire::test(Dashboard::class)->viewData('dashboardBankCardBalance'))->toBe(0.0);
});

test('a statement with conflicting available balances does not update the account', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Saldo disponível 100,00€ (com data 6 dez 2026)</p><p>Saldo disponível 200,00€ (com data 6 dez 2026)</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasErrors(['statementFile']);
    expect((float) $account->fresh()->current_balance)->toBe(100.0)
        ->and($account->fresh()->statement_available_balance)->toBeNull();
});

test('the statement account must be chosen if the IBAN is not matched', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [, , $account] = statementSalarySetup();
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Conta PT50 0000 0000 0000 0000 0000 0</p><p>Saldo disponível -5,00€ (com data 6 dez 2026)</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasNoErrors()->assertSet('statementBalanceAccountId', '')
        ->call('importStatement')->assertHasErrors(['statementBalanceAccountId'])
        ->set('statementBalanceAccountId', (string) $account->id)
        ->call('importStatement')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(-5.0);
});

test('the statement IBAN selects the correct account for the dashboard', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $other] = statementSalarySetup();
    $account = BankAccount::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Segunda conta',
        'type' => 'corrente', 'currency' => 'EUR', 'balance' => 80, 'include_in_total' => true,
        'iban' => 'PT50000000000000000000000',
    ]);
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>Conta PT50 0000 0000 0000 0000 0000 0</p><p>Saldo disponível 420,00€ (com data 6 dez 2026)</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasNoErrors()->assertSet('statementBalanceAccountId', (string) $account->id)
        ->call('importStatement')->assertHasNoErrors();
    $dashboard = Livewire::test(Dashboard::class);
    expect((float) $account->fresh()->current_balance)->toBe(420.0)
        ->and((float) $other->fresh()->current_balance)->toBe(100.0)
        ->and($dashboard->viewData('dashboardBankCardAccount')->id)->toBe($account->id)
        ->and((float) $dashboard->viewData('dashboardBankCardBalance'))->toBe(420.0);
});

test('editing an expense included in the statement does not consume the available balance again', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $category = Category::create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Outros', 'slug' => 'outros']);
    $expense = Expense::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'category_id' => $category->id, 'title' => 'Compra', 'description' => 'Compra', 'amount' => 700, 'spent_at' => '2026-12-05',
    ]);
    $account->update([
        'statement_available_balance' => 100, 'statement_balance_date' => '2026-12-06',
        'statement_balance_recorded_at' => now(), 'statement_base_balance' => 100,
        'statement_income_watermark' => 0, 'statement_expense_watermark' => $expense->id,
    ]);
    Livewire::test(ManageExpense::class, ['expense' => $expense])
        ->set('amount', 800)->call('save')->assertHasNoErrors();
    expect((float) $account->fresh()->current_balance)->toBe(100.0)
        ->and((float) $expense->fresh()->amount)->toBe(800.0);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00'));
    Livewire::test(ManageExpense::class, ['expense' => $expense->fresh()])
        ->set('spent_at', '2026-12-07')->call('save')->assertHasErrors(['bankAccountId']);
    expect((float) $account->fresh()->current_balance)->toBe(100.0);
});

test('a pending salary requires a decision before importing', function (string $choice) {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND', 'contract_status' => 'active'],
    ]);
    $pending = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'bank_account_id' => $account->id, 'payment_year' => 2026, 'payment_month' => 12,
        'status' => 'pending', 'net_received' => 800, 'is_automatic' => true,
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    $hub = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSee('Existe uma previsão pendente')
        ->call('importStatement')->assertHasErrors(['salaryImport']);
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(0)
        ->and($pending->fresh())->not->toBeNull();
    $hub->set('salaryPendingChoices.'.app(StatementSalaryImportService::class)->pendingChoiceKey($pending->fresh()), $choice)
        ->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1);
    if ($choice === 'replace') {
        expect($pending->fresh())->toBeNull()
            ->and(app(SalaryPaymentAutomationService::class)->processSalaryPayment($contract))->toBeFalse();
    } else {
        expect($pending->fresh()->status)->toBe('pending')
            ->and(app(SalaryPaymentAutomationService::class)->processSalaryPayment($contract))->toBeTrue();
    }
})->with(['keep', 'replace']);

test('a changed pending payment requires the choice to be confirmed again', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND'],
    ]);
    $pending = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2026, 'payment_month' => 12, 'status' => 'pending', 'net_received' => 800,
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    $hub = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')
        ->set('salaryPendingChoices.'.app(StatementSalaryImportService::class)->pendingChoiceKey($pending->fresh()), 'replace');
    $pending->update(['net_received' => 900]);
    $hub->call('importStatement')->assertHasErrors(['salaryImport'])->assertSee('900,00');
    expect($pending->fresh())->not->toBeNull()->and(Income::count())->toBe(0);
});

test('reimporting after deleting a contract does not duplicate its preserved salary', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    RecurringIncome::where('source', 'emprego')->firstOrFail()->delete();
    expect(Income::where('salary_income_type', 'statement_salary')->firstOrFail()->salary_recurring_income_id)->toBeNull();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertSee('O ordenado ficará pendente')->call('importStatement')->assertDispatched('toast');
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(400.0);
});

test('deleting a salary import removes its income without restoring a replaced forecast', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND'],
    ]);
    $pending = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2026, 'payment_month' => 12, 'status' => 'pending', 'net_received' => 800,
    ]);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    $hub = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')
        ->set('salaryPendingChoices.'.app(StatementSalaryImportService::class)->pendingChoiceKey($pending->fresh()), 'replace')
        ->call('importStatement')->assertHasNoErrors();
    $importId = Income::where('salary_income_type', 'statement_salary')->firstOrFail()->bank_statement_import_id;
    $hub->call('deleteImport', $importId);
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(0)
        ->and($pending->fresh())->toBeNull();
});

test('an OFX statement detects and imports the salary', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $ofx = "OFXHEADER:100\nDATA:OFXSGML\nVERSION:102\n\n<OFX><BANKTRANLIST><STMTTRN><DTPOSTED>20261202<TRNAMT>300.00<NAME>Ordenado De Mind - Software Multimedia Industrial, S.a.</STMTTRN></BANKTRANLIST></OFX>";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.ofx', $ofx))
        ->call('generatePreview')->assertHasNoErrors()->assertSet('preview.rows.0.type', 'salary')
        ->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1);
});

test('equal salaries on the same date are treated as duplicates even within one statement', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $row = "02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    $csv = "Data;Descricao;Valor\n".$row.$row;
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1)
        ->and((float) $account->fresh()->current_balance)->toBe(400.0);
});

test('each month requires an independent decision and preserves manually entered forecasts', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $contract = RecurringIncome::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
        'description' => 'MIND', 'source' => 'emprego', 'frequency' => 'mensal',
        'amount' => 800, 'day_of_month' => 2, 'is_active' => true,
        'metadata' => ['company_name' => 'MIND'],
    ]);
    $november = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2026, 'payment_month' => 11, 'status' => 'pending', 'net_received' => 750,
        'is_automatic' => false, 'notes' => 'Valor revisto',
    ]);
    $december = SalaryPayment::create([
        'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
        'payment_year' => 2026, 'payment_month' => 12, 'status' => 'pending', 'net_received' => 800,
    ]);
    $csv = "Data;Descricao;Valor\n02/11/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;400.00\n";
    $key = fn (SalaryPayment $payment) => app(StatementSalaryImportService::class)->pendingChoiceKey($payment->fresh());
    $hub = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')
        ->set('salaryPendingChoices.'.$key($november), 'keep')
        ->call('importStatement')->assertHasErrors(['salaryImport']);
    expect($november->fresh()->notes)->toBe('Valor revisto')->and($december->fresh())->not->toBeNull();
    $hub->set('salaryPendingChoices.'.$key($december), 'replace')
        ->call('importStatement')->assertHasNoErrors();
    expect($november->fresh()->notes)->toBe('Valor revisto')
        ->and((float) $november->fresh()->net_received)->toBe(750.0)
        ->and($december->fresh())->toBeNull()
        ->and(Income::where('salary_income_type', 'statement_salary')->count())->toBe(2);
});

test('another workspace salary does not prevent importing the same date and amount', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$other, $otherWorkspace, $otherAccount] = statementSalarySetup();
    Income::create([
        'workspace_id' => $otherWorkspace->id, 'user_id' => $other->id, 'bank_account_id' => $otherAccount->id,
        'salary_income_type' => 'statement_salary', 'description' => 'Ordenado De Mind - Software Multimedia Industrial, S.a.',
        'amount' => 300, 'currency' => 'EUR', 'received_at' => '2026-12-02',
    ]);
    auth()->logout();
    [$user, $workspace, $account] = statementSalarySetup();
    statementSalaryContract($user, $workspace, $account);
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n";
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->call('importStatement')->assertHasNoErrors();
    expect(Income::withoutGlobalScopes()->where('salary_income_type', 'statement_salary')->count())->toBe(2)
        ->and((float) $account->fresh()->current_balance)->toBe(400.0);
});
