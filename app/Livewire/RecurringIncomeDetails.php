<?php

namespace App\Livewire;

use App\Models\Income;
use App\Models\RecurringIncome;
use App\Models\SalaryDocument;
use App\Models\SalaryPayment;
use App\Services\BusinessAccessService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class RecurringIncomeDetails extends Component
{
    use WithFileUploads;

    public int $incomeId;
    public array $form = [];
    public array $movementForm = [];
    public bool $editing = false;
    public $logoFile = null;
    public $documentFile = null;
    public string $documentType = 'other';

    public function mount(int $recurringIncome): void
    {
        $this->incomeId = $recurringIncome;
        $record = $this->record();
        $this->form = $this->formFromRecord($record);
        $this->movementForm = ['description' => $record->description, 'amount' => '', 'received_at' => now()->toDateString(), 'bank_account_id' => '', 'notes' => ''];
    }

    private function record(): RecurringIncome
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        if ($workspace && in_array($workspace->type, ['business', 'company'], true)) {
            app(BusinessAccessService::class)->assert('view_financials', $user, $workspace);
        }

        return RecurringIncome::query()->with(['bankAccount', 'salaryPayments.bankAccount', 'salaryDocuments'])
            ->where('workspace_id', $user->current_workspace_id)->findOrFail($this->incomeId);
    }

    private function companyNameFor(RecurringIncome $record): string
    {
        $meta = $record->metadata ?? [];
        $name = $meta['company_name'] ?? $meta['employer_name'] ?? $meta['employer'] ?? $meta['pension_entity'] ?? '';
        return $name === '' && ($record->source === 'emprego' || str_contains(Str::lower((string) $record->description), 'mind')) ? 'MIND' : (string) $name;
    }

    private function detailTypeFor(RecurringIncome $record): string
    {
        $meta = $record->metadata ?? [];
        if (! empty($meta['detail_type'])) {
            return (string) $meta['detail_type'];
        }
        if (($meta['income_type'] ?? null) === 'meal_card_allowance') {
            return 'allowance';
        }
        if ($record->source === 'emprego' && (isset($meta['salary_gross']) || isset($meta['contract_type']) || isset($meta['position']))) {
            return 'salary';
        }

        return match ($record->source) {
            'imobiliario' => 'rent',
            'reforma' => 'pension',
            'freelance' => 'recurring_service',
            default => 'other',
        };
    }

    private function formFromRecord(RecurringIncome $record): array
    {
        $meta = $record->metadata ?? [];
        return [
            'description' => $record->description, 'amount' => $record->amount, 'day_of_month' => $record->day_of_month,
            'source' => $record->source ?: 'outro', 'frequency' => $record->frequency ?: 'mensal',
            'is_active' => (bool) $record->is_active, 'status' => $meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended'), 'notes' => $record->notes,
            'company_name' => $this->companyNameFor($record),
            'detail_type' => $this->detailTypeFor($record),
            'category' => $meta['category'] ?? '', 'subcategory' => $meta['subcategory'] ?? '',
            'start_date' => $meta['start_date'] ?? '', 'end_date' => $meta['end_date'] ?? '',
            'payment_method' => $meta['payment_method'] ?? '',
        ];
    }

    private function assertCanManage(): void
    {
        abort(403, 'Esta ficha é apenas de consulta. As alterações devem ser feitas na área de gestão de rendimentos.');
    }

    public function saveDetails(): void
    {
        $this->assertCanManage();
        $record = $this->record();
        $data = $this->validate([
            'form.description' => ['required', 'string', 'max:255'],
            'form.amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'form.day_of_month' => ['required', 'integer', 'between:1,31'],
            'form.source' => ['required', Rule::in(['emprego', 'imobiliario', 'freelance', 'investimento', 'reforma', 'bolsa', 'outro'])],
            'form.frequency' => ['required', Rule::in(['pontual', 'diario', 'semanal', 'quinzenal', 'mensal', 'trimestral', 'semestral', 'anual', 'variavel'])],
            'form.status' => ['required', Rule::in(['active', 'ended', 'suspended'])], 'form.notes' => ['nullable', 'string', 'max:5000'],
            'form.company_name' => ['nullable', 'string', 'max:255'],
            'form.detail_type' => ['required', Rule::in(['salary', 'allowance', 'rent', 'pension', 'recurring_service', 'other'])],
            'form.category' => ['nullable', 'string', 'max:120'], 'form.subcategory' => ['nullable', 'string', 'max:120'],
            'form.start_date' => ['nullable', 'date'], 'form.end_date' => ['nullable', 'date', 'after_or_equal:form.start_date'],
            'form.payment_method' => ['nullable', 'string', 'max:120'],
        ]);
        $meta = $record->metadata ?? [];
        foreach (['company_name', 'detail_type', 'category', 'subcategory', 'start_date', 'end_date', 'payment_method'] as $key) {
            $value = $data['form'][$key] ?? null;
            if ($value === null || $value === '') {
                unset($meta[$key]);
            } else {
                $meta[$key] = $value;
            }
        }
        $meta['contract_status'] = $data['form']['status'];
        $record->fill([
            'description' => $data['form']['description'], 'amount' => $data['form']['amount'],
            'day_of_month' => $data['form']['day_of_month'], 'source' => $data['form']['source'],
            'frequency' => $data['form']['frequency'], 'is_active' => $data['form']['status'] === 'active',
            'notes' => $data['form']['notes'] ?: null, 'metadata' => $meta,
        ])->save();
        $this->form = $this->formFromRecord($record->fresh());
        $this->editing = false;
        $this->dispatch('toast', text: 'Dados do rendimento atualizados.');
    }

    public function addMovement(): void
    {
        $this->assertCanManage();
        $record = $this->record();
        abort_if($this->detailTypeFor($record) === 'salary', 422, 'Os pagamentos de salário são geridos no histórico salarial para evitar duplicações.');
        $data = $this->validate([
            'movementForm.description' => ['required', 'string', 'max:255'],
            'movementForm.amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'movementForm.received_at' => ['required', 'date'],
            'movementForm.bank_account_id' => ['nullable', 'integer'],
            'movementForm.notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $accountId = $data['movementForm']['bank_account_id'] ?: null;
        if ($accountId) {
            $query = \App\Models\BankAccount::query()->where('workspace_id', $record->workspace_id)->whereKey($accountId);
            if (auth()->user()->currentWorkspace?->type === 'personal') {
                $query->where('user_id', auth()->id());
            }
            abort_unless($query->exists(), 422, 'A conta bancária selecionada não pertence a este espaço.');
        }
        Income::create([
            'user_id' => auth()->id(), 'workspace_id' => $record->workspace_id, 'recurring_income_id' => $record->id,
            'bank_account_id' => $accountId, 'description' => $data['movementForm']['description'],
            'amount' => $data['movementForm']['amount'], 'received_at' => $data['movementForm']['received_at'],
            'type' => $record->description, 'source' => $record->source, 'frequency' => 'pontual',
            'currency' => strtoupper((string) (auth()->user()->currentWorkspace?->currency ?? 'EUR')),
            'notes' => $data['movementForm']['notes'] ?: null,
        ]);
        $this->movementForm = ['description' => $record->description, 'amount' => '', 'received_at' => now()->toDateString(), 'bank_account_id' => '', 'notes' => ''];
        $this->dispatch('toast', text: 'Recebimento associado ao rendimento.');
    }

    public function uploadLogo(): void
    {
        $this->assertCanManage();
        $this->validate(['logoFile' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $record = $this->record();
        $company = trim((string) ($this->form['company_name'] ?? $this->companyNameFor($record)));
        abort_if($company === '', 422, 'Indica primeiro o nome da entidade pagadora.');
        $path = $this->logoFile->storeAs('income-entity-logos/'.$record->workspace_id, Str::slug($company).'-'.Str::random(8).'.'.$this->logoFile->getClientOriginalExtension(), 'public');
        if (! $path) {
            throw new \RuntimeException('Não foi possível guardar a fotografia.');
        }
        foreach (RecurringIncome::query()->where('workspace_id', $record->workspace_id)->get() as $related) {
            if (Str::lower($this->companyNameFor($related)) === Str::lower($company)) {
                $meta = $related->metadata ?? [];
                $meta['company_name'] = $company;
                $meta['company_logo_path'] = $path;
                $meta['company_logo_hidden'] = false;
                $related->metadata = $meta;
                $related->save();
            }
        }
        $this->form['company_name'] = $company;
        $this->logoFile = null;
        $this->dispatch('toast', text: 'Fotografia guardada e associada aos rendimentos da mesma entidade.');
    }

    public function removeLogo(): void
    {
        $this->assertCanManage();
        $record = $this->record();
        $company = $this->companyNameFor($record);
        $path = $record->metadata['company_logo_path'] ?? null;
        foreach (RecurringIncome::query()->where('workspace_id', $record->workspace_id)->get() as $related) {
            if (Str::lower($this->companyNameFor($related)) === Str::lower($company)) {
                $meta = $related->metadata ?? [];
                unset($meta['company_logo_path']);
                $meta['company_logo_hidden'] = true;
                $related->metadata = $meta;
                $related->save();
            }
        }
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
        $this->dispatch('toast', text: 'Fotografia removida dos rendimentos desta entidade.');
    }

    public function uploadDocument(): void
    {
        $this->assertCanManage();
        $this->validate(['documentFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'], 'documentType' => ['required', Rule::in(['contract', 'payslip', 'irs', 'payment_proof', 'other'])]]);
        $record = $this->record();
        $path = $this->documentFile->store("income-documents/{$record->workspace_id}/{$record->user_id}/{$record->id}", 'local');
        if (! $path) {
            throw new \RuntimeException('Não foi possível guardar o documento.');
        }
        SalaryDocument::create([
            'recurring_income_id' => $record->id, 'user_id' => $record->user_id, 'workspace_id' => $record->workspace_id,
            'document_type' => $this->documentType, 'original_name' => $this->documentFile->getClientOriginalName(),
            'file_path' => $path, 'mime_type' => $this->documentFile->getMimeType() ?: 'application/octet-stream',
            'file_size' => $this->documentFile->getSize(),
        ]);
        $this->documentFile = null;
        $this->dispatch('toast', text: 'Documento guardado.');
    }

    private function documentsQuery()
    {
        $record = $this->record();
        return SalaryDocument::query()->where('recurring_income_id', $record->id)
            ->where('workspace_id', $record->workspace_id)->where('user_id', $record->user_id);
    }

    public function downloadDocument(int $id)
    {
        $document = $this->documentsQuery()->findOrFail($id);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);
        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function deleteDocument(int $id): void
    {
        $this->assertCanManage();
        $document = $this->documentsQuery()->findOrFail($id);
        if (! Storage::disk('local')->delete($document->file_path)) {
            throw new \RuntimeException('Não foi possível eliminar o documento.');
        }
        $document->delete();
        $this->dispatch('toast', text: 'Documento eliminado.');
    }

    public function deleteIncome(): mixed
    {
        abort(403, 'Esta ficha é apenas de consulta.');
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        if ($workspace && in_array($workspace->type, ['business', 'company'], true)) {
            app(BusinessAccessService::class)->assert('delete_financials', $user, $workspace);
        } else {
            abort_unless($user->isOwner(), 403);
        }
        $record = $this->record();
        foreach ($this->documentsQuery()->get() as $document) {
            if (Storage::disk('local')->exists($document->file_path) && ! Storage::disk('local')->delete($document->file_path)) {
                throw new \RuntimeException('Não foi possível eliminar um documento associado.');
            }
        }
        $record->delete();
        $this->dispatch('toast', text: 'Rendimento fixo eliminado.');
        return $this->redirectRoute('hub.incomes');
    }

    public function render()
    {
        $record = $this->record();
        $meta = $record->metadata ?? [];
        $companyName = $this->companyNameFor($record);
        $logoPath = $meta['company_logo_path'] ?? null;
        $logoUrl = ($meta['company_logo_hidden'] ?? false) ? null : ($logoPath && Storage::disk('public')->exists($logoPath) ? Storage::disk('public')->url($logoPath)
            : (($companyName !== '' && Str::lower($companyName) === 'mind' && file_exists(public_path('images/companies/mind.png'))) ? asset('images/companies/mind.png') : null));

        $movements = Income::query()->with('bankAccount')->where('workspace_id', $record->workspace_id)
            ->where(fn ($q) => $q->where('recurring_income_id', $record->id)->orWhere('salary_recurring_income_id', $record->id))
            ->orderByDesc('received_at')->orderByDesc('id')->get();
        $payments = SalaryPayment::query()->with('bankAccount')->where('workspace_id', $record->workspace_id)
            ->where('recurring_income_id', $record->id)
            ->orderByDesc('payment_year')->orderByDesc('payment_month')->get();
        $documents = $this->documentsQuery()->latest()->get();
        $paidPayments = $payments->where('status', 'paid');
        $movementValue = fn (Income $item) => (float) ($item->amount_converted ?? $item->amount);
        $receivedTotal = round($movements->sum($movementValue) + $paidPayments->sum('net_received'), 2);
        $monthTotal = $movements->filter(fn ($item) => $item->received_at?->isSameMonth(now()))->sum($movementValue)
            + $paidPayments->filter(fn ($item) => $item->paid_at?->isSameMonth(now()))->sum('net_received');
        $yearTotal = $movements->filter(fn ($item) => $item->received_at?->year === now()->year)->sum($movementValue)
            + $paidPayments->where('payment_year', now()->year)->sum('net_received');
        $statusKey = $meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended');
        $isCurrent = $statusKey === 'active';
        $occurrences = match ($record->frequency ?? 'mensal') {
            'diario' => 365,'semanal' => 52,'quinzenal' => 26,'mensal' => 12,'trimestral' => 4,'semestral' => 2,'anual' => 1, default => null
        };
        if ($record->source === 'emprego' && $this->detailTypeFor($record) === 'salary') {
            $occurrences = max(1, (int) ($meta['annual_payments'] ?? 12));
        }
        if (in_array($record->frequency, ['pontual', 'variavel'], true)) {
            $occurrences = null;
        }
        $annualProjection = $isCurrent && $occurrences !== null ? round((float) $record->amount * $occurrences, 2) : null;
        $chart = collect(range(11, 0))->map(function ($offset) use ($movements, $paidPayments, $movementValue) {
            $date = now()->copy()->subMonthsNoOverflow($offset);
            $total = $movements->filter(fn ($item) => $item->received_at?->year === $date->year && $item->received_at?->month === $date->month)->sum($movementValue);
            $total += $paidPayments->filter(fn ($item) => (int) $item->payment_year === $date->year && (int) $item->payment_month === $date->month)->sum('net_received');
            return ['label' => $date->translatedFormat('M y'), 'total' => (float) $total];
        });
        $chartMax = max(1, (float) $chart->max('total'));
        $nextPayment = null;
        if ($isCurrent && ($record->frequency ?? 'mensal') === 'mensal') {
            $nextPayment = $record->paymentDateInMonth(now());
            if ($nextPayment->lt(now()->startOfDay())) {
                $nextPayment = $record->paymentDateInMonth(now()->addMonthNoOverflow());
            }
        }
        $detailType = $this->detailTypeFor($record);
        $gross = $meta['salary_gross'] ?? $meta['gross_amount'] ?? $meta['rental_gross'] ?? $meta['pension_gross'] ?? null;
        $tax = $meta['calculated_irs'] ?? $meta['tax_amount'] ?? null;
        $deductions = $meta['calculated_ss'] ?? $meta['other_deductions'] ?? null;
        $currency = strtoupper((string) (auth()->user()->currentWorkspace?->currency ?? 'EUR'));
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        $canManage = ! $user->isViewer();
        $canDelete = $user->isOwner();
        if ($workspace && in_array($workspace->type, ['business', 'company'], true)) {
            $canManage = app(BusinessAccessService::class)->can('manage_financials', $user, $workspace);
            $canDelete = app(BusinessAccessService::class)->can('delete_financials', $user, $workspace);
        }
        $accounts = \App\Models\BankAccount::query()->where('workspace_id', $record->workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->orderBy('name')->get();

        return view('livewire.recurring-income-details', compact(
            'record', 'meta', 'companyName', 'logoUrl', 'movements', 'payments', 'documents', 'receivedTotal', 'monthTotal', 'yearTotal',
            'annualProjection', 'chart', 'chartMax', 'nextPayment', 'gross', 'tax', 'deductions', 'currency', 'canManage', 'canDelete', 'accounts', 'movementValue', 'statusKey', 'detailType'
        ));
    }
}
