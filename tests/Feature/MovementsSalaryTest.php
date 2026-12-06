<?php

namespace Tests\Feature;

use App\Http\Controllers\ExportController;
use App\Livewire\IncomeHub;
use App\Livewire\MovementsHub;
use App\Models\BankAccount;
use App\Models\Income;
use App\Models\RecurringIncome;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Models\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class MovementsSalaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_received_salary_is_an_income_movement_and_respects_filters(): void
    {
        $this->createMovements();

        $dashboard = Livewire::test(MovementsHub::class);
        $this->assertSame(1331.49, $dashboard->viewData('incomeTotal'));
        $this->assertSame(4, $dashboard->viewData('movementCount'));
        $salary = $dashboard->viewData('movements')->firstWhere('type_label', 'Salário');
        $this->assertSame(533.99, $salary['amount']);
        $this->assertSame('2026-12-02', $salary['date']->toDateString());
        $dashboard->assertSee('Salário — Contrato de trabalho')
            ->assertSee('Recebido')
            ->set('type', 'income')
            ->set('period', 'month');
        $this->assertSame(681.49, $dashboard->viewData('incomeTotal'));
        $dashboard->set('search', 'contrato de trabalho');
        $this->assertSame(1, $dashboard->viewData('movementCount'));
        $dashboard->set('type', 'expense');
        $this->assertSame(0, $dashboard->viewData('movementCount'));
    }

    public function test_movements_pdf_includes_received_salary_and_excludes_pending_payments(): void
    {
        $this->createMovements();

        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            $salaryRows = $data['rows']->where('type', 'Salário');

            return $view === 'pdf.movements'
                && $data['total'] === 4
                && $salaryRows->count() === 2
                && $salaryRows->contains(fn ($row) => $row['amount'] === 533.99 && $row['status'] === 'Recebido');
        })->andReturn($pdf);

        $this->assertSame('pdf', app(ExportController::class)->movementsPdf()->getContent());
    }

    public function test_movements_pdf_keeps_received_salary_after_contract_deletion(): void
    {
        $this->createMovements();
        $user = Auth::user();
        $user->workspaces()->updateExistingPivot($user->current_workspace_id, ['role' => 'admin']);
        $contract = RecurringIncome::where('description', 'Contrato de trabalho')->firstOrFail();
        Livewire::test(IncomeHub::class)->call('deleteFixed', $contract->id)->assertHasNoErrors();

        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $view === 'pdf.movements'
            && $data['total'] === 4
            && $data['rows']->contains(fn ($row) => $row['type'] === 'Salário'
                && $row['description'] === 'Salário — Contrato de trabalho'
                && $row['amount'] === 533.99))->andReturn($pdf);

        $this->assertSame('pdf', app(ExportController::class)->movementsPdf()->getContent());
    }

    private function createMovements(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00'));
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal']);
        $user->workspaces()->attach($workspace->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);

        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta corrente',
            'type' => 'corrente', 'balance' => 1000, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        $contract = RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Contrato de trabalho', 'amount' => 1000, 'day_of_month' => 26,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
        ]);
        foreach ([
            ['payment_month' => 12, 'payment_year' => 2026, 'status' => 'paid', 'paid_at' => '2026-12-02', 'net_received' => 533.99, 'meal_allowance' => 219.66, 'bank_balance_amount' => 533.99, 'meal_allowance_destination' => 'bank', 'meal_allowance_bank_balance_amount' => 219.66],
            ['payment_month' => 11, 'payment_year' => 2026, 'status' => 'paid', 'paid_at' => '2026-11-26', 'net_received' => 650, 'meal_allowance' => 100, 'meal_allowance_destination' => 'meal_card'],
            ['payment_month' => 1, 'payment_year' => 2027, 'status' => 'pending', 'net_received' => 1000],
            ['payment_month' => 2, 'payment_year' => 2027, 'status' => 'paid', 'paid_at' => '2027-02-26', 'net_received' => 1000],
        ] as $values) {
            SalaryPayment::create(array_merge([
                'workspace_id' => $workspace->id, 'user_id' => $user->id,
                'recurring_income_id' => $contract->id, 'bank_account_id' => $account->id,
            ], $values));
        }

        foreach ([
            ['description' => 'Receita normal', 'amount' => 20, 'received_at' => '2026-12-01'],
            ['description' => 'Subsídio de Natal', 'amount' => 127.50, 'received_at' => '2026-12-02', 'salary_income_type' => 'christmas_allowance'],
            ['description' => 'Serviço incluído no salário', 'amount' => 45, 'received_at' => '2026-11-15', 'added_to_salary' => true],
        ] as $values) {
            Income::create(array_merge([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
                'salary_recurring_income_id' => $contract->id,
            ], $values));
        }

        Auth::logout();
        $otherUser = User::factory()->create();
        $otherUser->workspaces()->attach($workspace->id, ['role' => 'member']);
        $otherContract = RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $otherUser->id,
            'description' => 'Contrato de outro utilizador', 'amount' => 9999, 'day_of_month' => 26,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $otherUser->id,
            'recurring_income_id' => $otherContract->id, 'payment_month' => 12, 'payment_year' => 2026,
            'status' => 'paid', 'paid_at' => '2026-12-03', 'net_received' => 9999,
        ]);
        $this->actingAs($user);
    }
}
