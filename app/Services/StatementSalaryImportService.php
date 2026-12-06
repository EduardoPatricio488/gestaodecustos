<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankTransfer;
use App\Models\Income;
use App\Models\PendingStatementSalary;
use App\Models\RecurringIncome;
use App\Models\SalaryPayment;
use App\Models\Workspace;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

class StatementSalaryImportService
{
    public const COMPANY = 'MIND - Software Multimedia Industrial, S.a.';

    public function matchesCompany(string $name): bool
    {
        return in_array($this->normalize($name), ['mind', 'mind software multimedia industrial s a'], true);
    }

    public function recognizes(string $description, float $amount): bool
    {
        return $amount > 0 && preg_match(
            '/^ordenado de mind software multimedia industrial s a(?: |$)/',
            $this->normalize($description),
        ) === 1;
    }

    public function matchingContracts(int $workspaceId, int $userId)
    {
        return RecurringIncome::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('source', 'emprego')
            ->get()
            ->filter(function (RecurringIncome $contract): bool {
                if (($contract->metadata['income_type'] ?? null) === 'meal_card_allowance') {
                    return false;
                }

                return $this->matchesCompany((string) ($contract->metadata['company_name'] ?? $contract->description));
            })->values();
    }

    public function storePending(Workspace $workspace, int $userId, BankStatementImport $import, array $rows, ?int $accountId): int
    {
        $created = 0;
        foreach ($rows as $row) {
            $date = (string) ($row['date'] ?? '');
            $amount = $row['amount'] ?? null;
            $description = trim((string) ($row['description'] ?? ''));
            if (! Carbon::hasFormat($date, 'Y-m-d') || Carbon::parse($date)->toDateString() !== $date
                || Carbon::parse($date)->isFuture() || ! is_numeric($amount)
                || ! $this->recognizes($description, (float) $amount)) {
                throw new \RuntimeException('Os dados do ordenado no extrato são inválidos. Revê a data, a descrição e o valor.');
            }
            if (Income::where('workspace_id', $workspace->id)->where('user_id', $userId)
                ->where('salary_income_type', 'statement_salary')->whereDate('received_at', $date)
                ->where('amount', number_format((float) $amount, 2, '.', ''))->exists()) {
                continue;
            }
            $pending = PendingStatementSalary::firstOrCreate([
                'workspace_id' => $workspace->id,
                'user_id' => $userId,
                'received_at' => Carbon::parse($date)->startOfDay(),
                'amount' => number_format((float) $amount, 2, '.', ''),
            ], [
                'bank_statement_import_id' => $import->id,
                'bank_account_id' => $accountId,
                'description' => $description,
            ]);
            $created += (int) $pending->wasRecentlyCreated;
        }

        return $created;
    }

    public function pendingPayments(int $workspaceId, int $userId, string $contractChoice, array $rows, bool $lock = false): Collection
    {
        if (! ctype_digit($contractChoice)) {
            return collect();
        }
        $months = collect($rows)
            ->filter(fn (array $row): bool => Carbon::hasFormat((string) ($row['date'] ?? ''), 'Y-m-d'))
            ->map(fn (array $row): string => substr($row['date'], 0, 7))->unique()->all();
        $query = SalaryPayment::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)
            ->where('recurring_income_id', (int) $contractChoice)->whereIn('status', ['pending', 'late']);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->filter(fn (SalaryPayment $payment): bool => in_array(
            sprintf('%04d-%02d', $payment->payment_year, $payment->payment_month), $months, true,
        ))->values();
    }

    public function pendingChoiceKey(SalaryPayment $payment): string
    {
        return 'p'.$payment->id.'_'.substr(hash('sha256', json_encode($payment->getAttributes(), JSON_THROW_ON_ERROR)), 0, 16);
    }

    public function import(Workspace $workspace, int $userId, BankStatementImport $import, array $rows, string $contractChoice, int $accountId, array $pendingChoices): array
    {
        $account = BankAccount::query()
            ->onlyBankAccounts()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $userId)
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();
        if (strtoupper((string) $account->currency) !== 'EUR') {
            throw new \RuntimeException('Seleciona uma conta bancária em euros para importar este ordenado.');
        }

        foreach ($rows as $row) {
            $dateValue = (string) ($row['date'] ?? '');
            if (! Carbon::hasFormat($dateValue, 'Y-m-d')) {
                throw new \RuntimeException('A data do ordenado no extrato é inválida.');
            }
            $date = Carbon::createFromFormat('!Y-m-d', $dateValue);
            if (! $date || $date->toDateString() !== ($row['date'] ?? null)
                || $date->isFuture()
                || ! is_numeric($row['amount'] ?? null)
                || ! $this->recognizes((string) ($row['description'] ?? ''), (float) $row['amount'])) {
                throw new \RuntimeException('Os dados do ordenado no extrato são inválidos. Revê a data, a descrição e o valor.');
            }
        }

        $contract = ctype_digit($contractChoice)
            ? $this->matchingContracts((int) $workspace->id, $userId)->firstWhere('id', (int) $contractChoice)
            : null;
        if (! $contract) {
            throw new \RuntimeException('Seleciona um contrato existente válido da MIND.');
        }
        $contract = RecurringIncome::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();

        foreach ($this->pendingPayments((int) $workspace->id, $userId, (string) $contract->id, $rows, true) as $pending) {
            $choice = $pendingChoices[$this->pendingChoiceKey($pending)] ?? null;
            if (! in_array($choice, ['keep', 'replace'], true)) {
                throw new \RuntimeException('Escolhe como tratar cada previsão de salário pendente antes de confirmar.');
            }
            if ($choice === 'replace') {
                if ((float) $pending->bank_balance_amount > 0 || (float) $pending->meal_allowance_bank_balance_amount > 0) {
                    throw new \RuntimeException('A previsão já tem valores creditados. Revê o pagamento no contrato antes de o substituir.');
                }
                $pending->delete();
            }
        }

        $duplicates = 0;
        $created = 0;
        $seen = [];
        foreach ($rows as $row) {
            $date = Carbon::parse($row['date']);
            $amount = number_format((float) $row['amount'], 2, '.', '');
            $key = $date->toDateString().'|'.$amount;
            $alreadyRegistered = isset($seen[$key])
                || Income::query()
                    ->where('workspace_id', $workspace->id)->where('user_id', $userId)
                    ->where('salary_income_type', 'statement_salary')
                    ->whereDate('received_at', $date->toDateString())
                    ->where('amount', $amount)->exists()
                || SalaryPayment::query()
                    ->where('workspace_id', $workspace->id)->where('user_id', $userId)
                    ->where('recurring_income_id', $contract->id)->where('status', 'paid')
                    ->whereDate('paid_at', $date->toDateString())
                    ->where(fn ($query) => $query->where('bank_balance_amount', $amount)
                        ->orWhere(fn ($q) => $q->where('bank_balance_amount', 0)->where('net_received', $amount)))
                    ->exists();
            $seen[$key] = true;
            if ($alreadyRegistered) {
                $duplicates++;
                continue;
            }

            if (BankTransfer::query()->where('workspace_id', $workspace->id)->where('user_id', $userId)
                ->whereDate('transferred_at', $date->toDateString())->where('amount', $amount)
                ->where('description', trim($row['description']))->where('direction', 'in')->exists()) {
                throw new \RuntimeException('Este ordenado já está registado como transferência. Revê esse movimento antes de importar para evitar duplicações.');
            }

            Income::create([
                'workspace_id' => $workspace->id,
                'user_id' => $userId,
                'bank_statement_import_id' => $import->id,
                'salary_recurring_income_id' => $contract->id,
                'salary_income_type' => 'statement_salary',
                'bank_account_id' => $account->id,
                'description' => trim($row['description']),
                'amount' => $amount,
                'currency' => 'EUR',
                'received_at' => $date,
                'type' => 'Salário',
                'source' => 'emprego',
                'frequency' => 'pontual',
            ]);
            $created++;
        }

        return ['created' => $created, 'duplicates' => $duplicates];
    }

    private function normalize(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(mb_strtolower(trim($value)))));
    }
}
