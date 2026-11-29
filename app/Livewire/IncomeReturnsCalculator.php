<?php

namespace App\Livewire;

use App\Models\IncomeSimulation;
use App\Models\RecurringIncome;
use App\Services\BusinessAccessService;
use App\Services\IncomeSimulationCalculator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class IncomeReturnsCalculator extends Component
{
    public array $inputs = [];
    public ?int $linkedIncomeId = null;
    public array $savedSimulations = [];
    public ?string $feedback = null;

    public function mount(?int $recurringIncome = null): void
    {
        $this->authorizeWorkspace();
        $calculator = app(IncomeSimulationCalculator::class);
        $this->inputs = $calculator->defaults();

        if ($recurringIncome) {
            $record = $this->ownedRecurringIncome($recurringIncome);
            $meta = $record->metadata ?? [];
            $this->linkedIncomeId = $record->id;
            $this->inputs['name'] = 'Simulação · '.$record->description;

            $isSalary = isset($meta['detail_type'])
                ? $meta['detail_type'] === 'salary'
                : ($record->source === 'emprego' && (isset($meta['salary_gross']) || isset($meta['contract_type']) || isset($meta['position'])));

            if ($isSalary) {
                $this->inputs['annual_payments'] = in_array((int) ($meta['annual_payments'] ?? 14), [12, 14], true)
                    ? (int) ($meta['annual_payments'] ?? 14)
                    : 14;
                $this->inputs['salary_gross_monthly'] = (float) ($meta['salary_gross'] ?? $record->amount);
                $this->inputs['salary_gross_annual'] = (float) $this->inputs['salary_gross_monthly'] * (int) $this->inputs['annual_payments'];
                $this->inputs['meal_daily'] = (float) ($meta['meal_allowance'] ?? 0);
                $this->inputs['working_days_month'] = (int) ($meta['working_days'] ?? 22);
                $this->inputs['working_days_year'] = (int) ($meta['working_days'] ?? 22) * 10;
                $this->inputs['meal_days_month'] = (int) ($meta['working_days'] ?? 22);
                $this->inputs['meal_days_year'] = (int) ($meta['working_days'] ?? 22) * 10;
                $this->inputs['meal_include'] = (float) ($meta['meal_allowance'] ?? 0) > 0;
                $this->inputs['meal_payment'] = ($meta['meal_allowance_destination'] ?? 'cash') === 'meal_card' ? 'card' : 'cash';
                $duodecimosPercent = max(0, min(100, (int) ($meta['duodecimos_percentage'] ?? (! empty($meta['allowances_in_duodecimos']) ? 100 : 0))));
                $this->inputs['duodecimos_enabled'] = $this->inputs['annual_payments'] === 14 && $duodecimosPercent > 0;
                $this->inputs['vacation_duodecimos_percent'] = $duodecimosPercent;
                $this->inputs['christmas_duodecimos_percent'] = $duodecimosPercent;
                $this->inputs['vacation_subsidy_gross'] = ! ($meta['holiday_allowance_same_as_salary'] ?? true)
                    ? (float) ($meta['holiday_allowance_gross'] ?? 0)
                    : 0;
                $this->inputs['christmas_subsidy_gross'] = ! ($meta['christmas_allowance_same_as_salary'] ?? true)
                    ? (float) ($meta['christmas_allowance_gross'] ?? 0)
                    : 0;
                $this->inputs['civil_status'] = $meta['civil_status'] ?? 'solteiro';
                $this->inputs['tax_region'] = $meta['tax_region'] ?? 'continente';
                $this->inputs['dependents'] = (int) ($meta['dependents'] ?? 0);
                $this->inputs['irs_jovem'] = (bool) ($meta['irs_jovem'] ?? $this->inputs['irs_jovem']);
                $this->inputs['irs_jovem_year'] = (int) ($meta['irs_jovem_year'] ?? 1);
                if (($meta['withholding_status'] ?? 'normal') === 'exempt') {
                    $this->inputs['irs_enabled'] = false;
                    $this->inputs['irs_automatic'] = false;
                }
                $bonusMetadata = is_array($meta['bonus'] ?? null) ? $meta['bonus'] : [];
                $monthlyBonus = ($bonusMetadata['type'] ?? null) === 'monthly' ? (float) ($bonusMetadata['gross'] ?? 0) : 0;
                $this->inputs['other_monthly_income'] = (float) ($meta['other_complements'] ?? 0)
                    + (float) ($meta['productivity_bonus'] ?? 0)
                    + (float) ($meta['overtime'] ?? 0)
                    + (float) ($meta['other_income'] ?? 0)
                    + $monthlyBonus;
                $this->syncAnnualGrossFromMonthly();
            } else {
                // Rendimentos não salariais entram como outro rendimento, nunca como salário base.
                $this->inputs['salary_gross_monthly'] = 0;
                $this->inputs['salary_gross_annual'] = 0;
                $this->inputs['salary_net_monthly'] = 0;
                $this->inputs['annual_payments'] = 12;
                $this->inputs['other_monthly_income'] = (float) $record->amount;
                $this->inputs['meal_include'] = false;
                $this->inputs['social_security_enabled'] = false;
                $this->inputs['irs_enabled'] = false;
                $this->inputs['irs_automatic'] = false;
                $this->inputs['irs_jovem'] = false;
            }

            if (! $isSalary) {
                $this->inputs['vacation_duodecimos_percent'] = 100;
                $this->inputs['christmas_duodecimos_percent'] = 100;
            }
        }

        $this->refreshSavedSimulations();
    }

    private function authorizeWorkspace(): void
    {
        $user = auth()->user();
        abort_unless($user && $user->current_workspace_id, 403);
        $workspace = $user->currentWorkspace;
        abort_unless($workspace, 403);

        if (in_array($workspace->type, ['business', 'company'], true)) {
            app(BusinessAccessService::class)->assert('view_financials', $user, $workspace);
        }
    }

    private function ownedRecurringIncome(int $id): RecurringIncome
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        $query = RecurringIncome::query()->where('workspace_id', $user->current_workspace_id);

        if (! in_array($workspace?->type, ['business', 'company'], true)) {
            $query->where('user_id', $user->id);
        }

        return $query->findOrFail($id);
    }

    private function ownedSimulation(int $id): IncomeSimulation
    {
        $user = auth()->user();
        return IncomeSimulation::query()
            ->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->findOrFail($id);
    }

    public function getResultsProperty(): array
    {
        try {
            return app(IncomeSimulationCalculator::class)->calculate($this->inputs);
        } catch (\Throwable $exception) {
            $fallback = app(IncomeSimulationCalculator::class)->calculate(app(IncomeSimulationCalculator::class)->defaults());
            $fallback['error'] = $exception->getMessage();

            return $fallback;
        }
    }

    public function getComparisonProperty(): array
    {
        return collect($this->savedSimulations)->take(6)->values()->all();
    }

    public function updatedInputs(): void
    {
        $this->feedback = null;
    }

    public function updatedInputsSalaryGrossMonthly($value): void
    {
        if (($this->inputs['salary_input_type'] ?? 'gross') === 'gross') {
            $this->syncAnnualGrossFromMonthly();
        }
    }

    public function updatedInputsSalaryGrossAnnual($value): void
    {
        if (($this->inputs['salary_input_type'] ?? 'gross') === 'gross') {
            $this->syncMonthlyGrossFromAnnual();
        }
    }

    public function updatedInputsVacationSubsidyGross(): void
    {
        if (($this->inputs['salary_input_type'] ?? 'gross') === 'gross') {
            $this->syncAnnualGrossFromMonthly();
        }
    }

    public function updatedInputsChristmasSubsidyGross(): void
    {
        if (($this->inputs['salary_input_type'] ?? 'gross') === 'gross') {
            $this->syncAnnualGrossFromMonthly();
        }
    }

    public function updatedInputsAnnualPayments($value): void
    {
        if ((int) $value === 12) {
            $this->inputs['duodecimos_enabled'] = false;
        }

        if (($this->inputs['salary_input_type'] ?? 'gross') === 'gross') {
            $this->syncAnnualGrossFromMonthly();
        }
    }

    private function syncAnnualGrossFromMonthly(): void
    {
        $base = max(0, (float) ($this->inputs['salary_gross_monthly'] ?? 0));
        $payments = (int) ($this->inputs['annual_payments'] ?? 14);

        if ($payments === 14) {
            $vacation = (float) ($this->inputs['vacation_subsidy_gross'] ?? 0);
            $christmas = (float) ($this->inputs['christmas_subsidy_gross'] ?? 0);
            $annual = ($base * 12) + ($vacation > 0 ? $vacation : $base) + ($christmas > 0 ? $christmas : $base);
        } else {
            $annual = $base * 12;
        }

        $this->inputs['salary_gross_annual'] = round($annual, 2);
    }

    private function syncMonthlyGrossFromAnnual(): void
    {
        $annual = max(0, (float) ($this->inputs['salary_gross_annual'] ?? 0));
        $payments = (int) ($this->inputs['annual_payments'] ?? 14);

        if ($payments === 14) {
            $vacation = (float) ($this->inputs['vacation_subsidy_gross'] ?? 0);
            $christmas = (float) ($this->inputs['christmas_subsidy_gross'] ?? 0);
            if ($vacation > 0 && $christmas > 0) {
                $base = ($annual - $vacation - $christmas) / 12;
            } elseif ($vacation > 0 || $christmas > 0) {
                $base = ($annual - max($vacation, $christmas)) / 13;
            } else {
                $base = $annual / 14;
            }
        } else {
            $base = $annual / 12;
        }

        $this->inputs['salary_gross_monthly'] = round(max(0, $base), 2);
    }

    public function saveSimulation(): int
    {
        $this->authorizeWorkspace();
        $user = auth()->user();
        $name = trim((string) ($this->inputs['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['inputs.name' => 'Indica um nome até 120 caracteres.']);
        }

        if ($this->linkedIncomeId) {
            $this->ownedRecurringIncome($this->linkedIncomeId);
        }

        try {
            $results = app(IncomeSimulationCalculator::class)->calculate($this->inputs);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['inputs' => $exception->getMessage()]);
        }

        $simulation = IncomeSimulation::create([
            'user_id' => $user->id,
            'workspace_id' => $user->current_workspace_id,
            'recurring_income_id' => $this->linkedIncomeId,
            'name' => $name,
            'inputs' => $this->inputs,
            'results' => $results,
        ]);

        $this->refreshSavedSimulations();
        $this->feedback = 'Simulação guardada com sucesso. Não foi criado qualquer movimento financeiro.';

        return (int) $simulation->id;
    }

    public function loadSimulation(int $id): void
    {
        $simulation = $this->ownedSimulation($id);
        $this->inputs = array_replace(app(IncomeSimulationCalculator::class)->defaults(), $simulation->inputs ?? []);
        $this->linkedIncomeId = $simulation->recurring_income_id;
        $this->feedback = 'Simulação carregada.';
    }

    public function duplicateSimulation(int $id): void
    {
        $source = $this->ownedSimulation($id);
        $copy = $source->replicate();
        $copy->name = mb_substr($source->name.' (cópia)', 0, 120);
        $copy->save();

        $this->refreshSavedSimulations();
        $this->feedback = 'Cenário duplicado.';
    }

    public function clearFields(): void
    {
        foreach ([
            'salary_gross_monthly', 'salary_gross_annual', 'salary_net_monthly',
            'vacation_subsidy_gross', 'christmas_subsidy_gross',
            'meal_daily', 'bonus_percent', 'other_monthly_income', 'increase_percent',
            'social_security_value', 'irs_value', 'other_withholding_value', 'other_deductions_value',
        ] as $field) {
            $this->inputs[$field] = 0;
        }

        $this->inputs['name'] = 'Simulação sem valores';
        $this->inputs['annual_payments'] = 14;
        $this->inputs['working_days_month'] = 22;
        $this->inputs['working_days_year'] = 220;
        $this->inputs['hours_day'] = 8;
        $this->inputs['hours_week'] = 40;
        $this->inputs['meal_days_month'] = 0;
        $this->inputs['meal_days_year'] = 0;
        $this->inputs['tax_year'] = 2026;
        $this->inputs['tax_region'] = 'continente';
        $this->inputs['civil_status'] = 'solteiro';
        $this->inputs['dependents'] = 0;
        $this->inputs['irs_jovem_year'] = 1;
        $this->inputs['salary_input_type'] = 'gross';
        $this->inputs['meal_payment'] = 'card';
        $this->inputs['social_security_mode'] = 'percent';
        $this->inputs['irs_mode'] = 'percent';
        $this->inputs['other_withholding_mode'] = 'amount';
        $this->inputs['other_deductions_mode'] = 'amount';
        $this->inputs['meal_include'] = false;
        $this->inputs['social_security_enabled'] = false;
        $this->inputs['irs_enabled'] = false;
        $this->inputs['irs_automatic'] = false;
        $this->inputs['irs_jovem'] = false;
        $this->inputs['is_disabled'] = false;
        $this->inputs['duodecimos_enabled'] = false;
        $this->inputs['vacation_duodecimos_percent'] = 100;
        $this->inputs['christmas_duodecimos_percent'] = 100;
        $this->linkedIncomeId = null;
        $this->feedback = 'Campos limpos.';
    }

    public function resetDefaults(): void
    {
        $this->inputs = app(IncomeSimulationCalculator::class)->defaults();
        $this->linkedIncomeId = null;
        $this->feedback = 'Valores iniciais repostos.';
    }

    public function unlinkRecurringIncome(): void
    {
        $this->linkedIncomeId = null;
        $this->feedback = 'A simulação deixou de estar associada a um rendimento fixo.';
    }

    public function saveAndExportPdf()
    {
        $simulationId = $this->saveSimulation();

        return redirect()->route('income-simulations.pdf', $simulationId);
    }

    private function refreshSavedSimulations(): void
    {
        $user = auth()->user();
        $this->savedSimulations = IncomeSimulation::query()
            ->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->latest('updated_at')
            ->limit(12)
            ->get(['id', 'name', 'inputs', 'results', 'recurring_income_id', 'updated_at'])
            ->map(fn (IncomeSimulation $simulation) => [
                'id' => $simulation->id,
                'name' => $simulation->name,
                'inputs' => $simulation->inputs ?? [],
                'results' => $simulation->results ?? [],
                'recurring_income_id' => $simulation->recurring_income_id,
                'updated_at' => $simulation->updated_at?->format('d/m/Y H:i'),
                'monthly_total' => (float) data_get($simulation->results, 'monthly_total', 0),
                'annual_total' => (float) data_get($simulation->results, 'annual_total', 0),
                'monthly_net' => (float) data_get($simulation->results, 'monthly_net_total', 0),
            ])->all();
    }

    public function render()
    {
        return view('livewire.income-returns-calculator', [
            'results' => $this->results,
            'comparison' => $this->comparison,
            'fixedIncomes' => RecurringIncome::query()
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->when(! in_array(auth()->user()->currentWorkspace?->type, ['business', 'company'], true), fn ($query) => $query->where('user_id', auth()->id()))
                ->orderBy('description')
                ->get(['id', 'description', 'amount', 'source']),
        ]);
    }
}
