<?php

namespace App\Livewire;

use App\Models\BankAccount;
use App\Models\Category;
use App\Models\Expense;
use App\Models\PriceHistory;
use App\Services\PriceComparisonService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class CategoryHub extends Component
{
    use WithFileUploads;

    public $slug;

    public string $categoryFilter = 'all';

    public $title;

    public $icon;

    public $subcategories = [];

    public $dbName;

    public $amount;

    public $customSubcategory;

    public $description;

    public $spent_at;

    public $subcategory;

    public $meta = [];

    public $currency = 'EUR';

    // Destino do pagamento: conta bancária ou dinheiro físico (vazio = físico)
    public $bankAccountId = '';

    public bool $transportPassMode = false;

    public $transportPassName = 'Passe mensal';

    public $transportPassAmount;

    public $transportPassStartedAt;

    public $transportPassPaymentMethod = 'card';

    public bool $transportPassPaidByCompany = false;

    public $receipt;

    public $document;

    public $scannerReceipt;

    public ?string $invoiceScanId = null;

    public ?int $invoiceScanStartedAt = null;

    public ?string $pendingDocumentPath = null;

    public ?string $pendingDocumentName = null;

    public ?string $pendingDocumentMime = null;

    public ?string $savedDocumentPath = null;

    public $budgetLimit;

    public $editingBudget = false;

    public $isScanning = false;

    public bool $openScannedExpenseForm = false;

    public $scannedData = [];

    public $editingId = null;

    public $scanSuccess = false;

    public $scanError = '';

    public array $aiQuota = [];

    public ?array $duplicateExpenseWarning = null;

    public bool $allowDuplicateExpense = false;

    public function refreshScannerQuota(): void
    {
        $this->aiQuota = app(\App\Services\OpenRouterQuotaService::class)->dailyQuota(true);
    }

    protected $rules = [
        'receipt' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',
        'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
    ];

    public function updatedDocument(): void
    {
        $this->resetValidation('document');
        $this->scanError = '';
        $this->scanSuccess = false;
        if (! $this->document) {
            return;
        }
        try {
            $this->validate(['document' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:20480']);
            $this->scanReceiptWithAI();
        } catch (ValidationException $e) {
            $this->scanError = 'Ficheiro inválido: '.collect($e->errors())->flatten()->first();
            $this->document = null;
        }
    }

    public function updatedReceipt(): void
    {
        $this->resetValidation('receipt');
        $this->scanError = '';

        try {
            $this->validate([
                'receipt' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',
            ]);
        } catch (ValidationException $e) {
            $this->scanError = 'Ficheiro inválido: '.collect($e->errors())->flatten()->first();
            $this->receipt = null;
        }
    }

    public function updatedPhoto()
    {
        $this->validate([
            'photo' => 'image|max:5120',
        ]);
    }

    #[Computed]
    public function bankAccounts()
    {
        $query = BankAccount::where('workspace_id', auth()->user()->current_workspace_id)
            ->whereNotIn('type', ['investimento', 'investimentos']);
        if (auth()->user()->currentWorkspace?->type === 'personal') {
            $query->where('user_id', auth()->id());
        }
        return $query->orderBy('name')->get();
    }

    // ─────────────────────────────────────────────────────────────────
    //  MOUNT
    // ─────────────────────────────────────────────────────────────────
    #[\Livewire\Attributes\Locked]
    public ?int $mobileRecentExpenseId = null;

    public function mount($slug, ?int $mobileRecentExpenseId = null): void
    {
        $this->slug = $slug;
        $this->mobileRecentExpenseId = $mobileRecentExpenseId;
        $this->spent_at = now()->format('Y-m-d');
        $this->currency = auth()->user()->currentWorkspace->currency ?? 'EUR';
        $this->setHubConfig();
        if ($mobileRecentExpenseId) {
            $expense = \App\Support\MobileRecord::find('expense', $mobileRecentExpenseId);
            abort_unless($expense->category?->slug === $slug, 404);
            $this->dbName = $expense->category->name;
        }

        // A revisão de uma fatura já analisada não precisa de consultar a quota
        // externa da IA; evita atrasar a abertura do formulário no telemóvel.
        if (! $mobileRecentExpenseId && ! request()->boolean('open_scan_review')) {
            $this->refreshScannerQuota();
        }

        $pendingScanKey = 'pending_expense_scan:'.auth()->user()->current_workspace_id.':'.auth()->id();
        $pendingScan = null;
        if (request()->boolean('open_scan_review')) {
            $scanId = request()->query('scan_id');
            if (is_string($scanId) && Str::isUuid($scanId)) {
                $scanCacheKey = 'invoice_scan:'.auth()->id().':'.auth()->user()->current_workspace_id.':'.$scanId;
                $cachedScan = Cache::get($scanCacheKey);
                if (
                    is_array($cachedScan)
                    && ($cachedScan['status'] ?? null) === 'completed'
                    && (int) ($cachedScan['user_id'] ?? 0) === (int) auth()->id()
                    && (int) ($cachedScan['workspace_id'] ?? 0) === (int) auth()->user()->current_workspace_id
                    && is_array($cachedScan['data'] ?? null)
                ) {
                    $pendingScan = [
                        'data' => $cachedScan['data'],
                        'document_path' => $cachedScan['document_path'] ?? null,
                        'document_name' => $cachedScan['document_name'] ?? null,
                        'document_mime' => $cachedScan['document_mime'] ?? null,
                    ];
                }
            }

            $pendingScan ??= session()->get($pendingScanKey);
        }

        if (request()->boolean('open_scan_review') && is_array($pendingScan)) {
            $result = $pendingScan['data'] ?? $pendingScan;
            $toNumber = static function ($value): ?float {
                if ($value === null || $value === '') {
                    return null;
                }
                if (is_string($value)) {
                    $value = str_replace([' ', "\u{00A0}", '€'], '', $value);
                    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
                        $value = str_replace(['.', ','], ['', '.'], $value);
                    } else {
                        $value = str_replace(',', '.', $value);
                    }
                }
                return is_numeric($value) ? (float) $value : null;
            };

            // Mantém em branco os dados que a fatura não permite identificar.
            $this->subcategory = null;
            $suggestedSubcategory = mb_strtolower(trim((string) ($result['subcategory'] ?? '')));
            foreach ($this->subcategories as $availableSubcategory) {
                if ($suggestedSubcategory !== '' && (
                    Str::contains(mb_strtolower($availableSubcategory), $suggestedSubcategory) ||
                    Str::contains($suggestedSubcategory, mb_strtolower($availableSubcategory))
                )) {
                    $this->subcategory = $availableSubcategory;
                    break;
                }
            }

            // A análise compacta pode não devolver a subcategoria.
            // Nesse caso, usa "Outros" como opção neutra válida em vez de bloquear a gravação.
            if (blank($this->subcategory)) {
                if (! in_array('Outros', $this->subcategories, true)) {
                    $this->subcategories[] = 'Outros';
                }
                $this->subcategory = 'Outros';
            }

            $this->amount = $toNumber($result['amount'] ?? null)
                ?? $toNumber($result['gross_amount'] ?? null)
                ?? $toNumber($result['net_amount'] ?? null);
            $this->spent_at = ! empty($result['date']) ? $result['date'] : '';
            $store = trim((string) ($result['store'] ?? ''));
            $description = trim((string) ($result['description'] ?? ''));
            $itemName = trim((string) ($result['item_name'] ?? ''));
            $this->description = $description;

            // O scanner da página "Todas as Despesas" devolve "description",
            // mas o formulário do Hub apresenta a compra em meta.item_name.
            if ($itemName === '' && $description !== '') {
                $itemName = $description;
            }
            if ($itemName !== '') {
                $this->meta['item_name'] = $itemName;
            }
            if ($store !== '') {
                $this->meta['local'] = $store;
            }

            $numericKeys = ['quantity', 'unit_price', 'vat_rate', 'gross_amount', 'net_amount', 'vat_amount', 'amount_tendered', 'change_amount'];
            $metaKeys = [
                'item_name', 'time', 'quantity', 'unit', 'local', 'unit_price', 'vat_rate',
                'gross_amount', 'net_amount', 'vat_amount', 'tax_incidence',
                'amount_tendered', 'change_amount', 'payment_condition', 'payment_method',
                'company_nif', 'customer_nif', 'invoice_number', 'notes',
            ];
            $result['local'] = $result['store'] ?? null;
            foreach ($metaKeys as $key) {
                $value = $result[$key] ?? null;
                if ($value !== null && $value !== '') {
                    $this->meta[$key] = in_array($key, $numericKeys, true)
                        ? $toNumber($value)
                        : trim((string) $value);
                }
            }

            $this->pendingDocumentPath = $pendingScan['document_path'] ?? null;
            if ($this->pendingDocumentPath) {
                session()->put('pending_expense_scan_preview:'.auth()->user()->current_workspace_id.':'.auth()->id(), $this->pendingDocumentPath);
            }
            $this->pendingDocumentName = $pendingScan['document_name'] ?? null;
            $this->pendingDocumentMime = $pendingScan['document_mime'] ?? null;

            // Guarda uma impressão digital da imagem e procura o mesmo produto
            // associado à mesma imagem em despesas já registadas neste workspace.
            $pendingDisk = Storage::disk('public');
            $pendingFilePath = $this->pendingDocumentPath && $pendingDisk->exists($this->pendingDocumentPath)
                ? $pendingDisk->path($this->pendingDocumentPath)
                : null;
            $invoiceFingerprint = $pendingFilePath ? hash_file('sha256', $pendingFilePath) : null;
            if (is_string($invoiceFingerprint) && $invoiceFingerprint !== '') {
                $this->meta['invoice_fingerprint'] = $invoiceFingerprint;
                $normalizedItemName = Str::lower(Str::squish((string) ($this->meta['item_name'] ?? '')));
                if ($normalizedItemName !== '') {
                    $user = auth()->user();
                    $existingExpensesQuery = Expense::query()
                        ->where('workspace_id', $user->current_workspace_id)
                        ->whereNotNull('receipt_path')
                        ->when($user->currentWorkspace?->type === 'personal', fn ($query) => $query->where('user_id', $user->id));
                    foreach ($existingExpensesQuery->get(['id', 'description', 'amount', 'spent_at', 'receipt_path', 'metadata']) as $existingExpense) {
                        $existingMeta = is_array($existingExpense->metadata) ? $existingExpense->metadata : [];
                        $existingItemName = Str::lower(Str::squish((string) ($existingMeta['item_name'] ?? $existingExpense->description ?? '')));
                        if ($existingItemName !== $normalizedItemName) {
                            continue;
                        }

                        $existingFingerprint = $existingMeta['invoice_fingerprint'] ?? null;
                        if (! $existingFingerprint && $existingExpense->receipt_path && Storage::disk('public')->exists($existingExpense->receipt_path)) {
                            $existingFingerprint = hash_file('sha256', Storage::disk('public')->path($existingExpense->receipt_path));
                        }

                        if (is_string($existingFingerprint) && hash_equals($existingFingerprint, $invoiceFingerprint)) {
                            $this->duplicateExpenseWarning = [
                                'id' => $existingExpense->id,
                                'product' => $this->meta['item_name'],
                                'amount' => (float) $existingExpense->amount,
                                'date' => $existingExpense->spent_at?->format('d/m/Y'),
                            ];
                            break;
                        }
                    }
                }
            }

            $this->scanSuccess = true;
            $this->scannedData = $result;
            $this->openScannedExpenseForm = true;
            $this->dispatch('open-scanned-expense-form');

            // Só limpa os dados temporários depois de os carregar para o formulário.
            session()->forget($pendingScanKey);
        }

        $categoryQuery = Category::where('name', $this->dbName)
            ->where('workspace_id', auth()->user()->current_workspace_id);
        if (auth()->user()->currentWorkspace?->type === 'personal') {
            $categoryQuery->where('user_id', auth()->id());
        }
        $category = $categoryQuery->first();

        $this->budgetLimit = $category ? (float) $category->budget_limit : 0;

        if ($expenseId = request()->integer('open_expense')) {
            $this->editExpense($expenseId);
        } elseif (request()->boolean('open_new')) {
            $this->dispatch('open-add-expense-modal');
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  HUB CONFIG
    // ─────────────────────────────────────────────────────────────────
    private function setHubConfig(): void
    {
        // A página Todas as categorias apresenta a visão global.
        if (Str::slug((string) $this->slug) === 'todas-as-categorias') {
            $this->dbName = null;
            $this->title = 'Todas as categorias';
            $this->icon = 'squares-2x2';
            $this->subcategories = [];
            return;
        }

        // 1. Configurações para as categorias "estáticas" (estilos e labels)
        $configs = [
            'carro' => ['db' => 'Carro',       'title' => 'Carro',        'icon' => 'truck',         'subs' => ['Gasolina', 'Manutenção', 'Seguro', 'Portagens', 'Estacionamento', 'Lavagem', 'Multa', 'Inspeção']],
            'casa' => ['db' => 'Casa',         'title' => 'Casa',         'icon' => 'home',          'subs' => ['Renda', 'Luz/Água', 'Internet', 'Gás', 'Condomínio', 'Obras', 'Mobiliário', 'Limpeza']],
            'alimentacao' => [
                'db' => 'Alimentação',
                'title' => 'Alimentação',
                'icon' => 'shopping-cart',
                'subs' => [
                    'Supermercado / Hiper',
                    'Restaurante / Almoço',
                    'Jantares Sociais / Grupo',
                    'Café & Snacks',
                    'Padaria & Padaria',
                    'Takeaway (Uber/Glovo)',
                    'Fast Food',
                    'Mercado & Frescos',
                    'Talho & Peixaria',
                    'Bares & Saídas à Noite',
                    'Suplementos & Nutrição',
                    'Cantina / Refeitório',
                    'Máquinas de Vending',
                    'Pequeno-almoço Fora',
                    'Guloseimas & Doces',
                    'Outro',
                ],
            ],
            'saude' => ['db' => 'Saúde',        'title' => 'Saúde',        'icon' => 'heart',         'subs' => ['Consulta', 'Farmácia', 'Exame', 'Dentista', 'Óptica', 'Ginásio', 'Seguro Saúde']],
            'tecnologia' => ['db' => 'Tecnologia',   'title' => 'Tecnologia',   'icon' => 'cpu-chip',      'subs' => ['Software', 'Hardware', 'Subscrição', 'Domínio', 'Hosting', 'Acessório', 'Reparação']],
            'educacao' => ['db' => 'Educação',     'title' => 'Educação',     'icon' => 'academic-cap',  'subs' => ['Propinas', 'Livros', 'Curso', 'Certificação', 'Material', 'Formação']],
            'emprestimos' => ['db' => 'Empréstimos',  'title' => 'Empréstimos',  'icon' => 'banknotes',     'subs' => ['Prestação', 'Juros', 'Amortização', 'Seguro Associado']],
            'seguros' => ['db' => 'Seguros',        'title' => 'Seguros',        'icon' => 'shield-check',  'subs' => ['Automóvel', 'Habitação', 'Saúde', 'Vida', 'Multirriscos']],
            'transporte' => ['db' => 'Transporte',     'title' => 'Transporte',     'icon' => 'bolt',          'subs' => ['Metro', 'Autocarro', 'Comboio', 'Táxi', 'Uber/Bolt', 'Bilhete']],
            'entretenimento' => ['db' => 'Entretenimento', 'title' => 'Entretenimento', 'icon' => 'film',          'subs' => ['Cinema', 'Streaming', 'Concertos', 'Jogos', 'Lazer', 'Viagens']],
            'outras' => ['db' => 'Outras',         'title' => 'Outras',         'icon' => 'ellipsis-horizontal', 'subs' => ['Geral', 'Outros']],
        ];

        // Se for uma das categorias base, carrega a config manual (Lógica que aceita variações como -2, -3)
        $configKey = null;
        foreach (array_keys($configs) as $key) {
            if (str_starts_with($this->slug, $key)) {
                $configKey = $key;
                break;
            }
        }

        if ($configKey) {
            $c = $configs[$configKey];
            $this->dbName = $c['db'];
            $this->title = $c['title'];
            $this->icon = $c['icon'];
            $this->subcategories = $c['subs'];

            return;
        }

        // 2. Se não for fixa, procura na base de dados pelo SLUG
        $workspaceId = auth()->user()->current_workspace_id;

        $categoryQuery = Category::where('workspace_id', $workspaceId)
            ->where('slug', $this->slug);
        if (auth()->user()->currentWorkspace?->type === 'personal') {
            $categoryQuery->where('user_id', auth()->id());
        }
        $category = $categoryQuery->first();

        if (! $category) {
            $categoryQuery = Category::where('workspace_id', $workspaceId);
            if (auth()->user()->currentWorkspace?->type === 'personal') {
                $categoryQuery->where('user_id', auth()->id());
            }
            $category = $categoryQuery->get()
                ->first(fn (Category $c) => Str::slug($c->name) === $this->slug);
        }

        if ($category) {
            if (blank($category->slug)) {
                $category->slug = Category::uniqueSlugFor($category->name, $workspaceId, $category->id);
                $category->saveQuietly();
            }

            $this->dbName = $category->name;
            $this->title = $category->name;
            $this->icon = $category->icon ?? 'tag';
            $this->subcategories = ['Geral', 'Outros'];

            return;
        }

        abort(404);
    }

    // ─────────────────────────────────────────────────────────────────
    //  SCANNER IA
    // ─────────────────────────────────────────────────────────────────
    public function scanReceiptWithAI(): void
    {
        if ($this->isScanning) {
            return;
        }

        $this->scanSuccess = false;
        $this->scanError = '';
        $this->scannedData = [];
        $this->isScanning = true;
        $file = $this->document ?: $this->receipt;

        if (! $file) {
            $this->scanError = 'Seleciona primeiro uma fatura ou recibo.';
            $this->isScanning = false;
            return;
        }

        try {
            $path = $file->getRealPath();
            $contents = $path && is_file($path) ? file_get_contents($path) : false;
            if (! is_string($contents) || $contents === '') {
                throw new \RuntimeException('Não foi possível ler o ficheiro enviado.');
            }

            $result = app(\App\Services\InvoiceScanService::class)->analyse(
                $contents,
                $file->getClientOriginalName(),
                $file->getMimeType() ?: 'image/jpeg',
                $this->subcategories,
                'subcategory',
            );

            $toNumber = static function ($value): ?float {
                if ($value === null || $value === '') {
                    return null;
                }
                if (is_string($value)) {
                    $value = str_replace([' ', "\u{00A0}", '€'], '', trim($value));
                    if (preg_match('/^\\d{1,3}(\\.\\d{3})+(,\\d+)?$/', $value)) {
                        $value = str_replace(['.', ','], ['', '.'], $value);
                    } else {
                        $value = str_replace(',', '.', $value);
                    }
                }
                return is_numeric($value) ? (float) $value : null;
            };

            $amount = $toNumber($result['amount'] ?? null);
            if ($amount !== null) {
                $this->amount = $amount;
            }
            if (! empty($result['date'])) {
                $this->spent_at = $result['date'];
            }

            $store = trim((string) ($result['store'] ?? ''));
            $description = trim((string) ($result['description'] ?? ''));
            $itemName = trim((string) ($result['item_name'] ?? ''));
            $this->description = $description !== '' ? $description : ($itemName !== '' ? $itemName : $store);

            $numericKeys = ['quantity', 'unit_price', 'vat_rate', 'gross_amount', 'net_amount', 'vat_amount', 'amount_tendered', 'change_amount'];
            $metaKeys = [
                'item_name', 'time', 'quantity', 'unit', 'unit_price', 'vat_rate', 'gross_amount',
                'net_amount', 'vat_amount', 'tax_incidence', 'amount_tendered', 'change_amount',
                'payment_condition', 'payment_method', 'company_nif', 'customer_nif', 'invoice_number', 'notes',
            ];
            foreach ($metaKeys as $key) {
                $value = $result[$key] ?? null;
                if ($value !== null && $value !== '') {
                    $this->meta[$key] = in_array($key, $numericKeys, true)
                        ? $toNumber($value)
                        : trim((string) $value);
                }
            }
            if ($store !== '') {
                $this->meta['local'] = $store;
            }
            if (blank($this->meta['item_name'] ?? null) && $description !== '') {
                $this->meta['item_name'] = $description;
            }

            if (! empty($result['subcategory']) && in_array($result['subcategory'], $this->subcategories, true)) {
                $this->subcategory = $result['subcategory'];
            }

            $this->scannedData = $result;
            $this->scannedData['amount'] = $amount;
            $this->scanSuccess = true;
            $this->dispatch('toast', variant: 'success', text: 'Fatura analisada. Confirma os dados antes de guardar.');
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::error('CategoryHub invoice scan failed.', [
                'message' => $exception->getMessage(),
                'user_id' => auth()->id(),
                'workspace_id' => auth()->user()?->current_workspace_id,
            ]);
            $this->scanError = 'Não foi possível analisar a fatura: '.$exception->getMessage();
        } finally {
            $this->isScanning = false;
            $this->refreshScannerQuota();
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUDGET
    // ─────────────────────────────────────────────────────────────────

    public function openCreateModal(): void
    {
        $this->reset(['amount', 'description', 'subcategory', 'receipt', 'document', 'meta', 'scannedData', 'scanSuccess', 'scanError', 'editingId', 'bankAccountId', 'pendingDocumentPath', 'pendingDocumentName', 'pendingDocumentMime', 'savedDocumentPath']);
        $this->duplicateExpenseWarning = null;
        $this->allowDuplicateExpense = false;
        $this->spent_at = now()->format('Y-m-d');
        $this->transportPassMode = false;
        $this->transportPassName = 'Passe mensal';
        $this->transportPassAmount = null;
        $this->transportPassStartedAt = now()->format('Y-m-d');
        $this->transportPassPaymentMethod = 'card';
        $this->transportPassPaidByCompany = false;
    }

    public function openInvoiceScanner(): void
    {
        $this->resetValidation('scannerReceipt');
        $this->scanError = '';
        $this->scannerReceipt = null;
        $this->isScanning = false;
        $this->invoiceScanId = null;
        $this->invoiceScanStartedAt = null;
        $this->refreshScannerQuota();
    }

    public function updatedScannerReceipt(): void
    {
        $this->resetValidation('scannerReceipt');
        $this->scanError = '';

        try {
            $this->validate([
                'scannerReceipt' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
            ]);
        } catch (ValidationException $exception) {
            $this->scanError = 'Ficheiro inválido: '.collect($exception->errors())->flatten()->first();
            $this->scannerReceipt = null;
        }
    }

    public function scanInvoiceForCategory(): void
    {
        if ($this->isScanning) {
            return;
        }

        if (auth()->user()->isViewer()) {
            $this->scanError = 'Apenas utilizadores com permissões de edição podem criar despesas.';
            return;
        }

        $this->scanError = '';

        try {
            $this->validate([
                'scannerReceipt' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
            ]);
        } catch (ValidationException $exception) {
            $this->scanError = 'Ficheiro inválido: '.collect($exception->errors())->flatten()->first();
            return;
        }

        $user = auth()->user();
        if (blank(config('services.openrouter.api_key'))) {
            $this->scanError = 'A chave OpenRouter não está configurada.';
            return;
        }

        if (($this->aiQuota['available'] ?? false) && (int) ($this->aiQuota['remaining'] ?? 0) <= 0) {
            $this->scanError = 'A quota diária gratuita do OpenRouter está esgotada. A reposição ocorre às 00:00 UTC.';
            return;
        }

        $storedPath = $this->scannerReceipt->store('expenses/pending-scans', 'public');
        if (! $storedPath) {
            $this->scanError = 'Não foi possível guardar temporariamente a fatura.';
            return;
        }

        $scanId = (string) Str::uuid();
        $cacheKey = 'invoice_scan:'.$user->id.':'.$user->current_workspace_id.':'.$scanId;
        $this->invoiceScanId = $scanId;
        $this->invoiceScanStartedAt = now()->timestamp;
        $this->isScanning = true;

        Cache::put($cacheKey, [
            'status' => 'processing',
            'started_at' => now()->timestamp,
            'user_id' => (int) $user->id,
            'workspace_id' => (int) $user->current_workspace_id,
        ], now()->addMinutes(20));

        try {
            dispatch(new \App\Jobs\ProcessInvoiceScan(
                $cacheKey,
                $storedPath,
                $this->scannerReceipt->getClientOriginalName(),
                $this->scannerReceipt->getMimeType() ?: 'image/jpeg',
                array_values($this->subcategories),
                (int) $user->id,
                (int) $user->current_workspace_id,
                'subcategory',
            ));
        } catch (\Throwable $exception) {
            Log::error('CategoryHub invoice scanner: could not enqueue analysis.', [
                'message' => $exception->getMessage(),
                'user_id' => $user->id,
                'workspace_id' => $user->current_workspace_id,
            ]);

            Cache::put($cacheKey, [
                'status' => 'failed',
                'error' => 'Não foi possível iniciar o processamento em segundo plano. Confirma se o worker da fila está ativo e tenta novamente.',
            ], now()->addMinutes(20));

            $this->isScanning = false;
            $this->invoiceScanId = null;
            $this->invoiceScanStartedAt = null;
            $this->scanError = 'Não foi possível iniciar o processamento em segundo plano. Confirma se o worker da fila está ativo e tenta novamente.';
        }
    }

    public function checkCategoryInvoiceScan(): void
    {
        if (! $this->isScanning || blank($this->invoiceScanId)) {
            return;
        }

        $user = auth()->user();
        $cacheKey = 'invoice_scan:'.$user->id.':'.$user->current_workspace_id.':'.$this->invoiceScanId;
        $scan = Cache::get($cacheKey);

        if (! is_array($scan)) {
            $startedAt = $this->invoiceScanStartedAt ?? now()->timestamp;
            if (now()->timestamp - $startedAt <= 180) {
                return;
            }

            $this->isScanning = false;
            $this->invoiceScanId = null;
            $this->invoiceScanStartedAt = null;
            $this->scanError = 'Não foi recebido qualquer resultado do processamento após 3 minutos. Verifica se o worker da fila está ativo e tenta novamente.';
            return;
        }

        if (($scan['status'] ?? null) === 'processing') {
            $startedAt = (int) ($scan['started_at'] ?? now()->timestamp);
            if (now()->timestamp - $startedAt <= 180) {
                return;
            }

            $scan = [
                'status' => 'failed',
                'error' => 'A análise excedeu o tempo máximo de espera. A fila pode não estar ativa. Tenta novamente; não foi criada qualquer despesa.',
            ];
            Cache::put($cacheKey, $scan, now()->addMinutes(5));
        }

        $scanId = $this->invoiceScanId;
        $this->isScanning = false;
        $this->invoiceScanId = null;
        $this->invoiceScanStartedAt = null;

        if (($scan['status'] ?? null) !== 'completed') {
            $this->scanError = $scan['error'] ?? 'Não foi possível analisar a fatura.';
            return;
        }

        Cache::put($cacheKey, $scan, now()->addMinutes(10));
        session()->put('pending_expense_scan:'.$user->current_workspace_id.':'.$user->id, [
            'data' => $scan['data'],
            'document_path' => $scan['document_path'],
            'document_name' => $scan['document_name'],
            'document_mime' => $scan['document_mime'],
        ]);

        $this->redirect(route('hub.category', [
            'slug' => $this->slug,
            'open_scan_review' => 1,
            'scan_id' => $scanId,
        ]));
    }

    public function editExpense(int $id)
    {
        $expense = Expense::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->findOrFail($id);

        if ($expense->category?->slug === $this->slug) {
            $this->dbName = $expense->category->name;
        }
        $this->editingId = $expense->id;
        $this->savedDocumentPath = $expense->receipt_path && Storage::disk('public')->exists($expense->receipt_path)
            ? $expense->receipt_path
            : null;
        $this->pendingDocumentPath = null;
        $this->pendingDocumentName = null;
        $this->pendingDocumentMime = null;
        $this->document = null;
        $this->amount = $expense->amount;
        $this->currency = $expense->currency ?: (auth()->user()->currentWorkspace->currency ?? 'EUR');
        $this->spent_at = $expense->spent_at->format('Y-m-d');
        $this->subcategory = trim((string) $expense->subcategory);
        $this->description = $expense->description;
        if (! in_array($this->subcategory, $this->subcategories)) {
            $this->customSubcategory = $expense->subcategory === null ? null : $this->subcategory;
            $this->subcategory = 'Outro';
        }
        // Carregar os metadados (campos personalizados)
        $metaRaw = $expense->metadata;
        $this->meta = is_array($metaRaw) ? $metaRaw : (json_decode($metaRaw, true) ?? []);
        if (! array_key_exists('vat_amount', $this->meta) && (float) $expense->vat_amount > 0) {
            $this->meta['vat_amount'] = $expense->vat_amount;
        }
        $this->bankAccountId = ($this->meta['payment_source'] ?? null) === 'meal_card'
            ? 'meal_card'
            : ($expense->bank_account_id ?: '');

        // Abre o modal via Alpine
        $this->dispatch('open-add-expense-modal');
    }

    #[\Livewire\Attributes\On('mobile-open-recent-scanned-expense')]
    public function openRecentScannedExpense(int $id): void
    {
        abort_unless($this->mobileRecentExpenseId === $id, 404);
        $expense = \App\Support\MobileRecord::find('expense', $id);
        abort_unless($expense->category?->slug === $this->slug && $expense->category?->name === $this->dbName, 404);
        $this->editExpense($id);
    }

    public function updateBudget(): void
    {
        $this->validate(['budgetLimit' => 'numeric|min:0']);

        $categoryQuery = Category::where('name', $this->dbName)
            ->where('workspace_id', auth()->user()->current_workspace_id);
        if (auth()->user()->currentWorkspace?->type === 'personal') {
            $categoryQuery->where('user_id', auth()->id());
        }
        $category = $categoryQuery->first();
        if ($category) {
            $category->update(['budget_limit' => $this->budgetLimit]);
        } else {
            Category::create([
                'name' => $this->dbName,
                'workspace_id' => auth()->user()->current_workspace_id,
                'user_id' => auth()->id(),
                'budget_limit' => $this->budgetLimit,
            ]);
        }

        $this->editingBudget = false;
        $this->dispatch('toast', text: 'Limite orçamental atualizado!');
    }

    // ─────────────────────────────────────────────────────────────────
    //  SAVE
    // ─────────────────────────────────────────────────────────────────
    public function confirmDuplicateExpense(): void
    {
        if (! $this->duplicateExpenseWarning) {
            return;
        }

        $this->allowDuplicateExpense = true;
        $this->duplicateExpenseWarning = null;
        $this->openScannedExpenseForm = true;
        $this->dispatch('open-scanned-expense-form');
    }

    public function cancelDuplicateExpense(): void
    {
        if ($this->pendingDocumentPath) {
            Storage::disk('public')->delete($this->pendingDocumentPath);
        }

        session()->forget('pending_expense_scan_preview:'.auth()->user()->current_workspace_id.':'.auth()->id());
        $this->reset([
            'amount', 'description', 'subcategory', 'receipt', 'document', 'meta',
            'scannedData', 'scanSuccess', 'scanError', 'editingId', 'bankAccountId',
            'pendingDocumentPath', 'pendingDocumentName', 'pendingDocumentMime',
            'savedDocumentPath', 'duplicateExpenseWarning', 'allowDuplicateExpense',
        ]);
        $this->spent_at = now()->format('Y-m-d');
        $this->dispatch('modal-close-add-expense');
        $this->dispatch('toast', text: 'Registo cancelado. Não foi adicionada uma despesa duplicada.');
    }

    public function save(): void
    {
        if ($this->mobileRecentExpenseId) {
            abort_if($this->transportPassMode, 403);
            abort_unless($this->editingId === $this->mobileRecentExpenseId, 403);
            \App\Support\MobileRecord::find('expense', $this->mobileRecentExpenseId);
        }
        if ($this->duplicateExpenseWarning && ! $this->allowDuplicateExpense) {
            return;
        }

        if (str_starts_with((string) $this->slug, 'transporte') && $this->transportPassMode) {
            $this->saveTransportPass();
            return;
        }

        try {
            $this->validate([
                'amount' => 'required|numeric|min:0.01',
                'spent_at' => 'required|date',
                'subcategory' => 'required',
                'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
                'meta.vat_amount' => 'nullable|numeric|min:0',
            ]);
        } catch (ValidationException $e) {
            $this->dispatch('toast', variant: 'error', text: 'Não foi possível confirmar: verifica os campos obrigatórios assinalados.');
            throw $e;
        }

        $isMealCardPayment = $this->bankAccountId === 'meal_card';

        if ($this->bankAccountId && ! $isMealCardPayment) {
            $accountQuery = BankAccount::where('workspace_id', auth()->user()->current_workspace_id);

            if (auth()->user()->currentWorkspace?->type === 'personal') {
                $accountQuery->where('user_id', auth()->id());
            }

            $account = $accountQuery->find($this->bankAccountId);

            if ($account) {
                $available = (float) $account->current_balance;
                $original = null;

                // Ao editar, devolve o valor antigo desta despesa antes de validar o novo montante
                if ($this->editingId) {
                    $originalQuery = Expense::where('workspace_id', auth()->user()->current_workspace_id);

                    if (auth()->user()->currentWorkspace?->type === 'personal') {
                        $originalQuery->where('user_id', auth()->id());
                    }

                    $original = $originalQuery->find($this->editingId);
                    if ($original && (int) $original->bank_account_id === (int) $this->bankAccountId
                        && $account->expenseAffectsCurrentBalance($original, $original->spent_at->toDateString())) {
                        $available += (float) $original->amount;
                    }
                }

                if ($account->expenseAffectsCurrentBalance($original, $this->spent_at) && (float) $this->amount > $available) {
                    $this->addError('bankAccountId', 'Saldo insuficiente nesta conta.');
                    $this->dispatch('toast', variant: 'error', text: 'Saldo insuficiente em "'.$account->name.'": disponível '.number_format($available, 2, ',', '.').'€.');

                    return;
                }
            }
        }

        $existingExpense = $this->editingId
            ? Expense::where('workspace_id', auth()->user()->current_workspace_id)
                ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
                ->findOrFail($this->editingId)
            : null;
        $category = $existingExpense?->category?->slug === $this->slug
            ? $existingExpense->category
            : Category::firstOrCreate([
                'name' => $this->dbName,
                'workspace_id' => auth()->user()->current_workspace_id,
                'user_id' => auth()->id(),
            ]);

        $metadata = $this->meta;
        if ($isMealCardPayment) {
            $metadata['payment_source'] = 'meal_card';
        } elseif (($metadata['payment_source'] ?? null) === 'meal_card') {
            unset($metadata['payment_source']);
        }

        $data = [
            'user_id' => auth()->id(),
            'category_id' => $category->id,
            'subcategory' => ($this->subcategory === 'Outro') ? $this->customSubcategory : $this->subcategory,
            'amount' => $this->amount,
            'vat_amount' => is_numeric($this->meta['vat_amount'] ?? null) ? (float) $this->meta['vat_amount'] : 0,
            'currency' => $this->currency,
            'description' => $this->description,
            'spent_at' => $this->spent_at,
            'workspace_id' => auth()->user()->current_workspace_id,
            'bank_account_id' => $isMealCardPayment ? null : ($this->bankAccountId ?: null),
            'metadata' => ! empty($metadata) ? $metadata : null,
        ];

        $previousReceiptPath = $existingExpense?->receipt_path;

        if ($this->document) {
            $data['receipt_path'] = $this->document->store('expenses/receipts', 'public');
        } elseif ($this->pendingDocumentPath) {
            $disk = Storage::disk('public');
            if (! $disk->exists($this->pendingDocumentPath)) {
                throw new \RuntimeException('O documento temporário da fatura já não está disponível. Anexa-o novamente.');
            }

            $extension = pathinfo($this->pendingDocumentPath, PATHINFO_EXTENSION);
            $finalPath = 'expenses/receipts/'.Str::uuid().($extension ? '.'.$extension : '');

            // Copia primeiro para o destino definitivo; não apaga o anexo anterior antes de guardar.
            if (! $disk->copy($this->pendingDocumentPath, $finalPath)) {
                throw new \RuntimeException('Não foi possível preparar o documento da fatura para guardar.');
            }

            $data['receipt_path'] = $finalPath;
        }

        $user = auth()->user();

        if ($this->editingId) {
            $expense = $existingExpense;
            $expense->update($data);
            $msg = 'Registo atualizado! ✅';
        } else {
            $expense = Expense::create($data);
            $user->awardXp(20, 'despesa registada');
            $msg = 'Nova despesa adicionada! '.$user->xpToastText(20, 'despesa registada');
        }

        // Só remove o anexo antigo depois de a despesa ter sido guardada com sucesso.
        if ($previousReceiptPath && $expense->receipt_path && $previousReceiptPath !== $expense->receipt_path) {
            Storage::disk('public')->delete($previousReceiptPath);
        }
        if ($this->pendingDocumentPath && $expense->receipt_path !== $this->pendingDocumentPath) {
            Storage::disk('public')->delete($this->pendingDocumentPath);
        }

        try {
            $this->trackPriceHistory($expense, $category);
            app(PriceComparisonService::class)->recordFromExpense($expense, $category);
        } catch (\Throwable $analyticsError) {
            Log::warning('Expense saved but optional price analytics failed: '.$analyticsError->getMessage());
        }
        session()->forget('pending_expense_scan_preview:'.auth()->user()->current_workspace_id.':'.auth()->id());

        $this->reset(['amount', 'description', 'subcategory', 'receipt', 'document', 'meta', 'scannedData', 'scanSuccess', 'scanError', 'editingId', 'bankAccountId', 'pendingDocumentPath', 'pendingDocumentName', 'pendingDocumentMime', 'savedDocumentPath']);
        $this->spent_at = now()->format('Y-m-d');

        $this->dispatch('modal-close-add-expense');
        if ($this->mobileRecentExpenseId) {
            $this->dispatch('dashboard-record-created');
        }
        $this->dispatch('toast', variant: 'success', text: $msg);
    }

    private function saveTransportPass(): void
    {
        $this->validate([
            'transportPassName' => 'required|string|max:120',
            'transportPassAmount' => 'required|numeric|min:0.01',
            'transportPassStartedAt' => 'required|date',
            'transportPassPaymentMethod' => 'required|in:card,direct_debit,bank_transfer,paypal,cash',
            'transportPassPaidByCompany' => 'boolean',
        ]);

        $paidByCompany = (bool) $this->transportPassPaidByCompany;
        $user = auth()->user();
        $workspaceId = $user->current_workspace_id;

        $categoryQuery = Category::where('workspace_id', $workspaceId)->where('name', 'Transporte');
        if ($user->currentWorkspace?->type === 'personal') {
            $categoryQuery->where('user_id', $user->id);
        }

        $category = $categoryQuery->first();
        if (! $category) {
            $category = Category::create([
                'name' => 'Transporte',
                'workspace_id' => $workspaceId,
                'user_id' => $user->id,
                'icon' => 'truck',
                'color' => '#0ea5e9',
            ]);
        }

        $startDate = Carbon::parse($this->transportPassStartedAt);

        \App\Models\Subscription::create([
            'user_id' => $user->id,
            'workspace_id' => $workspaceId,
            'category_id' => $category->id,
            'name' => trim($this->transportPassName),
            'amount' => $this->transportPassAmount,
            'billing_day' => $startDate->day,
            'cycle' => 'monthly',
            'status' => 'active',
            'is_active' => true,
            'payment_method' => $this->transportPassPaymentMethod,
            'started_at' => $startDate->toDateString(),
            'renewal_date' => $startDate->copy()->addMonthNoOverflow()->toDateString(),
            'notes' => $paidByCompany
                ? 'Passe de transporte pago pela empresa. Excluído dos cálculos financeiros.'
                : 'Passe mensal de transporte.',
            'notify_before_billing' => false,
            'paid_by_company' => $paidByCompany,
        ]);

        \Illuminate\Support\Facades\Cache::forget("dashboard:subscriptions-monthly:{$workspaceId}:{$user->id}");
        $user->awardXp(20, 'passe mensal registado');
        $this->reset(['transportPassAmount', 'transportPassPaidByCompany']);
        $this->transportPassName = 'Passe mensal';
        $this->transportPassStartedAt = now()->format('Y-m-d');
        $this->transportPassPaymentMethod = 'card';
        $this->transportPassMode = false;
        $this->dispatch('modal-close-add-expense');
        $message = $paidByCompany
            ? 'Passe registado. Como é pago pela empresa, não entra nas tuas contas.'
            : 'Passe mensal adicionado às assinaturas.';
        $this->dispatch('toast', variant: 'success', text: $message);
    }

    // ─────────────────────────────────────────────────────────────────
    //  DELETE
    // ─────────────────────────────────────────────────────────────────
    public function deleteExpense(int $id): void
    {
        Expense::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->findOrFail($id)
            ->delete();

        $this->dispatch('toast', text: 'Registo eliminado.');
    }

    private function trackPriceHistory(Expense $expense, Category $category): void
    {
        $meta = is_array($expense->metadata) ? $expense->metadata : [];

        // 1. Pegamos os valores de forma segura
        $precoLitro = $meta['preco_litro'] ?? null;
        $precoUnitario = $meta['preco_unitario'] ?? $meta['unit_price'] ?? null;

        // 2. Definimos o preço final (Prioridade ao litro)
        $unitPrice = $precoLitro ?? $precoUnitario;

        // 3. Definimos o tipo de unidade de forma segura (usando as variáveis já protegidas)
        $unitType = $precoLitro ? 'litro' : ($precoUnitario ? 'unidade' : null);

        $merchant = $meta['local'] ?? $meta['supermercado'] ?? $meta['estabelecimento'] ?? $expense->subcategory;

        // 4. Só grava se houver um preço válido
        if ($unitPrice && is_numeric($unitPrice)) {
            PriceHistory::create([
                'workspace_id' => $expense->workspace_id,
                'category_id' => $category->id,
                'expense_id' => $expense->id,
                'unit_price' => $unitPrice,
                'unit_type' => $unitType,
                'merchant' => $merchant,
                'recorded_at' => $expense->spent_at,
            ]);
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  RENDER
    // ─────────────────────────────────────────────────────────────────
    public function render()
    {
        $user = auth()->user();
        $currentWs = $user->currentWorkspace;

        // 1. Identifica a visão global ou uma categoria específica.
        $isAllCategories = Str::slug((string) $this->slug) === 'todas-as-categorias';

        $categoryQuery = Category::where('name', $this->dbName)
            ->where('workspace_id', $currentWs->id);
        if ($currentWs->type === 'personal') {
            $categoryQuery->where('user_id', $user->id);
        }
        $category = $isAllCategories ? null : $categoryQuery->first();

        $categoryColor = $category->color ?? '#6366f1';

        $categoryFields = [];
        if ($category && $category->fields->count() > 0) {
            $categoryFields[$this->slug] = [
                'icon' => $category->icon ?? 'tag',
                'fields' => $category->fields->sortBy('order')->map(fn ($f) => [
                    'name' => $f->key,
                    'label' => $f->label,
                    'type' => $f->type,
                    'options' => $f->options ?? [],
                ])->toArray(),
            ];
        }

        if ($this->mobileRecentExpenseId) {
            return view('livewire.category-hub', [
                'categoryFields' => $categoryFields,
                'categoryColor' => $categoryColor,
            ]);
        }

        // Apenas as categorias ativas apresentadas no Cofre de Categorias,
        // pela mesma ordem definida no sistema.
        $categoryOrder = array_flip([
            'alimentação',
            'carro',
            'casa',
            'educação',
            'empréstimos',
            'entretenimento',
            'saúde',
            'seguros',
            'tecnologia',
            'transporte',
            'outros',
        ]);

        $filterCategories = Category::where('workspace_id', $currentWs->id)
            ->when($currentWs->type === 'personal', fn ($q) => $q->where('user_id', $user->id))
            ->get()
            ->filter(fn (Category $item) => array_key_exists(mb_strtolower(trim($item->name), 'UTF-8'), $categoryOrder))
            ->unique(fn (Category $item) => mb_strtolower(trim($item->name), 'UTF-8'))
            ->sortBy(fn (Category $item) => $categoryOrder[mb_strtolower(trim($item->name), 'UTF-8')])
            ->values();

        // 2. Query das despesas: todas as categorias ou apenas a categoria atual.
        $query = Expense::with(['bankAccount', 'category'])
            ->where('workspace_id', $currentWs->id)
            ->when($currentWs->type === 'personal', fn ($q) => $q->where('user_id', $user->id))
            ->when(! $isAllCategories, fn ($q) => $q->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('name', $this->dbName)))
            ->when($isAllCategories && $this->categoryFilter !== 'all', fn ($q) => $q->where('category_id', $this->categoryFilter));

        return view('livewire.category-hub', [
            'expenses' => (clone $query)->latest('spent_at')->get(),
            'spentThisMonth' => (clone $query)->whereMonth('spent_at', now()->month)->sum('amount'),
            'filterCategories' => $filterCategories,
            'isAllCategories' => $isAllCategories,
            'currentWs' => $currentWs,
            'categoryFields' => $categoryFields,
            'categoryColor' => $categoryColor,
            'canManage' => in_array($user->currentRole(), ['admin', 'editor', 'member'], true),
            'isOwner' => $user->isOwner(),
            'priceHistory' => $category ? PriceHistory::where('category_id', $category->id)
                ->where('workspace_id', $currentWs->id)
                ->when($currentWs->type === 'personal', fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('user_id', $user->id)))
                ->orderByDesc('recorded_at')
                ->limit(10)
                ->get() : collect(),
            'priceAnalysis' => $category
                ? app(PriceComparisonService::class)->getAnalysis($currentWs, $category)
                : null,
        ]);
    }
}
