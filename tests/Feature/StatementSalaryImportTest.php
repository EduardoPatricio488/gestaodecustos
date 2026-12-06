<?php

use App\Livewire\Dashboard;
use App\Livewire\IncomeHub;
use App\Livewire\MovementsHub;
use App\Livewire\StatementImportHub;
use App\Models\BankAccount;
use App\Models\Income;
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

test('statement salaries create a draft and keep multiple payments without duplicating reimports', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    [$user, $workspace, $account] = statementSalarySetup();
    $csv = "Data;Descricao;Valor\n02/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;300.00\n03/12/2026;Ordenado De Mind - Software Multimedia Industrial, S.a.;200.00\n";

    $preview = Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.csv', $csv))
        ->call('generatePreview')->assertHasNoErrors()
        ->assertSet('preview.rows.0.type', 'salary')
        ->assertSet('salaryContractChoice', 'new')
        ->assertSee('Criar contrato provisório');
    expect(RecurringIncome::count())->toBe(0);
    $preview->call('importStatement')->assertHasNoErrors()->assertSet('previewReady', false);

    $contract = RecurringIncome::where('source', 'emprego')->firstOrFail();
    expect($contract->is_active)->toBeFalse()
        ->and($contract->metadata['statement_draft'])->toBeTrue()
        ->and($contract->metadata['start_date'] ?? null)->toBeNull()
        ->and($contract->metadata['salary_gross'] ?? null)->toBeNull()
        ->and(Income::where('salary_recurring_income_id', $contract->id)->count())->toBe(2)
        ->and((float) $account->fresh()->current_balance)->toBe(600.0);
    $dashboard = Livewire::test(Dashboard::class);
    expect((float) $dashboard->viewData('dashboardBankCardBalance'))->toBe(600.0);
    $incomeHub = Livewire::test(IncomeHub::class);
    expect((float) $incomeHub->viewData('receivedSalaryTotal'))->toBe(500.0)
        ->and((float) $incomeHub->viewData('projectedSalaryNetTotal'))->toBe(0.0);
    $incomeHub->call('openSalaryPaymentHistory', $contract->id)->assertSee('Ordenado importado');
    $incomeHub->call('closeSalaryPaymentHistory')->call('editFixed', $contract->id, false)
        ->assertSet('recStartDate', '')
        ->set('recContractStatus', 'active')->call('saveEmployment')->assertHasErrors(['recSalaryGross', 'recStartDate']);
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

test('a Santander PDF previews and imports the detected salary', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
    statementSalarySetup();
    $pdf = new \Dompdf\Dompdf;
    $pdf->loadHtml('<p>Movimentos da sua conta</p><p>02 dez 2026 D. valor: 02 dez 2026 Ordenado De Mind - Software Multimedia Industrial, S.a. 300,00 400,00</p>');
    $pdf->render();
    Livewire::test(StatementImportHub::class)
        ->set('statementFile', UploadedFile::fake()->createWithContent('extrato.pdf', $pdf->output()))
        ->call('generatePreview')->assertHasNoErrors()->assertSet('preview.rows.0.type', 'salary')
        ->call('importStatement')->assertHasNoErrors();
    expect(Income::where('salary_income_type', 'statement_salary')->count())->toBe(1);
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
