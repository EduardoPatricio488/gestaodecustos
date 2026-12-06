<?php

namespace App\Livewire;

use App\Models\BankStatementImport;
use App\Models\BankAccount;
use App\Models\BankTransfer;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Income;
use App\Services\BankImportService;
use App\Services\BusinessAccessService;
use App\Services\StatementSalaryImportService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class StatementImportHub extends Component
{
    use WithFileUploads;

    public $statementFile;

    public ?BankStatementImport $lastImport = null;

    public array $preview = [];

    public bool $previewReady = false;

    public array $selectedSignatures = [];

    public string $salaryContractChoice = '';

    public string $salaryAccountId = '';

    public array $salaryPendingChoices = [];

    public ?int $viewingImportId = null;

    public array $viewingImportMovements = [];

    public string $ruleKeyword = '';

    public ?int $ruleCategoryId = null;

    public int $rulePriority = 100;

    public function generatePreview(): void
    {
        $this->authorizeImport();
        $this->validate(['statementFile' => 'required|file|mimes:pdf,csv,txt,ofx|max:10240']);

        try {
            $service = app(BankImportService::class);
            $extension = strtolower($this->statementFile->getClientOriginalExtension());
            if ($extension === 'pdf') {
                $this->preview = $service->previewSantanderPdf($this->statementFile, (int) auth()->user()->current_workspace_id, (int) auth()->id());
            } else {
                $this->preview = $service->preview($this->statementFile, (int) auth()->user()->current_workspace_id, (int) auth()->id());
            }
            $this->previewReady = true;
        } catch (\Throwable $exception) {
            $this->preview = [];
            $this->previewReady = false;
            $this->selectedSignatures = [];
            $this->addError('statementFile', $exception->getMessage());
            return;
        }
        $this->selectedSignatures = array_values(array_filter(array_map(
            fn (array $row) => $row['signature'] ?? null,
            $this->preview['rows'] ?? []
        )));

        $user = auth()->user();
        $contracts = app(StatementSalaryImportService::class)->matchingContracts((int) $user->current_workspace_id, (int) $user->id);
        $this->salaryContractChoice = $contracts->count() === 1 ? (string) $contracts->first()->id : ($contracts->isEmpty() ? 'new' : '');
        $accounts = BankAccount::onlyBankAccounts()->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)->orderBy('id')->get();
        $contractAccountId = $contracts->count() === 1 ? $contracts->first()->bank_account_id : null;
        $this->salaryAccountId = $contractAccountId && $accounts->contains('id', $contractAccountId)
            ? (string) $contractAccountId
            : ($accounts->count() === 1 ? (string) $accounts->first()->id : '');
        $this->salaryPendingChoices = [];

        if (($this->preview['transactions_total'] ?? 0) === 0) {
            $this->dispatch('toast', variant: 'warning', text: 'Não foram encontrados movimentos no ficheiro.');
        } else {
            $this->dispatch('toast', variant: 'success', text: count($this->preview['rows']).' movimentos identificados. Revê cada um antes de confirmar.');
        }
    }

    public function importStatement(): void
    {
        $this->authorizeImport();
        if (! $this->previewReady) {
            $this->dispatch('toast', variant: 'warning', text: 'Gera primeiro a pré-visualização.');

            return;
        }

        if (count($this->selectedSignatures) === 0) {
            $this->dispatch('toast', variant: 'warning', text: 'Seleciona pelo menos uma transação para importar.');

            return;
        }

        $this->validate(['statementFile' => 'required|file|mimes:pdf,csv,txt,ofx|max:10240']);

        $workspace = auth()->user()->currentWorkspace;
        $service = app(BankImportService::class);
        $selectedRows = array_values(array_filter(
            $this->preview['rows'] ?? [],
            fn (array $row) => in_array($row['signature'] ?? null, $this->selectedSignatures, true)
        ));
        $salaryRows = array_values(array_filter($selectedRows, fn (array $row) => ($row['type'] ?? null) === 'salary'));

        if ($salaryRows !== []) {
            $this->validate([
                'salaryContractChoice' => 'required|string',
                'salaryAccountId' => 'required|integer',
            ], [
                'salaryContractChoice.required' => 'Escolhe o contrato a associar ao ordenado.',
                'salaryAccountId.required' => 'Escolhe a conta bancária para o ordenado.',
            ]);
            $regularRows = array_values(array_filter($selectedRows, fn (array $row) => ($row['type'] ?? null) !== 'salary'));
            $regularSignatures = array_column($regularRows, 'signature');
            try {
                $this->lastImport = DB::transaction(function () use ($service, $workspace, $regularRows, $regularSignatures, $salaryRows) {
                    if (($this->preview['source_file_type'] ?? null) === 'pdf') {
                        $import = $service->confirmPreview($workspace, (int) auth()->id(), $this->statementFile->getClientOriginalName(), $regularRows);
                    } else {
                        $import = $service->import($workspace, (int) auth()->id(), $this->statementFile, $regularSignatures);
                    }
                    if ($import->status !== 'completed') {
                        throw new \RuntimeException($import->errors['message'] ?? 'Não foi possível importar o extrato.');
                    }
                    $result = app(StatementSalaryImportService::class)->import(
                        $workspace, (int) auth()->id(), $import, $salaryRows, $this->salaryContractChoice, (int) $this->salaryAccountId, $this->salaryPendingChoices,
                    );
                    $errors = $import->errors ?? [];
                    $errors['duplicates_skipped'] = (int) ($errors['duplicates_skipped'] ?? 0) + $result['duplicates'];
                    $import->update([
                        'transactions_total' => ($this->preview['source_file_type'] ?? null) === 'pdf'
                            ? $import->transactions_total + count($salaryRows)
                            : $import->transactions_total,
                        'transactions_imported' => $import->transactions_imported + $result['created'],
                        'errors' => $errors['duplicates_skipped'] > 0 ? $errors : null,
                    ]);

                    return $import->fresh();
                });
            } catch (\RuntimeException $exception) {
                $this->addError('salaryImport', $exception->getMessage());

                return;
            }
        } elseif (($this->preview['source_file_type'] ?? null) === 'pdf') {
            $this->lastImport = $service->confirmPreview($workspace, (int) auth()->id(), $this->statementFile->getClientOriginalName(), $selectedRows);
        } else {
            $this->lastImport = $service->import($workspace, auth()->id(), $this->statementFile, $this->selectedSignatures);
        }

        if ($this->lastImport->status === 'completed') {
            $duplicatesSkipped = (int) ($this->lastImport->errors['duplicates_skipped'] ?? 0);
            $text = "Importadas {$this->lastImport->transactions_imported} transações!";
            if ($duplicatesSkipped > 0) {
                $text .= " {$duplicatesSkipped} duplicadas foram ignoradas.";
            }

            $this->dispatch('toast', variant: 'success', text: $text);
            if ($this->lastImport->transactions_imported > 0) {
                $this->dispatch('dashboard-record-created');
            }
        } else {
            $this->dispatch('toast', variant: 'danger', text: 'Erro na importação. Verifica o formato do ficheiro.');
        }

        $this->reset('statementFile');
        $this->preview = [];
        $this->previewReady = false;
        $this->selectedSignatures = [];
        $this->salaryContractChoice = '';
        $this->salaryAccountId = '';
        $this->salaryPendingChoices = [];
    }

    public function clearPreview(): void
    {
        $this->preview = [];
        $this->previewReady = false;
        $this->selectedSignatures = [];
        $this->salaryContractChoice = '';
        $this->salaryAccountId = '';
        $this->salaryPendingChoices = [];
    }

    public function selectAllPreviewRows(): void
    {
        $this->selectedSignatures = array_values(array_filter(array_map(
            fn (array $row) => $row['signature'] ?? null,
            $this->preview['rows'] ?? []
        )));
    }

    public function clearSelectedPreviewRows(): void
    {
        $this->selectedSignatures = [];
    }

    public function viewImportMovements(int $importId): void
    {
        $this->authorizeImport();
        $workspaceId = (int) auth()->user()->current_workspace_id;
        $import = BankStatementImport::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', auth()->id())
            ->findOrFail($importId);

        $expenses = Expense::query()
            ->with('category:id,name')
            ->where('workspace_id', $workspaceId)
            ->where(function ($query) use ($import) {
                $query->where('bank_statement_import_id', $import->id)
                    ->orWhere('metadata->import_id', $import->id);
            })
            ->get()
            ->map(fn (Expense $expense) => [
                'type' => (is_array($expense->metadata) && ($expense->metadata['movement_type'] ?? null) === 'debt_payment')
                    ? 'Pagamento de dívida'
                    : 'Despesa',
                'date' => $expense->spent_at?->format('Y-m-d'),
                'description' => $expense->description ?: $expense->title,
                'amount' => (float) $expense->amount,
                'category' => $expense->category?->name ?? 'Sem categoria',
            ]);

        $incomes = Income::query()
            ->with('category:id,name')
            ->where('workspace_id', $workspaceId)
            ->where('bank_statement_import_id', $import->id)
            ->get()
            ->map(fn (Income $income) => [
                'type' => 'Receita',
                'date' => $income->received_at?->format('Y-m-d'),
                'description' => $income->description,
                'amount' => (float) $income->amount,
                'category' => $income->category?->name ?? 'Sem categoria',
            ]);

        $transfers = BankTransfer::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', auth()->id())
            ->where('bank_statement_import_id', $import->id)
            ->get()
            ->map(fn (BankTransfer $transfer) => [
                'type' => (($transfer->direction ?? 'out') === 'in') ? 'Transferência recebida' : 'Transferência enviada',
                'date' => $transfer->transferred_at?->format('Y-m-d'),
                'description' => $transfer->description,
                'amount' => (float) $transfer->amount,
                'category' => 'Transferências bancárias',
            ]);

        $this->viewingImportId = $import->id;
        $this->viewingImportMovements = $expenses->concat($incomes)->concat($transfers)
            ->sortByDesc('date')
            ->values()
            ->all();
    }

    public function closeImportMovements(): void
    {
        $this->viewingImportId = null;
        $this->viewingImportMovements = [];
    }

    public function deleteImport(int $importId): void
    {
        $this->authorizeImport();
        $import = BankStatementImport::query()
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->findOrFail($importId);

        $deleted = app(BankImportService::class)->deleteImport($import);
        if ($this->viewingImportId === $importId) {
            $this->closeImportMovements();
        }

        $this->dispatch('toast', variant: 'success', text: "Importação eliminada: {$deleted['expenses']} despesas, {$deleted['incomes']} receitas, ".($deleted['transfers'] ?? 0).' transferências e '.($deleted['debts'] ?? 0).' dívidas removidas.');
    }

    public function saveCategorizationRule(): void
    {
        $this->authorizeImport();
        $this->validate([
            'ruleKeyword' => 'required|string|min:2|max:120',
            'ruleCategoryId' => 'required|integer',
            'rulePriority' => 'required|integer|min:1|max:9999',
        ]);

        $workspaceId = auth()->user()->current_workspace_id;

        $categoryExists = Category::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $this->ruleCategoryId)
            ->exists();

        if (! $categoryExists) {
            $this->dispatch('toast', variant: 'danger', text: 'Categoria inválida para esta workspace.');

            return;
        }

        CategorizationRule::create([
            'workspace_id' => $workspaceId,
            'user_id' => auth()->id(),
            'category_id' => $this->ruleCategoryId,
            'keyword' => trim($this->ruleKeyword),
            'priority' => $this->rulePriority,
            'is_active' => true,
        ]);

        $this->reset(['ruleKeyword', 'ruleCategoryId']);
        $this->rulePriority = 100;
        $this->dispatch('toast', variant: 'success', text: 'Regra de categorização guardada.');
    }

    public function toggleRule(int $ruleId): void
    {
        $this->authorizeImport();
        $rule = CategorizationRule::query()
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->findOrFail($ruleId);

        $rule->update(['is_active' => ! $rule->is_active]);
        $this->dispatch('toast', variant: 'success', text: 'Estado da regra atualizado.');
    }

    public function deleteRule(int $ruleId): void
    {
        $this->authorizeImport();
        CategorizationRule::query()
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->findOrFail($ruleId)
            ->delete();

        $this->dispatch('toast', variant: 'success', text: 'Regra removida.');
    }

    private function authorizeImport(): void
    {
        $workspace = auth()->user()->currentWorkspace;
        if ($workspace && in_array($workspace->type, ['business', 'company'], true)) {
            app(BusinessAccessService::class)->assert('manage_financials', auth()->user(), $workspace);
        }
    }

    public function render()
    {
        $this->authorizeImport();
        $workspaceId = auth()->user()->current_workspace_id;

        $imports = BankStatementImport::where('workspace_id', $workspaceId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $user = auth()->user();
        $isPersonalWorkspace = $user->currentWorkspace?->type === 'personal';

        // Mantém a lista de categorias alinhada com a sidebar e com o módulo de despesas.
        $categories = Category::query()
            ->where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($query) => $query->where('user_id', $user->id))
            ->where(function ($query) {
                $query->where('hidden_from_sidebar', false)
                    ->orWhereRaw('LOWER(TRIM(name)) = ?', ['outros']);
            })
            ->orderByRaw("CASE WHEN LOWER(TRIM(name)) = 'outros' THEN 1 ELSE 0 END ASC")
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name']);

        $rules = CategorizationRule::query()
            ->with('category:id,name')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', auth()->id())
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get();

        $salaryContracts = app(StatementSalaryImportService::class)->matchingContracts((int) $workspaceId, (int) $user->id);
        $salaryAccounts = BankAccount::onlyBankAccounts()->where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)->orderBy('name')->get();
        $selectedSalaryRows = array_values(array_filter($this->preview['rows'] ?? [], fn (array $row): bool => ($row['type'] ?? null) === 'salary' && in_array($row['signature'] ?? null, $this->selectedSignatures, true)));
        $salaryPendingPayments = app(StatementSalaryImportService::class)
            ->pendingPayments((int) $workspaceId, (int) $user->id, $this->salaryContractChoice, $selectedSalaryRows);

        return view('livewire.statement-import-hub', compact('imports', 'categories', 'rules', 'salaryContracts', 'salaryAccounts', 'salaryPendingPayments'));
    }
}
