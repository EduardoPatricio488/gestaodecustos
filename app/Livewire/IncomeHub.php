<?php

namespace App\Livewire;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\CalendarVacation;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\Income;
use App\Models\PendingStatementSalary;
use App\Models\RecurringIncome;
use App\Models\SalaryDocument;
use App\Models\SalaryPayment;
use App\Models\Workspace;
use App\Services\CurrencyService;
use App\Services\ContractDayOffSuggestions;
use App\Services\MealAllowanceWorkingDays;
use App\Services\PortugueseNetPayCalculator;
use App\Services\SalaryPaymentAutomationService;
use App\Services\StatementSalaryImportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth; // <--- FALTA ISTO
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class IncomeHub extends Component
{
    use WithFileUploads;

    public bool $dashboardMode = false;

    public bool $mobileMode = false;

    // Receita Extra
    public $description = '';

    public $amount = '';

    public string $currency = 'EUR';

    public bool $showExtraModal = false;

    public string $extraTab = 'general';

    public string $manualAllowanceType = 'holiday_allowance';

    public $manualAllowanceSalaryId = '';

    public $manualAllowanceAmount = '';

    public string $manualAllowanceDate = '';

    public string $manualAllowanceDestination = 'cash';

    public $received_at = '';

    public $extraSalaryId = '';

    public ?int $editingSalaryExtraIncomeId = null;

    public $serviceUnitAmount = '';

    public int $serviceQuantity = 1;

    public array $serviceFixedPrices = [];

    public array $serviceQuickQuantities = [];

    public string $extraDestination = 'cash';

    // Destino do dinheiro: conta bancária ou dinheiro físico (vazio = físico)
    public $bankAccountId = '';

    // Destino usado pelos modais de Rendimentos Fixos (partilhado, só 1 modal aberto de cada vez)
    public $recBankAccountId = '';

    public bool $showRaiseModal = false;

    public $raiseValue = 0;

    public $recRentalGross = 0;

    public $recRentalExpenses = 0;

    public $recPropertyType = 'arrendamento';

    public $recDescription = '';

    public bool $showPendingStatementSalaryPrompt = false;

    public string $pendingStatementSalaryAccountId = '';

    public array $pendingStatementSalaryChoices = [];

    #[Locked]
    public string $pendingStatementSalaryDecision = '';

    #[Locked]
    public string $pendingStatementSalaryCompany = '';

    #[Locked]
    public array $pendingStatementSalaryIds = [];

    #[Computed]
    public function pendingStatementSalaries()
    {
        if (! app(StatementSalaryImportService::class)->matchesCompany((string) $this->recDescription)) {
            return collect();
        }

        return PendingStatementSalary::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())->orderBy('received_at')->get();
    }

    #[Computed]
    public function pendingStatementCompanyNames(): array
    {
        return PendingStatementSalary::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())->exists() ? [StatementSalaryImportService::COMPANY] : [];
    }

    public function usePendingStatementCompany(): void
    {
        $company = $this->pendingStatementCompanyNames[0] ?? null;
        if ($company === null) {
            $this->dispatch('toast', variant: 'warning', text: 'Já não existe uma sugestão de empresa para este extrato.');

            return;
        }

        $this->recDescription = $company;
        $this->showPendingStatementSalaryPrompt = false;
        $this->pendingStatementSalaryDecision = '';
        $this->pendingStatementSalaryIds = [];
    }

    #[Computed]
    public function pendingStatementAccounts()
    {
        return BankAccount::onlyBankAccounts()->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())->where('currency', 'EUR')->orderBy('name')->get();
    }

    #[Computed]
    public function pendingStatementPayments()
    {
        $rows = $this->pendingStatementSalaries->map(fn (PendingStatementSalary $salary): array => [
            'date' => $salary->received_at->toDateString(),
        ])->all();

        return app(StatementSalaryImportService::class)->pendingPayments(
            (int) auth()->user()->current_workspace_id, (int) auth()->id(), (string) $this->editingFixedId, $rows,
        );
    }

    public function resolvePendingStatementSalaries(bool $associate): void
    {
        $this->pendingStatementSalaryDecision = $associate ? 'associate' : 'skip';
        $this->pendingStatementSalaryCompany = trim((string) $this->recDescription);
        $this->saveEmployment();
    }

    public string $recPosition = '';

    public string $recDepartment = '';

    public string $recContractType = 'sem_termo';

    public string $recContractStatus = 'active';

    public string $recStartDate = '';

    public string $recEndDate = '';

    public int $recAnnualPayments = 14;

    public int $recDuodecimosPercentage = 0;

    public string $recDuodecimosStartDate = '';

    public string $recCivilStatus = 'solteiro';

    public int $recDependents = 0;

    public string $recTaxRegion = 'continente';

    public string $recWithholdingStatus = 'normal';

    public float $recOtherComplements = 0;

    public float $recProductivityBonus = 0;

    public float $recOvertime = 0;

    public float $recOtherIncome = 0;

    public float $recOriginalMonthlyTotal = 0;

    public string $recHealthInsurance = '';

    public float $recExpenseAllowance = 0;

    public string $recAdditionalBenefits = '';

    public $contractScanPhoto = null;

    public $recCompanyLogoFile = null;

    public ?string $recCompanyLogoPath = null;

    public string $salaryFormMode = 'manual';

    public bool $contractScanProcessing = false;

    #[Locked]
    public array $contractScanSuggestions = [];

    #[Locked]
    public array $contractScanSummary = [];

    #[Locked]
    public bool $contractScanCompleted = false;

    #[Locked]
    public bool $showContractScanReview = false;

    #[Locked]
    public bool $contractScanReviewConfirmed = false;

    #[Locked]
    public bool $contractScanCloseModal = true;

    public array $contractScanSelectedDays = [];

    public function updatedContractScanPhoto(): void
    {
        $this->resetContractScanReview();
    }

    private function resetContractScanReview(): void
    {
        $this->contractScanSuggestions = [];
        $this->contractScanSummary = [];
        $this->contractScanSelectedDays = [];
        $this->contractScanCompleted = false;
        $this->showContractScanReview = false;
        $this->contractScanReviewConfirmed = false;
        $this->contractScanCloseModal = true;
    }

    public function cancelContractScanReview(): void
    {
        $this->showContractScanReview = false;
        $this->contractScanReviewConfirmed = false;
    }

    public function confirmContractScanReview(): void
    {
        abort_unless($this->contractScanCompleted && $this->showContractScanReview, 404);
        $this->showContractScanReview = false;
        $this->contractScanReviewConfirmed = true;
        try {
            $this->saveEmployment($this->contractScanCloseModal);
        } catch (ValidationException $exception) {
            $this->contractScanReviewConfirmed = false;
            throw $exception;
        }
    }

    public string $raiseMode = 'total'; // 'total' ou 'addition'

    public string $raiseNextDate = '';

    public bool $hasAnnualRaise = false;

    public $selectedFixedId;

    public $recSalaryGross = 0;

    public string $recBonusType = 'none';

    public $recBonusGross = 0;

    public $recBonusNet = '';

    #[Locked]
    public string $recBonusCalculationMode = 'gross';

    public bool $recBonusDeductIrs = true;

    public float $recBonusIrsPercentage = 0;

    public float $recBonusIrsAmount = 0;

    public bool $recBonusDeductSocialSecurity = true;

    public float $recBonusSocialSecurityPercentage = 11;

    public float $recBonusSocialSecurityAmount = 0;

    public string $recBonusDate = '';

    public bool $showSalaryBonusModal = false;

    public ?int $salaryBonusId = null;

    public ?int $mobileRecentBonusIncomeId = null;

    public bool $showCalendarBonusContractPicker = false;

    public array $calendarBonusContracts = [];

    public string $calendarBonusDate = '';

    public ?int $salaryIncomeHistoryId = null;

    public string $salaryIncomeHistoryType = 'service';

    public ?int $editingAnnualAllowanceId = null;

    public $annualAllowanceAmount = '';

    public int $statementExportMonth = 1;

    public int $statementExportYear = 2026;

    public ?int $salaryDetailsId = null;

    public ?int $salaryPaymentHistoryContractId = null;

    public string $salaryDetailsTab = 'overview';

    public array $salaryPaymentForm = [];

    public ?int $editingSalaryPaymentId = null;

    public $salaryDocumentFile = null;

    public string $salaryDocumentType = 'payslip';

    public $recMealAllowance = 0;

    public $recWorkingDays = 22;

    public bool $recSalaryReceivedThisMonth = false;

    public string $recSalaryDestination = 'cash';

    public string $recMealDestination = 'cash';

    public bool $recHolidayAllowanceSameAsSalary = true;

    public $recHolidayAllowanceGross = 0;

    public string $recHolidayAllowancePaymentDate = '';

    public bool $recChristmasAllowanceSameAsSalary = true;

    public $recChristmasAllowanceGross = 0;

    public string $recChristmasAllowancePaymentDate = '';

    public bool $recAllowancesInDuodecimos = false;

    public bool $recIrsJovem = false;

    public int $recIrsJovemYear = 1;

    public string $recIrsJovemStartYear = '';

    public bool $isRentalUpgrade = false;

    public $calculatedIRS = 0;

    public $calculatedIRSBeforeJovem = 0;

    public $calculatedIRSJovemSavings = 0;

    public float $calculatedIRSJovemRate = 0;

    public float $calculatedIRSJovemExemptIncome = 0;

    public $calculatedSS = 0;

    public $calculatedSA = 0;

    public $type = 'Extra';

    public $source = 'emprego';

    public $frequency = 'pontual';

    public $tax_estimate = '';

    public $notes = '';

    // Receita Fixa
    public $recWorkspaceId = '';

    public $recAmount = '';

    public $recDay = '';

    public $recSource = 'emprego';

    public $recFrequency = 'mensal';

    public $recTaxEstimate = '';

    public $totalExtras = 0;

    public $workspaceId = 0;

    public $recNotes = '';

    // ── Freelance / Recibos Verdes ──
    public $recFreelanceActivity = '';

    public $recFreelanceType = 'prestacao_servicos';

    public $recFreelanceGross = 0;

    public $recFreelanceExpenses = 0;

    public $recFreelanceWithholding = 0;

    public $recFreelanceFrequency = 'mensal';

    // ── Investimentos / Dividendos ──
    public $recInvestmentType = 'dividendos';

    public $recInvestmentName = '';

    public $recInvestmentAmount = 0;

    public $recInvestmentExpenses = 0;

    public $recInvestmentFrequency = 'mensal';

    // ── Reforma / Pensão ──
    public $recPensionType = 'velhice';

    public $recPensionEntity = '';

    public $recPensionGross = 0;

    public $recPensionAmount = 0;

    // ── Bolsa de Estudo / Apoio à Formação ──
    public $recScholarshipType = 'estudo';

    public $recScholarshipEntity = '';

    public $recScholarshipAmount = 0;

    public $recScholarshipFrequency = 'mensal';

    public $recScholarshipEndDate = '';

    // ── Outra Fonte ──
    public $recOtherSourceDetail = '';

    public $recOtherAmount = 0;

    public $recOtherFrequency = 'mensal';

    // Contexto do modal de aumento (label/emoji dinâmicos por fonte)
    public string $raiseSourceType = 'emprego';

    public function openRaiseModal($id)
    {
        $fixed = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->findOrFail($id);

        $this->selectedFixedId = $id;
        $annualRaise = $fixed->metadata['annual_raise'] ?? [];
        $this->hasAnnualRaise = ! empty($annualRaise['enabled']);
        $this->raiseValue = $this->hasAnnualRaise ? $annualRaise['value'] : 0;
        $this->raiseMode = match ($annualRaise['type'] ?? null) {
            'fixed' => 'annual_fixed',
            'percentage' => 'annual_percentage',
            default => 'total',
        };
        $this->raiseNextDate = $annualRaise['next_date'] ?? now()->addYear()->toDateString();

        $this->raiseSourceType = $fixed->source ?? 'emprego';
        // Mantido por compatibilidade com o Blade existente
        $this->isRentalUpgrade = ($fixed->source === 'imobiliario');

        $this->showRaiseModal = true;
        $this->dispatch('modal-show-upgrade');
    }

    public function scanEmploymentContract(): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');
            return;
        }

        $this->validate(['contractScanPhoto' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240']);
        $apiKey = config('services.openrouter.api_key');
        if (! filled($apiKey)) {
            $this->dispatch('toast', variant: 'error', text: 'O serviço de IA não está configurado.');
            return;
        }

        $this->contractScanProcessing = true;
        $this->resetContractScanReview();
        try {
            // Reduz a fotografia para acelerar o envio e a análise, mantendo legibilidade.
            $originalImage = file_get_contents($this->contractScanPhoto->getRealPath());
            $mime = $this->contractScanPhoto->getMimeType() ?: 'image/jpeg';
            $imageToSend = $originalImage;

            if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                $sourceImage = @imagecreatefromstring($originalImage);

                if ($sourceImage !== false) {
                    $originalWidth = imagesx($sourceImage);
                    $originalHeight = imagesy($sourceImage);
                    $maxDimension = 1600;
                    $scale = min(1, $maxDimension / max($originalWidth, $originalHeight));
                    $targetWidth = max(1, (int) round($originalWidth * $scale));
                    $targetHeight = max(1, (int) round($originalHeight * $scale));
                    $resizedImage = imagecreatetruecolor($targetWidth, $targetHeight);
                    $white = imagecolorallocate($resizedImage, 255, 255, 255);
                    imagefill($resizedImage, 0, 0, $white);
                    imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $targetWidth, $targetHeight, $originalWidth, $originalHeight);

                    ob_start();
                    imagejpeg($resizedImage, null, 78);
                    $compressedImage = ob_get_clean();

                    if (is_string($compressedImage) && $compressedImage !== '') {
                        $imageToSend = $compressedImage;
                        $mime = 'image/jpeg';
                    }

                    imagedestroy($resizedImage);
                    imagedestroy($sourceImage);
                }
            }

            $image = base64_encode($imageToSend);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'HTTP-Referer' => config('app.url'),
                'X-Title' => 'Finance Pro AI',
            ])->connectTimeout(8)->timeout(45)->post('https://openrouter.ai/api/v1/chat/completions', [
                'model' => config('services.openrouter.model', 'openrouter/free'),
                'temperature' => 0,
                'max_tokens' => 6000,
                'response_format' => ['type' => 'json_object'],
                    'reasoning' => ['effort' => 'minimal'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Lê a fotografia de um contrato de trabalho português e extrai apenas dados claramente visíveis, sem inventar. Responde APENAS com um objeto JSON válido, sem Markdown, usando exatamente estas chaves: company, position, department, contract_type (sem_termo, termo_certo, termo_incerto, estagio, prestacao_servicos ou outro), start_date (YYYY-MM-DD), end_date (YYYY-MM-DD), salary_gross (número), annual_payments (12 ou 14), meal_allowance (valor diário), working_days (inteiro), holiday_allowance_gross (número), christmas_allowance_gross (número), allowances_in_duodecimos (boolean), health_insurance (texto), expense_allowance (valor mensal), additional_benefits (array de strings), company_days_off (array de objetos com date e excerpt). Em company_days_off indica folgas ou dispensas expressamente atribuídas pela empresa, copiando em excerpt a expressão visível que fundamenta cada uma. Véspera de Natal corresponde a 12-24, véspera de Ano Novo a 12-31 e Carnaval a carnival; inclui apenas as que forem explicitamente mencionadas. Em date usa YYYY-MM-DD quando o ano está explícito, ou MM-DD quando não está. Não infiras folgas, anos, condições, recorrência ou direitos a subsídio. Usa [] quando não houver folgas explícitas. Usa null nos campos ausentes e [] se não houver benefícios. Em additional_benefits inclui cada benefício/regalia explicitamente mencionado como um item separado, com valor ou condição quando legível; não repitas dados já representados noutros campos. Distingue salário bruto de líquido. Converte datas para YYYY-MM-DD.',
                    ],
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => 'Extrai os campos definidos nas instruções a partir da fotografia. Dá prioridade à exatidão e mantém a resposta JSON curta.'],
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mime.';base64,'.$image]],
                        ],
                    ],
                ],
            ]);

            if (! $response->successful()) {
                $providerMessage = $response->json('error.message')
                    ?? $response->json('message')
                    ?? 'O fornecedor de IA não devolveu uma explicação.';
                $providerMessage = is_string($providerMessage)
                    ? trim(preg_replace('/\\s+/', ' ', $providerMessage))
                    : 'Resposta de erro não reconhecida do fornecedor de IA.';

                report(new \RuntimeException(
                    'Scanner de contrato: OpenRouter HTTP '.$response->status().' — '.mb_substr($providerMessage, 0, 500)
                ));

                throw new \RuntimeException(
                    'A IA não conseguiu analisar a fotografia (HTTP '.$response->status().'). '.$providerMessage
                );
            }
            $content = $response->json('choices.0.message.content');

            // Alguns modelos devolvem o conteúdo em blocos e/ou dentro de blocos
            // Markdown, mesmo quando é solicitado JSON estruturado.
            if (is_array($content)) {
                $content = collect($content)
                    ->map(function ($part) {
                        if (is_string($part)) {
                            return $part;
                        }
                        return data_get($part, 'text', data_get($part, 'content', ''));
                    })
                    ->filter(fn ($part) => is_string($part) && trim($part) !== '')
                    ->implode("\n");
            }

            $content = trim((string) $content);
            $content = preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/i', '', $content);
            $data = json_decode($content, true);

            // Fallback: extrair o objeto JSON se a IA acrescentar texto explicativo.
            if (! is_array($data)) {
                $refusal = $response->json('choices.0.message.refusal');
                $returnedModel = $response->json('model') ?: config('services.openrouter.model', 'openrouter/free');
                $finishReason = $response->json('choices.0.finish_reason') ?: 'não indicado';
                $message = is_string($refusal) && trim($refusal) !== ''
                    ? trim($refusal)
                    : 'O modelo '.$returnedModel.' não devolveu JSON válido (motivo de conclusão: '.$finishReason.').';

                report(new \RuntimeException(
                    'Scanner de contrato: resposta inválida; modelo='.$returnedModel.'; finish_reason='.$finishReason.'; content_type='.gettype($content)
                ));

                throw new \RuntimeException($message.' Experimenta novamente ou seleciona um modelo gratuito com suporte a imagens e saída JSON.');
            }

            if (! is_array($data)) {
                $reason = $response->json('choices.0.message.refusal')
                    ?: $response->json('error.message')
                    ?: 'A resposta da IA não veio num formato JSON válido. Tenta novamente ou usa uma fotografia mais nítida.';
                throw new \RuntimeException($reason);
            }

            if (filled($data['company'] ?? null)) {
                $this->recDescription = mb_substr(trim((string) $data['company']), 0, 255);
            }
            if (filled($data['position'] ?? null)) {
                $this->recPosition = mb_substr((string) $data['position'], 0, 255);
            }
            if (filled($data['department'] ?? null)) {
                $this->recDepartment = mb_substr((string) $data['department'], 0, 255);
            }
            if (in_array($data['contract_type'] ?? null, ['sem_termo', 'termo_certo', 'termo_incerto', 'estagio', 'prestacao_servicos', 'outro'], true)) {
                $this->recContractType = $data['contract_type'];
            }

            foreach (['start_date' => 'recStartDate', 'end_date' => 'recEndDate'] as $key => $property) {
                if (filled($data[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data[$key])) {
                    $this->{$property} = $data[$key];
                }
            }
            if (is_numeric($data['salary_gross'] ?? null) && (float) $data['salary_gross'] > 0) {
                $this->recSalaryGross = (float) $data['salary_gross'];
            }
            if (in_array((int) ($data['annual_payments'] ?? 0), [12, 14], true)) {
                $this->recAnnualPayments = (int) $data['annual_payments'];
            }
            if (is_numeric($data['meal_allowance'] ?? null)) {
                $this->recMealAllowance = (float) $data['meal_allowance'];
            }
            if (is_numeric($data['working_days'] ?? null)) {
                $this->recWorkingDays = max(0, min(31, (int) $data['working_days']));
            }
            if (is_numeric($data['holiday_allowance_gross'] ?? null)) {
                $this->recHolidayAllowanceSameAsSalary = false;
                $this->recHolidayAllowanceGross = (float) $data['holiday_allowance_gross'];
            }
            if (is_numeric($data['christmas_allowance_gross'] ?? null)) {
                $this->recChristmasAllowanceSameAsSalary = false;
                $this->recChristmasAllowanceGross = (float) $data['christmas_allowance_gross'];
            }
            if (is_bool($data['allowances_in_duodecimos'] ?? null)) {
                $this->recAllowancesInDuodecimos = $data['allowances_in_duodecimos'];
                $this->recDuodecimosPercentage = $this->recAllowancesInDuodecimos ? 100 : 0;
            }
            if (filled($data['health_insurance'] ?? null)) {
                $this->recHealthInsurance = mb_substr((string) $data['health_insurance'], 0, 255);
            }
            if (is_numeric($data['expense_allowance'] ?? null)) {
                $this->recExpenseAllowance = (float) $data['expense_allowance'];
            }
            if (filled($data['additional_benefits'] ?? null)) {
                $benefits = $data['additional_benefits'];
                if (is_array($benefits)) {
                    $benefits = collect($benefits)
                        ->flatten()
                        ->map(fn ($benefit) => is_scalar($benefit) ? trim((string) $benefit) : '')
                        ->filter()
                        ->unique()
                        ->map(fn ($benefit) => '• '.$benefit)
                        ->implode("\n");
                } else {
                    $benefits = trim((string) $benefits);
                }

                $this->recAdditionalBenefits = mb_substr($benefits, 0, 2000);
            }

            if (is_array($data['company_days_off'] ?? null)) {
                foreach (array_slice($data['company_days_off'], 0, 30) as $dayOff) {
                    if (! is_array($dayOff) || ! is_string($dayOff['date'] ?? null) || ! is_string($dayOff['excerpt'] ?? null)) {
                        continue;
                    }
                    $date = trim($dayOff['date']);
                    $excerpt = mb_substr(trim($dayOff['excerpt']), 0, 500);
                    $annual = $date === 'carnival' || (bool) preg_match('/^\d{2}-\d{2}$/', $date);
                    $parts = explode('-', $date);
                    $valid = $date === 'carnival' || ($annual
                        ? checkdate((int) $parts[0], (int) $parts[1], 2024)
                        : (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                            && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])
                            && (int) $parts[0] >= 2000 && (int) $parts[0] <= 2100);
                    if ($valid && $excerpt !== '' && (! $annual || ! preg_match('/\b(?:19|20|21)\d{2}\b/', $excerpt))) {
                        $this->contractScanSuggestions[] = ['date' => $date, 'excerpt' => $excerpt, 'annual' => $annual];
                    }
                }
            }

            $benefits = $data['additional_benefits'] ?? null;
            if (is_array($benefits) || is_string($benefits)) {
                $this->contractScanSuggestions = collect($this->contractScanSuggestions)
                    ->concat(app(ContractDayOffSuggestions::class)->fromBenefits($benefits))
                    ->unique('date')->values()->all();
            }

            foreach ([
                'company' => 'Empresa', 'position' => 'Cargo', 'department' => 'Departamento',
                'contract_type' => 'Tipo de contrato', 'start_date' => 'Início', 'end_date' => 'Fim',
                'salary_gross' => 'Salário bruto (€)', 'annual_payments' => 'Pagamentos anuais',
                'meal_allowance' => 'Sub. alimentação diário (€)', 'working_days' => 'Dias trabalhados',
                'holiday_allowance_gross' => 'Sub. férias bruto (€)', 'christmas_allowance_gross' => 'Sub. Natal bruto (€)',
                'allowances_in_duodecimos' => 'Duodécimos', 'health_insurance' => 'Seguro de saúde',
                'expense_allowance' => 'Ajuda de custos mensal (€)', 'additional_benefits' => 'Outros benefícios',
            ] as $key => $label) {
                $value = $data[$key] ?? null;
                if (is_array($value) && $key === 'additional_benefits') {
                    $value = collect($value)->filter(fn ($item) => is_string($item) && trim($item) !== '')
                        ->map(fn (string $item) => trim($item))->implode('; ');
                } elseif (is_bool($value)) {
                    $value = $value ? 'Sim' : 'Não';
                }
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $this->contractScanSummary[$label] = mb_substr(trim((string) $value), 0, 2000);
                }
            }
            $this->contractScanCompleted = true;
            $this->recContractStatus = 'active';
            $this->recalculateEmploymentSalary();
            $this->salaryFormMode = 'manual';
            $this->dispatch('toast', variant: 'success', text: 'Contrato analisado. Confirma os dados preenchidos antes de guardar.');
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', variant: 'error', text: $exception->getMessage() ?: 'Ocorreu um erro ao analisar o contrato.');
        } finally {
            $this->contractScanProcessing = false;
        }
    }

    public function saveEmployment(bool $closeModal = true): ?int
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return null;
        }

        if ($this->contractScanCompleted && ! $this->contractScanReviewConfirmed) {
            $this->contractScanCloseModal = $closeModal;
            $this->showContractScanReview = true;

            return null;
        }

        $draftSalary = $this->editingFixedId
            ? RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())->findOrFail($this->editingFixedId)
            : null;
        if (($draftSalary?->metadata['statement_draft'] ?? false) && $this->recContractStatus === 'active') {
            $this->validate([
                'recSalaryGross' => 'required|numeric|min:0.01',
                'recStartDate' => 'required|date',
            ], [
                'recSalaryGross.min' => 'Indica o salário bruto antes de ativar o contrato.',
                'recStartDate.required' => 'Indica a data de início antes de ativar o contrato.',
            ]);
        }

        // 1. Validação básica
        $this->validate([
            'recAmount' => 'required|numeric|min:1',
            'recDescription' => 'required|string|max:255',
            'recPosition' => 'nullable|string|max:255',
            'recDepartment' => 'nullable|string|max:255',
            'recContractType' => 'required|in:sem_termo,termo_certo,termo_incerto,estagio,prestacao_servicos,outro',
            'recContractStatus' => 'required|in:active,ended,suspended',
            'recStartDate' => 'nullable|date',
            'recEndDate' => 'nullable|date|after_or_equal:recStartDate',
            'recDay' => 'required|integer|between:1,31',
            'recSalaryGross' => 'required|numeric|min:0',
            'recAnnualPayments' => 'required|integer|in:12,14',
            'recDuodecimosPercentage' => 'required|integer|between:0,100',
            'recCivilStatus' => 'required|in:solteiro,casado_1,casado_2',
            'recDependents' => 'required|integer|min:0|max:20',
            'recTaxRegion' => 'required|in:continente,madeira,acores',
            'recWithholdingStatus' => 'required|in:normal,exempt',
            'recOtherComplements' => 'required|numeric|min:0',
            'recProductivityBonus' => 'required|numeric|min:0',
            'recOvertime' => 'required|numeric|min:0',
            'recOtherIncome' => 'required|numeric|min:0',
            'recHealthInsurance' => 'nullable|string|max:255',
            'recExpenseAllowance' => 'required|numeric|min:0',
            'recAdditionalBenefits' => 'nullable|string|max:2000',
            'recNotes' => 'nullable|string|max:5000',
            'recCompanyLogoFile' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'recMealAllowance' => 'required|numeric|min:0',
            'recWorkingDays' => 'required|integer|between:0,31',
            'recSalaryReceivedThisMonth' => 'boolean',
            'contractScanSelectedDays' => 'array',
            'contractScanSelectedDays.*' => ['integer', 'distinct', Rule::in(array_keys($this->contractScanSuggestions))],
            'recIrsJovem' => 'boolean',
            'recIrsJovemYear' => 'required_if:recIrsJovem,true|integer|between:1,10',
            'recIrsJovemStartYear' => 'nullable|integer|between:2022,2100',
            'recHolidayAllowanceSameAsSalary' => 'boolean',
            'recHolidayAllowanceGross' => 'required|numeric|min:0',
            'recHolidayAllowancePaymentDate' => [
                'nullable',
                function ($attribute, $value, $fail): void {
                    if ($value !== null && $value !== '' && ! $this->isValidAnnualPaymentDate($value)) {
                        $fail('Indica uma data válida para o subsídio de férias.');
                    }
                },
            ],
            'recChristmasAllowanceSameAsSalary' => 'boolean',
            'recChristmasAllowanceGross' => 'required|numeric|min:0',
            'recChristmasAllowancePaymentDate' => [
                'nullable',
                function ($attribute, $value, $fail): void {
                    if ($value !== null && $value !== '' && ! $this->isValidAnnualPaymentDate($value)) {
                        $fail('Indica uma data válida para o subsídio de Natal.');
                    }
                },
            ],
            'recAllowancesInDuodecimos' => 'boolean',
            'recDuodecimosStartDate' => 'nullable|date_format:Y-m-d',
            'recSalaryDestination' => [
                'required',
                'string',
                Rule::in(array_merge(
                    ['cash'],
                    $this->bankAccounts
                        ->where('user_id', auth()->id())
                        ->map(fn (BankAccount $account): string => 'bank:'.$account->id)
                        ->all(),
                )),
            ],
            'recMealDestination' => [
                'required',
                'string',
                Rule::in(array_merge(
                    ['meal_card', 'cash'],
                    $this->bankAccounts
                        ->where('user_id', auth()->id())
                        ->map(fn (BankAccount $account): string => 'bank:'.$account->id)
                        ->all(),
                )),
            ],
        ], [
            'recDuodecimosStartDate.date_format' => 'Indica uma data de início válida para os duodécimos.',
        ]);

        $pendingStatementSalaries = $this->pendingStatementSalaries;
        $pendingIds = $pendingStatementSalaries->pluck('id')->sort()->values()->all();
        if ($pendingStatementSalaries->isNotEmpty()
            && ($this->pendingStatementSalaryDecision === '' || $this->pendingStatementSalaryCompany !== trim((string) $this->recDescription)
                || $this->pendingStatementSalaryIds !== $pendingIds)) {
            $this->showPendingStatementSalaryPrompt = true;
            $this->pendingStatementSalaryDecision = '';
            $this->pendingStatementSalaryIds = $pendingIds;
            if ($this->pendingStatementSalaryAccountId === '' && $this->pendingStatementAccounts->count() === 1) {
                $this->pendingStatementSalaryAccountId = (string) $this->pendingStatementAccounts->first()->id;
            }
            return null;
        }
        if ($pendingStatementSalaries->isNotEmpty() && $this->pendingStatementSalaryDecision === 'associate'
            && $pendingStatementSalaries->contains(fn (PendingStatementSalary $salary): bool => ! $salary->bank_account_id)) {
            $this->validate(['pendingStatementSalaryAccountId' => 'required|integer'], [
                'pendingStatementSalaryAccountId.required' => 'Seleciona a conta bancária dos ordenados sem conta identificada.',
            ]);
        }

        $isSeparateMealCard = $this->recMealDestination === 'meal_card';
        $mealCardIncomeId = null;
        $existingSalary = $this->editingFixedId
            ? RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->findOrFail($this->editingFixedId)
            : null;
        $companyName = trim((string) $this->recDescription);
        $companyLogoPath = null;
        $previousCompanyName = trim((string) ($existingSalary?->metadata['company_name'] ?? $existingSalary?->description ?? ''));
        $sameCompanyAsBefore = $existingSalary && mb_strtolower($previousCompanyName) === mb_strtolower($companyName);

        if ($this->recCompanyLogoFile) {
            $companyLogoPath = $this->recCompanyLogoFile->store('income-entity-logos/'.auth()->user()->current_workspace_id, 'public');
            if (! $companyLogoPath) {
                throw new \RuntimeException('Não foi possível guardar a fotografia da empresa.');
            }
        } elseif ($sameCompanyAsBefore) {
            $companyLogoPath = $existingSalary->metadata['company_logo_path'] ?? null;
        }

        if (! $companyLogoPath) {
            $matchingCompany = RecurringIncome::query()
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->get()
                ->first(function (RecurringIncome $income) use ($companyName): bool {
                    $metadata = $income->metadata ?? [];
                    $name = trim((string) ($metadata['company_name'] ?? $income->description));
                    return mb_strtolower($name) === mb_strtolower($companyName)
                        && filled($metadata['company_logo_path'] ?? null);
                });
            $companyLogoPath = $matchingCompany?->metadata['company_logo_path'] ?? null;
        }

        $bonusData = $existingSalary?->metadata['bonus'] ?? null;
        $monthlyBonusGross = ($bonusData['type'] ?? null) === 'monthly' ? (float) ($bonusData['gross'] ?? 0) : 0;
        $configuredDuodecimos = $this->configuredMonthlyDuodecimos();
        $scheduled = $this->recAllowancesInDuodecimos;
        $configuredPayroll = $scheduled ? $this->calculateEmploymentPayroll(duodecimos: $configuredDuodecimos) : null;
        $monthlyBonusPayroll = $monthlyBonusGross > 0
            ? $this->calculateEmploymentPayroll($monthlyBonusGross, $configuredDuodecimos)
            : null;
        if ($monthlyBonusPayroll) {
            $baseNet = ($configuredPayroll ?? $this->calculateEmploymentPayroll())['net'];
            $bonusData['net'] = round(max(0, $monthlyBonusPayroll['net'] - $baseNet), 2);
        }
        $monthlyBonusNet = ($bonusData['type'] ?? null) === 'monthly' ? (float) ($bonusData['net'] ?? 0) : 0;
        $configuredNet = $configuredPayroll['net'] ?? (float) $this->recAmount;
        $salaryAmount = max(0, $configuredNet - ($isSeparateMealCard ? (float) $this->calculatedSA : 0) + $monthlyBonusNet);

        // 2. Preparar os dados
        $data = [
            'user_id' => auth()->id(),
            'workspace_id' => auth()->user()->current_workspace_id,
            'description' => $this->recDescription,
            'amount' => $salaryAmount,
            'day_of_month' => $this->recDay,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'notes' => $this->recNotes ?: null,
            'is_active' => $this->recContractStatus === 'active',
            'bank_account_id' => str_starts_with($this->recSalaryDestination, 'bank:')
                ? (int) substr($this->recSalaryDestination, 5)
                : null,
            'metadata' => [
                'company_name' => $companyName,
                'salary_gross' => $this->recSalaryGross,   // Aqueles 1000€
                'position' => $this->recPosition,
                'department' => $this->recDepartment,
                'contract_type' => $this->recContractType,
                'contract_status' => $this->recContractStatus,
                'start_date' => $this->recStartDate ?: null,
                'end_date' => $this->recEndDate ?: null,
                'annual_payments' => $this->recAnnualPayments,
                'duodecimos_percentage' => (int) $this->recDuodecimosPercentage,
                'civil_status' => $this->recCivilStatus,
                'dependents' => $this->recDependents,
                'tax_region' => $this->recTaxRegion,
                'withholding_status' => $this->recWithholdingStatus,
                'other_complements' => $this->recOtherComplements,
                'productivity_bonus' => $this->recProductivityBonus,
                'overtime' => $this->recOvertime,
                'other_income' => $this->recOtherIncome,
                'health_insurance' => $this->recHealthInsurance,
                'expense_allowance' => $this->recExpenseAllowance,
                'additional_benefits' => $this->recAdditionalBenefits,
                'meal_allowance' => $this->recMealAllowance, // Aqueles 8€/dia
                'working_days' => $this->recWorkingDays,   // Aqueles 22 dias
                'received_month' => $this->recSalaryReceivedThisMonth ? now()->format('Y-m') : null,
                'meal_allowance_destination' => str_starts_with($this->recMealDestination, 'bank:') ? 'bank' : $this->recMealDestination,
                'meal_bank_account_id' => str_starts_with($this->recMealDestination, 'bank:')
                    ? (int) substr($this->recMealDestination, 5)
                    : null,
                'holiday_allowance_same_as_salary' => $this->recHolidayAllowanceSameAsSalary,
                'holiday_allowance_gross' => $this->recHolidayAllowanceGross,
                'holiday_allowance_payment_month_day' => $this->recHolidayAllowancePaymentDate
                    ? $this->annualPaymentMonthDay($this->recHolidayAllowancePaymentDate)
                    : null,
                'christmas_allowance_same_as_salary' => $this->recChristmasAllowanceSameAsSalary,
                'christmas_allowance_gross' => $this->recChristmasAllowanceGross,
                'christmas_allowance_payment_month_day' => $this->recChristmasAllowancePaymentDate
                    ? $this->annualPaymentMonthDay($this->recChristmasAllowancePaymentDate)
                    : null,
                'annual_allowance_records' => $existingSalary?->metadata['annual_allowance_records'] ?? [],
                'annual_allowance_pending_amounts' => $existingSalary?->metadata['annual_allowance_pending_amounts'] ?? [],
                'annual_allowance_deleted' => $existingSalary?->metadata['annual_allowance_deleted'] ?? [],
                'allowances_in_duodecimos' => $this->recDuodecimosPercentage > 0 || $this->recAllowancesInDuodecimos,
                'monthly_duodecimos' => $configuredDuodecimos,
                'duodecimos_start_date' => $scheduled ? $this->recDuodecimosStartDate : null,
                'calculated_irs' => $monthlyBonusPayroll['irs'] ?? $configuredPayroll['irs'] ?? $this->calculatedIRS,
                'estimated_irs_jovem_savings' => $this->calculatedIRSJovemSavings,
                'irs_jovem' => $this->recIrsJovem,
                'irs_jovem_year' => $this->recIrsJovemYear,
                'irs_jovem_start_year' => $this->recIrsJovemStartYear ?: null,
                'calculated_ss' => $monthlyBonusPayroll['social_security'] ?? $configuredPayroll['social_security'] ?? $this->calculatedSS,
                'calculated_sa' => $this->calculatedSA,
                'service_unit_price' => $existingSalary?->metadata['service_unit_price'] ?? null,
            ],
        ];
        if ($bonusData !== null) {
            $data['metadata']['bonus'] = $bonusData;
        }
        if (($existingSalary?->metadata['statement_draft'] ?? false) && $this->recContractStatus !== 'active') {
            $data['metadata']['statement_draft'] = true;
        }
        if ($companyLogoPath) {
            $data['metadata']['company_logo_path'] = $companyLogoPath;
            $data['metadata']['company_logo_hidden'] = false;
        }

        // 3. Gravar ou Atualizar
        if (str_starts_with($this->recMealDestination, 'bank:')) {
            $mealAccountId = (int) substr($this->recMealDestination, 5);
            abort_unless(BankAccount::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->whereKey($mealAccountId)
                ->exists(), 422, 'Conta bancária do subsídio de alimentação inválida.');
        }

        try {
            $salaryId = DB::transaction(function () use ($data, $isSeparateMealCard, &$mealCardIncomeId): int {
                if ($this->editingFixedId) {
                    $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                        ->where('user_id', auth()->id())
                        ->whereKey($this->editingFixedId)->firstOrFail();
                    $mealCardIncomeId = $salary->metadata['meal_card_income_id'] ?? null;
                    if (isset($salary->metadata['annual_raise'])) {
                        $data['metadata']['annual_raise'] = $salary->metadata['annual_raise'];
                    }
                    $salary->fill($data);
                    $salary->save();
                } else {
                    $salary = RecurringIncome::create($data);
                }

                foreach ($this->contractScanSelectedDays as $index) {
                    $suggestion = $this->contractScanSuggestions[(int) $index];
                    $year = now()->year;
                    if ($suggestion['date'] === 'carnival') {
                        $date = app(\App\Services\PortugalPublicHolidays::class)->carnivalTuesday($year)->toDateString();
                    } elseif ($suggestion['annual']) {
                        [$month, $day] = array_map('intval', explode('-', $suggestion['date']));
                        while (! checkdate($month, $day, $year)) {
                            $year++;
                        }
                        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    } else {
                        $date = $suggestion['date'];
                    }

                    $existingDays = CalendarVacation::where('workspace_id', $salary->workspace_id)
                        ->where('user_id', $salary->user_id)
                        ->where('recurring_income_id', $salary->id)
                        ->where('repeats_annually', $suggestion['annual'])
                        ->get();
                    $duplicate = $existingDays->contains(fn (CalendarVacation $period): bool => $suggestion['date'] === 'carnival'
                        ? $period->annual_rule === 'carnival'
                        : ($suggestion['annual']
                        ? $period->annual_rule === null && $period->start_date->format('m-d') === $suggestion['date']
                        : $period->start_date->toDateString() === $date && $period->end_date->toDateString() === $date));
                    if (! $duplicate) {
                        CalendarVacation::create([
                            'workspace_id' => $salary->workspace_id,
                            'user_id' => $salary->user_id,
                            'recurring_income_id' => $salary->id,
                            'repeats_annually' => $suggestion['annual'],
                            'annual_rule' => $suggestion['date'] === 'carnival' ? 'carnival' : null,
                            'start_date' => $date,
                            'end_date' => $date,
                            'notes' => 'Folga concedida pela empresa · '.$suggestion['excerpt'],
                        ]);
                    }
                }

                if ($isSeparateMealCard && (float) $this->calculatedSA > 0) {
                    $mealIncomeData = [
                        'user_id' => $salary->user_id,
                        'workspace_id' => auth()->user()->current_workspace_id,
                        'description' => 'Subsídio de alimentação (cartão) — '.$this->recDescription,
                        'amount' => $this->calculatedSA,
                        'day_of_month' => $this->recDay,
                        'source' => 'emprego',
                        'frequency' => 'mensal',
                        'is_active' => true,
                        'bank_account_id' => null,
                        'metadata' => [
                            'income_type' => 'meal_card_allowance',
                            'linked_salary_id' => $salary->id,
                            'linked_salary_description' => $this->recDescription,
                            'start_date' => $this->recStartDate ?: null,
                            'end_date' => $this->recEndDate ?: null,
                        ],
                    ];

                    if ($mealCardIncomeId) {
                        $mealIncome = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                            ->whereKey($mealCardIncomeId)
                            ->firstOrFail();
                        $mealIncome->fill($mealIncomeData);
                        $mealIncome->save();
                    } else {
                        $mealIncome = RecurringIncome::create($mealIncomeData);
                    }

                    $salary->metadata = array_merge($salary->metadata ?? [], ['meal_card_income_id' => $mealIncome->id]);
                    $salary->save();
                } elseif ($mealCardIncomeId) {
                    RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                        ->where('user_id', auth()->id())
                        ->whereKey($mealCardIncomeId)
                        ->delete();

                    $salary->metadata = array_diff_key($salary->metadata ?? [], ['meal_card_income_id' => true]);
                    $salary->save();
                }

                if ($this->pendingStatementSalaryDecision === 'associate'
                    && app(StatementSalaryImportService::class)->matchesCompany((string) $salary->description)) {
                    $pending = PendingStatementSalary::where('workspace_id', $salary->workspace_id)
                        ->where('user_id', $salary->user_id)->lockForUpdate()->get();
                    if ($pending->pluck('id')->sort()->values()->all() !== $this->pendingStatementSalaryIds) {
                        throw new \RuntimeException('Os ordenados pendentes foram alterados. Revê a lista antes de confirmar.');
                    }
                    foreach ($pending as $item) {
                        $import = BankStatementImport::where('workspace_id', $salary->workspace_id)
                            ->where('user_id', $salary->user_id)->findOrFail($item->bank_statement_import_id);
                        $result = app(StatementSalaryImportService::class)->import(
                            auth()->user()->currentWorkspace, (int) auth()->id(), $import,
                            [['date' => $item->received_at->toDateString(), 'description' => $item->description, 'amount' => $item->amount]],
                            (string) $salary->id, (int) ($item->bank_account_id ?: $this->pendingStatementSalaryAccountId),
                            $this->pendingStatementSalaryChoices,
                        );
                        $import->increment('transactions_imported', $result['created']);
                        $item->delete();
                    }
                }
                app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary);

                return $salary->id;
            });
        } catch (\RuntimeException $exception) {
            if ($this->pendingStatementSalaryDecision !== 'associate') {
                throw $exception;
            }
            $this->addError('pendingStatementSalary', $exception->getMessage());
            return null;
        }

        Cache::forget('dashboard:top-accounts:'.auth()->user()->current_workspace_id.':'.auth()->id());
        Cache::forget('dashboard:account-overview:v1:'.auth()->user()->current_workspace_id.':'.auth()->id());
        $this->showPendingStatementSalaryPrompt = false;
        $this->pendingStatementSalaryDecision = '';
        $this->pendingStatementSalaryCompany = '';
        $this->pendingStatementSalaryIds = [];
        $this->pendingStatementSalaryAccountId = '';
        $this->pendingStatementSalaryChoices = [];

        // Partilhar o mesmo logótipo com os restantes salários da mesma empresa no workspace.
        if ($companyLogoPath) {
            $relatedSalaries = RecurringIncome::query()
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->get();

            foreach ($relatedSalaries as $relatedSalary) {
                $relatedMetadata = $relatedSalary->metadata ?? [];
                $relatedCompanyName = trim((string) ($relatedMetadata['company_name'] ?? $relatedSalary->description));
                if (mb_strtolower($relatedCompanyName) !== mb_strtolower($companyName)) {
                    continue;
                }

                $relatedMetadata['company_name'] = $companyName;
                $relatedMetadata['company_logo_path'] = $companyLogoPath;
                $relatedMetadata['company_logo_hidden'] = false;
                $relatedSalary->metadata = $relatedMetadata;
                $relatedSalary->save();
            }
        }

        // 4. Fechar e avisar
        $this->contractScanPhoto = null;
        $this->resetContractScanReview();
        $this->recCompanyLogoFile = null;
        $this->recCompanyLogoPath = null;
        $this->salaryFormMode = 'manual';
        if ($closeModal) {
            $this->dispatch('modal-close-emprego');
        }
        $this->dispatch('toast', text: 'Contrato gravado com sucesso! ✅');
        if ($this->mobileMode) {
            $this->dispatch('dashboard-record-created');
        }

        // 5. Reset aos campos
        $this->reset([
            'recDescription', 'recAmount', 'recSalaryGross', 'recMealAllowance', 'recDay',
            'recBankAccountId', 'editingFixedId', 'recIrsJovem', 'calculatedIRSBeforeJovem',
            'recHolidayAllowanceGross', 'recHolidayAllowancePaymentDate',
            'recChristmasAllowanceGross', 'recChristmasAllowancePaymentDate', 'recAllowancesInDuodecimos',
            'recMealDestination', 'recSalaryDestination', 'recSalaryReceivedThisMonth',
            'recBonusGross', 'recBonusNet',
            'recPosition', 'recDepartment', 'recContractType', 'recContractStatus',
            'recStartDate', 'recEndDate', 'recAnnualPayments', 'recDuodecimosPercentage', 'recDuodecimosStartDate',
            'recCivilStatus', 'recDependents', 'recTaxRegion', 'recWithholdingStatus',
            'recOtherComplements', 'recProductivityBonus', 'recOvertime', 'recOtherIncome',
            'recOriginalMonthlyTotal', 'recHealthInsurance', 'recExpenseAllowance',
            'recAdditionalBenefits', 'recNotes', 'recIrsJovemStartYear',
        ]);
        $this->recBonusType = 'none';
        $this->recBonusDate = now()->format('Y-m-d');
        $this->recHolidayAllowanceSameAsSalary = true;
        $this->recChristmasAllowanceSameAsSalary = true;
        $this->recIrsJovemYear = 1;

        return $salaryId;
    }

    // Edição de rendimento fixo
    public ?int $editingFixedId = null;

    public function mount(bool $dashboardMode = false)
    {
        $this->dashboardMode = $dashboardMode;
        $user = auth()->user();

        $this->workspaceId = $user->current_workspace_id;

        $this->received_at = now()->format('Y-m-d');
        $this->recBonusDate = now()->format('Y-m-d');
        $this->currency = strtoupper((string) ($user->currentWorkspace?->currency ?? 'EUR'));
        $this->statementExportMonth = (int) now()->month;
        $this->statementExportYear = (int) now()->year;

        // CARREGAR ENTRADAS EXTRAS
        $this->totalExtras = Income::where('workspace_id', $this->workspaceId)
            ->sum(DB::raw('COALESCE(amount_converted, amount)'));

        if (request()->boolean('open_extra')) {
            $this->openExtraModal();
        }

        // Abre diretamente o histórico do contrato indicado pela notificação salarial.
        $salaryHistoryId = request()->integer('salary_history');
        if ($salaryHistoryId > 0) {
            $this->openSalaryPaymentHistory($salaryHistoryId);
        }

        if (! $dashboardMode && ($recordId = request()->integer('edit_record')) > 0) {
            $this->openRecentIncome($recordId);
        }
    }

    #[Computed]
    public function bankAccounts()
    {
        $user = auth()->user();
        $query = BankAccount::where('workspace_id', $user->current_workspace_id)
            ->whereNotIn('type', ['investimento', 'investimentos']);

        if ($user->currentWorkspace?->type === 'personal') {
            $query->where('user_id', $user->id);
        }

        return $query->orderBy('name')->get();
    }

    #[Computed]
    public function rentalBankAccounts()
    {
        $user = auth()->user();
        $query = BankAccount::where('workspace_id', $user->current_workspace_id)
            ->whereNotIn('type', ['investimento', 'investimentos']);

        if ($user->currentWorkspace?->type === 'personal') {
            $query->where('user_id', $user->id);
        }

        return $query->orderBy('name')->get();
    }

    #[On('dashboard-income-create')]
    public function openDashboardIncomeModal(?string $date = null): void
    {
        if (! $this->dashboardMode) {
            return;
        }

        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Apenas utilizadores com permissões de edição podem criar registos.');

            return;
        }

        $this->openExtraModal();
        $this->received_at = $date ?: now()->format('Y-m-d');
        $this->manualAllowanceDate = $this->received_at;
    }

    #[On('calendar-bonus-create')]
    public function openCalendarBonusPicker(?string $date = null): void
    {
        if (! $this->dashboardMode) {
            return;
        }

        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Apenas utilizadores com permissões de edição podem criar prémios.');

            return;
        }

        $this->calendarBonusContracts = RecurringIncome::query()
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->where('source', 'emprego')
            ->whereNull('metadata->income_type')
            ->orderBy('description')
            ->get(['id', 'description', 'metadata'])
            ->map(fn (RecurringIncome $salary): array => [
                'id' => $salary->id,
                'description' => $salary->description,
                'has_bonus' => ! empty($salary->metadata['bonus']['income_id']),
            ])
            ->all();

        if ($this->calendarBonusContracts === []) {
            $this->dispatch('toast', variant: 'error', text: 'Regista primeiro um rendimento fixo de emprego para poderes associar um prémio.');

            return;
        }

        $this->calendarBonusDate = $date ?: now()->format('Y-m-d');
        $this->showCalendarBonusContractPicker = true;
    }

    public function openCalendarBonusForContract(int $salaryId): void
    {
        abort_unless($this->dashboardMode && $this->showCalendarBonusContractPicker, 404);
        abort_unless(collect($this->calendarBonusContracts)->contains('id', $salaryId), 404);

        $this->showCalendarBonusContractPicker = false;
        $this->editSalaryBonus($salaryId);
        $this->recBonusDate = $this->calendarBonusDate;
    }

    public function closeCalendarBonusPicker(): void
    {
        $this->showCalendarBonusContractPicker = false;
        $this->calendarBonusContracts = [];
        $this->calendarBonusDate = '';
    }

    public function selectExtraTab(string $tab): void
    {
        abort_unless($this->dashboardMode && $this->mobileMode && $this->showExtraModal, 404);
        abort_if(auth()->user()->isViewer(), 403);
        abort_unless(in_array($tab, ['general', 'service', 'allowance', 'bonus'], true), 422);

        if ($tab === 'bonus') {
            $this->openCalendarBonusPicker($this->received_at);
            if ($this->showCalendarBonusContractPicker) {
                $this->closeExtraModal();
            }

            return;
        }

        if ($this->extraTab === $tab) {
            return;
        }

        $this->extraTab = $tab;
        $this->resetValidation();
        $this->extraSalaryId = '';
        $this->serviceUnitAmount = '';
        $this->serviceQuantity = 1;
        $this->amount = '';
        $this->extraDestination = 'cash';
    }

    public function saveManualAllowance(): void
    {
        abort_unless($this->dashboardMode && $this->mobileMode && $this->showExtraModal && $this->extraTab === 'allowance', 404);
        $user = auth()->user();
        abort_if($user->isViewer(), 403);

        $data = $this->validate([
            'manualAllowanceSalaryId' => 'required|integer',
            'manualAllowanceType' => ['required', Rule::in(['holiday_allowance', 'christmas_allowance'])],
            'manualAllowanceAmount' => 'required|numeric|min:0.01|max:999999999|decimal:0,2',
            'manualAllowanceDate' => 'required|date|before_or_equal:today',
            'manualAllowanceDestination' => ['required', Rule::in(array_merge(
                ['cash'],
                $this->bankAccounts->where('user_id', $user->id)
                    ->filter(fn ($account) => strtoupper((string) $account->currency) === strtoupper((string) ($user->currentWorkspace?->currency ?? 'EUR')))
                    ->map(fn ($account) => 'bank:'.$account->id)->all(),
            ))],
        ]);

        DB::transaction(function () use ($data, $user): void {
            $salary = RecurringIncome::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', $user->id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->lockForUpdate()
                ->findOrFail($data['manualAllowanceSalaryId']);
            $year = (string) Carbon::parse($data['manualAllowanceDate'])->year;
            $type = $data['manualAllowanceType'];
            $metadata = $salary->metadata ?? [];
            $exists = ! empty($metadata['annual_allowance_records'][$year][$type])
                || Income::where('workspace_id', $salary->workspace_id)
                    ->where('user_id', $user->id)
                    ->where('salary_recurring_income_id', $salary->id)
                    ->where('salary_income_type', $type)
                    ->whereYear('received_at', $year)
                    ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'manualAllowanceType' => 'Já existe um subsídio deste tipo para este contrato e ano.',
                ]);
            }

            $accountId = $data['manualAllowanceDestination'] === 'cash'
                ? null : (int) substr($data['manualAllowanceDestination'], 5);
            if ($accountId) {
                BankAccount::where('workspace_id', $salary->workspace_id)
                    ->where('user_id', $user->id)
                    ->whereKey($accountId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $income = new Income([
                'user_id' => $user->id,
                'workspace_id' => $salary->workspace_id,
                'salary_recurring_income_id' => $salary->id,
                'salary_income_type' => $type,
                'bank_account_id' => $accountId,
                'description' => mb_substr(($type === 'holiday_allowance' ? 'Subsídio de férias — ' : 'Subsídio de Natal — ').$salary->description, 0, 255),
                'amount' => $data['manualAllowanceAmount'],
                'currency' => strtoupper((string) ($user->currentWorkspace?->currency ?? 'EUR')),
                'received_at' => $data['manualAllowanceDate'],
                'type' => 'Extra',
                'source' => 'emprego',
                'frequency' => 'pontual',
                'notes' => 'Valor líquido registado manualmente.',
            ]);
            $income->save();
            $metadata['annual_allowance_records'][$year][$type] = $income->id;
            unset($metadata['annual_allowance_deleted'][$year][$type], $metadata['annual_allowance_pending_amounts'][$year][$type]);
            $salary->metadata = $metadata;
            $salary->save();
        });

        Cache::forget('dashboard:top-accounts:'.$user->current_workspace_id.':'.$user->id);
        Cache::forget('dashboard:account-overview:v1:'.$user->current_workspace_id.':'.$user->id);
        $this->closeExtraModal();
        $this->dispatch('dashboard-record-created');
        $this->dispatch('dashboard-quick-create-saved');
        $this->dispatch('toast', variant: 'success', text: 'Subsídio registado.');
    }

    public function saveExtra()
    {
        $user = auth()->user();
        abort_if($user->isViewer(), 403);
        abort_if($this->mobileMode && $this->extraTab === 'allowance', 422);
        if ($this->mobileMode && $this->extraTab === 'service') {
            $this->validate(['extraSalaryId' => 'required|integer'], [
                'extraSalaryId.required' => 'Escolhe um contrato para o serviço extra.',
            ]);
        }
        $salary = null;
        if ($this->extraSalaryId) {
            $salary = RecurringIncome::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', $user->id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->findOrFail($this->extraSalaryId);
        }

        if ($salary) {
            $this->amount = round((float) $this->serviceUnitAmount * $this->serviceQuantity, 2);
        }

        $extra = $this->editingSalaryExtraIncomeId
            ? Income::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', $user->id)
                ->where('salary_recurring_income_id', $salary?->id)
                ->where(function ($query): void {
                    $query->whereNull('salary_income_type')->orWhere('salary_income_type', '!=', 'prize');
                })
                ->findOrFail($this->editingSalaryExtraIncomeId)
            : null;

        $allowedDestinations = ['cash'];
        if ($salary) {
            $allowedDestinations[] = 'salary';
        }
        foreach ($this->bankAccounts as $account) {
            if ((int) $account->user_id === (int) $user->id) {
                $allowedDestinations[] = 'bank:'.$account->id;
            }
        }

        $this->validate([
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|size:3',
            'received_at' => 'required|date',
            'tax_estimate' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:500',
            'extraSalaryId' => 'nullable|integer',
            'serviceUnitAmount' => [$salary ? 'required' : 'nullable', 'numeric', 'min:0.01'],
            'serviceQuantity' => [$salary ? 'required' : 'nullable', 'integer', 'min:1', 'max:1000'],
            'extraDestination' => ['required', Rule::in($allowedDestinations)],
        ]);

        $bankAccountId = null;
        if (str_starts_with($this->extraDestination, 'bank:')) {
            $bankAccountId = (int) substr($this->extraDestination, 5);
            abort_unless(BankAccount::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', auth()->id())
                ->whereKey($bankAccountId)
                ->exists(), 422, 'Conta bancária inválida.');
        }

        if ($salary) {
            $metadata = $salary->metadata ?? [];
            $metadata['service_unit_price'] = round((float) $this->serviceUnitAmount, 2);
            $salary->metadata = $metadata;
            $salary->save();
        }

        $incomeData = [
            'user_id' => auth()->id(),
            'workspace_id' => $user->current_workspace_id,
            'salary_recurring_income_id' => $salary?->id,
            'salary_income_type' => $salary ? 'service' : null,
            'service_unit_amount' => $salary ? $this->serviceUnitAmount : null,
            'service_quantity' => $salary ? $this->serviceQuantity : null,
            'added_to_salary' => $salary && $this->extraDestination === 'salary',
            'bank_account_id' => $bankAccountId,
            'description' => $this->description,
            'amount' => $this->amount,
            'currency' => strtoupper($this->currency),
            'received_at' => $this->received_at,
            'type' => 'Extra',
            'source' => 'emprego',
            'frequency' => 'pontual',
            'tax_estimate' => $this->tax_estimate ?: null,
            'notes' => $this->notes ?: null,
        ];

        if ($extra) {
            $incomeData['type'] = $extra->type;
            $incomeData['source'] = $extra->source;
            $incomeData['frequency'] = $extra->frequency;
            $extra->fill($incomeData)->save();
        } else {
            Income::create($incomeData);
            $user->awardXp(25, 'receita registada');
        }

        $wasEditing = (bool) $extra;
        $this->reset(['description', 'amount', 'tax_estimate', 'notes', 'bankAccountId', 'extraSalaryId', 'serviceUnitAmount', 'editingSalaryExtraIncomeId']);
        $this->serviceQuantity = 1;
        $this->extraDestination = 'cash';
        $this->currency = strtoupper((string) ($user->currentWorkspace?->currency ?? 'EUR'));
        $this->received_at = now()->format('Y-m-d');
        $this->source = 'emprego';
        $this->frequency = 'pontual';
        $this->showExtraModal = false;
        $this->dispatch('modal-close-receita-extra');

        if ($this->dashboardMode) {
            $this->dispatch('dashboard-record-created');
        }
        if ($this->dashboardMode && ! $wasEditing) {
            $this->dispatch('dashboard-quick-create-saved');
            $this->dispatch(
                'toast',
                variant: 'success',
                text: $user->xpToastText(25, 'receita registada').' Queres ir para a página deste registo?',
                actionUrl: route('hub.incomes'),
                actionLabel: 'Ver registo',
            );

            return;
        }

        $this->dispatch('toast', variant: 'success', text: $wasEditing ? 'Serviço extra atualizado.' : $user->xpToastText(25, 'receita registada'));
    }

    // Método para abrir o modal

    // Método para aplicar o aumento
    public function applyRaise()
    {
        $fixed = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->findOrFail($this->selectedFixedId);

        if ($this->raiseMode === 'none' && $this->raiseSourceType === 'emprego') {
            $metadata = $fixed->metadata ?? [];
            unset($metadata['annual_raise']);
            $fixed->metadata = $metadata;
            $fixed->save();
            $this->finishRaise('Salário mantido sem aumento.');

            return;
        }

        if (in_array($this->raiseMode, ['annual_fixed', 'annual_percentage'], true)) {
            $this->validate([
                'raiseValue' => 'required|numeric|min:0.01'.($this->raiseMode === 'annual_percentage' ? '|max:100' : ''),
                'raiseNextDate' => 'required|date|after_or_equal:today',
            ], [
                'raiseValue.required' => 'Indica o valor do aumento.',
                'raiseValue.numeric' => 'O valor do aumento tem de ser numérico.',
                'raiseValue.min' => 'O valor do aumento tem de ser superior a zero.',
                'raiseValue.max' => 'A percentagem do aumento não pode exceder 100%.',
            ]);

            $metadata = $fixed->metadata ?? [];
            $metadata['annual_raise'] = [
                'enabled' => true,
                'type' => $this->raiseMode === 'annual_fixed' ? 'fixed' : 'percentage',
                'value' => (float) $this->raiseValue,
                'next_date' => $this->raiseNextDate,
            ];
            $fixed->metadata = $metadata;
            $fixed->save();
            $this->finishRaise('Aumento anual configurado e será aplicado automaticamente na data escolhida.');

            return;
        }

        $this->validate([
            'raiseValue' => 'required|numeric|min:0.01',
        ], [
            'raiseValue.required' => 'Indica o valor do aumento.',
            'raiseValue.numeric' => 'O valor do aumento tem de ser numérico.',
            'raiseValue.min' => 'O valor do aumento tem de ser superior a zero.',
        ]);

        if ($this->raiseMode === 'addition') {
            // Soma ao valor atual
            $fixed->amount += (float) $this->raiseValue;
        } else {
            // Define como o novo valor total
            $fixed->amount = (float) $this->raiseValue;
        }

        $fixed->save();

        $messages = [
            'imobiliario' => 'Renda atualizada com sucesso! 🏠',
            'freelance' => 'Valor de freelance atualizado! 💻',
            'investimento' => 'Rendimento de investimento atualizado! 📈',
            'reforma' => 'Pensão atualizada! 👴',
            'bolsa' => 'Bolsa atualizada! 🎓',
            'outro' => 'Rendimento atualizado! ✨',
        ];

        $this->finishRaise($messages[$this->raiseSourceType] ?? 'Salário atualizado! Parabéns pelo aumento! 🚀');
    }

    public function cancelAnnualRaise(): void
    {
        $fixed = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->findOrFail($this->selectedFixedId);

        $metadata = $fixed->metadata ?? [];
        unset($metadata['annual_raise']);
        $fixed->metadata = $metadata;
        $fixed->save();

        $this->finishRaise('Aumento anual automático cancelado.');
    }

    private function finishRaise(string $message): void
    {
        $this->showRaiseModal = false;
        $this->reset(['raiseValue', 'selectedFixedId', 'hasAnnualRaise']);
        $this->raiseMode = 'total';
        $this->raiseNextDate = '';
        $this->dispatch('modal-close-upgrade');
        $this->dispatch('toast', text: $message);
    }

    public function updatedRecWorkspaceId($value)
    {
        if ($value) {
            $ws = Workspace::find($value);
            if ($ws) {
                $this->recDescription = 'Salário - '.$ws->name;
                $this->recSource = 'emprego';
                $this->recFrequency = 'mensal';

                $myRecord = Employee::where('workspace_id', $ws->id)
                    ->where('user_id', Auth::id())
                    ->first();

                if ($myRecord) {
                    $this->recAmount = $myRecord->salary;
                    if ($myRecord->pay_day) {
                        $this->recDay = $myRecord->pay_day;
                    }
                }
            }
        } else {
            $this->recDescription = '';
            $this->recAmount = '';
            $this->recDay = '';
            $this->recSource = 'emprego';
            $this->recFrequency = 'mensal';
        }
    }

    public function saveFixed()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
            'recSource' => 'required|in:emprego,freelance,investimento,outro',
            'recFrequency' => 'required|in:semanal,mensal,anual',
        ]);

        $user = auth()->user();

        RecurringIncome::create([
            'user_id' => auth()->id(),
            'workspace_id' => $user->current_workspace_id,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'description' => $this->recDescription,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'is_active' => true,
            'source' => $this->recSource,
            'frequency' => $this->recFrequency,
            'tax_estimate' => $this->recTaxEstimate ?: null,
            'notes' => $this->recNotes ?: null,
        ]);

        $user->awardXp(30, 'rendimento fixo configurado');

        $this->reset(['recWorkspaceId', 'recDescription', 'recAmount', 'recDay', 'recTaxEstimate', 'recNotes', 'recBankAccountId']);
        $this->recSource = 'emprego';
        $this->recFrequency = 'mensal';
        $this->dispatch('modal-close-salario');
        $this->dispatch('toast', variant: 'success', text: $user->xpToastText(30, 'rendimento fixo configurado'));
    }

    #[On('mobile-open-extra-income')]
    public function openMobileExtraIncome(): void
    {
        $this->openExtraModal();
    }

    #[On('mobile-open-recent-contract')]
    public function openMobileSummaryContract(int $id): void
    {
        \App\Support\MobileRecord::find('contract', $id);
        $this->editFixed($id);
    }

    #[On('mobile-open-recent-income')]
    public function openRecentIncome(int $id): void
    {
        $income = \App\Support\MobileRecord::find('income', $id);
        if ($income->salary_income_type === 'statement_salary') {
            $this->redirectRoute('movements.index', ['edit_income' => $income->id]);

            return;
        }
        if (! $income->salary_recurring_income_id) {
            $this->editUnlinkedExtraIncome($id);

            return;
        }

        if ($income->salary_income_type === 'prize') {
            $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->findOrFail($income->salary_recurring_income_id);
            abort_unless((int) ($salary->metadata['bonus']['income_id'] ?? 0) === $id, 404);
            $this->editSalaryBonus($salary->id);
            $this->mobileRecentBonusIncomeId = $id;

            return;
        }

        if (in_array($income->salary_income_type, ['holiday_allowance', 'christmas_allowance'], true)) {
            $this->openSalaryIncomeHistory($income->salary_recurring_income_id, 'allowances');

            return;
        }

        $this->salaryIncomeHistoryId = $income->salary_recurring_income_id;
        $this->editSalaryExtraIncome($id);
    }

    public function openExtraModal(?int $salaryId = null, ?int $quantity = null)
    {
        $this->extraTab = 'general';
        $this->manualAllowanceType = 'holiday_allowance';
        $this->manualAllowanceSalaryId = '';
        $this->manualAllowanceAmount = '';
        $this->manualAllowanceDate = now()->format('Y-m-d');
        $this->manualAllowanceDestination = 'cash';
        $this->resetValidation();
        $this->reset(['description', 'amount', 'tax_estimate', 'notes', 'bankAccountId', 'extraSalaryId', 'serviceUnitAmount', 'editingSalaryExtraIncomeId']);
        $this->serviceQuantity = 1;
        $this->extraDestination = 'cash';
        $this->currency = strtoupper((string) (auth()->user()->currentWorkspace?->currency ?? 'EUR'));
        $this->received_at = now()->format('Y-m-d');
        $this->source = 'emprego';
        $this->frequency = 'pontual';

        if ($salaryId) {
            $user = auth()->user();
            $salary = RecurringIncome::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', $user->id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->findOrFail($salaryId);
            $this->extraSalaryId = $salary->id;
            $this->serviceUnitAmount = (float) ($salary->metadata['service_unit_price'] ?? '');
            $this->serviceQuantity = max(1, $quantity ?? 1);
            $this->extraDestination = 'salary';
        }

        // 1. Primeiro ativamos a renderização do modal no Blade
        $this->showExtraModal = true;

        // 2. Disparamos o evento para o Alpine.js abrir a animação
        // Usamos um pequeno delay interno ou apenas o dispatch
        $this->dispatch('modal-show-receita-extra');
    }

    public function editUnlinkedExtraIncome(int $incomeId): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $user = auth()->user();
        $income = Income::where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->whereNull('salary_recurring_income_id')
            ->findOrFail($incomeId);

        $this->extraTab = 'general';
        $this->reset(['description', 'amount', 'tax_estimate', 'notes', 'bankAccountId', 'extraSalaryId', 'serviceUnitAmount', 'editingSalaryExtraIncomeId']);
        $this->serviceQuantity = 1;
        $this->editingSalaryExtraIncomeId = $income->id;
        $this->description = $income->description;
        $this->amount = (float) $income->amount;
        $this->currency = strtoupper($income->currency ?: ($user->currentWorkspace?->currency ?? 'EUR'));
        $this->received_at = $income->received_at?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->tax_estimate = $income->tax_estimate;
        $this->notes = $income->notes ?? '';
        $this->extraDestination = $income->bank_account_id ? 'bank:'.$income->bank_account_id : 'cash';
        $this->source = $income->source ?? 'emprego';
        $this->frequency = $income->frequency ?? 'pontual';
        $this->showExtraModal = true;
        $this->dispatch('modal-show-receita-extra');
    }

    public function editSalaryExtraIncome(int $incomeId): void
    {
        $salary = $this->salaryDetailsContract((int) $this->salaryIncomeHistoryId);
        $income = Income::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->where('salary_recurring_income_id', $salary->id)
            ->where(function ($query): void {
                $query->whereNull('salary_income_type')->orWhere('salary_income_type', 'service');
            })
            ->findOrFail($incomeId);

        $this->extraTab = 'general';
        $this->salaryIncomeHistoryId = null;
        $this->editingSalaryExtraIncomeId = $income->id;
        $this->extraSalaryId = (string) $salary->id;
        $this->description = $income->description;
        $this->serviceUnitAmount = (float) ($income->service_unit_amount ?: $income->amount);
        $this->serviceQuantity = max(1, (int) ($income->service_quantity ?: 1));
        $this->amount = round((float) $this->serviceUnitAmount * $this->serviceQuantity, 2);
        $this->currency = strtoupper($income->currency);
        $this->received_at = $income->received_at?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->tax_estimate = $income->tax_estimate;
        $this->notes = $income->notes ?? '';
        $this->extraDestination = $income->added_to_salary ? 'salary' : ($income->bank_account_id ? 'bank:'.$income->bank_account_id : 'cash');
        $this->showExtraModal = true;
        $this->dispatch('modal-show-receita-extra');
    }

    public function newEmployment(bool $showModal = true): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $this->editingFixedId = null;
        $this->showPendingStatementSalaryPrompt = false;
        $this->pendingStatementSalaryDecision = '';
        $this->pendingStatementSalaryCompany = '';
        $this->pendingStatementSalaryIds = [];
        $this->pendingStatementSalaryAccountId = '';
        $this->pendingStatementSalaryChoices = [];
        $this->contractScanPhoto = null;
        $this->resetContractScanReview();
        $this->recCompanyLogoFile = null;
        $this->recCompanyLogoPath = null;
        $this->salaryFormMode = 'manual';
        $this->recDescription = '';
        $this->recPosition = '';
        $this->recDepartment = '';
        $this->recContractType = 'sem_termo';
        $this->recContractStatus = 'active';
        $this->recStartDate = now()->toDateString();
        $this->recEndDate = '';
        $this->recAnnualPayments = 14;
        $this->recDuodecimosPercentage = 0;
        $this->recDuodecimosStartDate = '';
        $this->recCivilStatus = 'solteiro';
        $this->recDependents = 0;
        $this->recTaxRegion = 'continente';
        $this->recWithholdingStatus = 'normal';
        $this->recOtherComplements = 0;
        $this->recProductivityBonus = 0;
        $this->recOvertime = 0;
        $this->recOtherIncome = 0;
        $this->recHealthInsurance = '';
        $this->recExpenseAllowance = 0;
        $this->recAdditionalBenefits = '';
        $this->recNotes = '';
        $this->recSalaryGross = 0;
        $this->recWorkingDays = 22;
        $this->recMealAllowance = 0;
        $this->recHolidayAllowanceSameAsSalary = true;
        $this->recHolidayAllowanceGross = 0;
        $this->recHolidayAllowancePaymentDate = '';
        $this->recChristmasAllowanceSameAsSalary = true;
        $this->recChristmasAllowanceGross = 0;
        $this->recChristmasAllowancePaymentDate = '';
        $this->recAllowancesInDuodecimos = false;
        $this->recIrsJovem = false;
        $this->recIrsJovemYear = 1;
        $this->recIrsJovemStartYear = '';
        $this->recBonusType = 'none';
        $this->recBonusCalculationMode = 'gross';
        $this->recBonusGross = 0;
        $this->recBonusNet = '';
        $this->recBonusDeductIrs = true;
        $this->recBonusIrsPercentage = 0;
        $this->recBonusIrsAmount = 0;
        $this->recBonusDeductSocialSecurity = true;
        $this->recBonusSocialSecurityPercentage = 11;
        $this->recBonusSocialSecurityAmount = 0;
        $this->recSalaryDestination = 'cash';
        $this->recMealDestination = 'cash';
        $this->recDay = 25;
        $this->recAmount = 0;
        $this->recOriginalMonthlyTotal = 0;
        $this->recSalaryReceivedThisMonth = false;
        $this->recBankAccountId = '';

        $this->recalculateEmploymentSalary();
        if ($showModal) {
            $this->dispatch('modal-show-emprego');
        }
    }

    public function openSalaryDetails(int $id): void
    {
        $salary = $this->salaryDetailsContract($id);
        app(SalaryPaymentAutomationService::class)->processSalaryPayment($salary);
        $this->salaryDetailsId = $id;
        $this->salaryDetailsTab = 'overview';
    }

    public function openSalaryPaymentHistory(int $id): void
    {
        $salary = $this->salaryDetailsContract($id);
        $automation = app(SalaryPaymentAutomationService::class);
        $automation->processSalaryPayment($salary);

        // Garante que os três meses seguintes aparecem como pagamentos pendentes.
        for ($monthOffset = 1; $monthOffset <= 3; $monthOffset++) {
            $automation->scheduleUpcomingSalaryPayment(
                $salary,
                now()->addMonthsNoOverflow($monthOffset)->startOfMonth()
            );
        }

        $this->salaryDetailsId = null;
        $this->salaryPaymentHistoryContractId = $salary->id;
        $this->editingSalaryPaymentId = null;
        $this->salaryPaymentForm = [];
        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
    }

    public function closeSalaryPaymentHistory(): void
    {
        $this->salaryPaymentHistoryContractId = null;
        $this->editingSalaryPaymentId = null;
        $this->salaryPaymentForm = [];
        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
    }

    public function restoreCurrentSalaryForecast(): void
    {
        abort_if(auth()->user()->isViewer(), 403);
        abort_unless($this->salaryPaymentHistoryContractId, 404);
        $salary = $this->salaryDetailsContract($this->salaryPaymentHistoryContractId);

        if (! app(SalaryPaymentAutomationService::class)->restoreCurrentMonthForecast($salary)) {
            $this->dispatch('toast', variant: 'error', text: 'Não foi possível repor a previsão: verifica o contrato e os pagamentos deste mês.');

            return;
        }

        $this->dispatch('toast', text: 'Previsão salarial reposta. O ordenado importado mantém-se separado.');
    }

    public function openIncomeSource(string $source): void
    {
        abort_unless(in_array($source, ['emprego', 'renda', 'freelance', 'investimento', 'reforma', 'bolsa', 'outro'], true), 404);

        if ($source === 'emprego') {
            $this->newEmployment();

            return;
        }

        $this->dispatch('modal-show-'.$source);
    }

    public function closeSalaryDetails(): void
    {
        $this->salaryDetailsId = null;
        $this->editingSalaryPaymentId = null;
        $this->salaryPaymentForm = [];
        $this->salaryDocumentFile = null;
    }

    public function setSalaryDetailsTab(string $tab): void
    {
        abort_unless(in_array($tab, ['overview', 'professional', 'composition', 'taxes', 'benefits', 'payments', 'documents', 'notes'], true), 404);
        $this->salaryDetailsTab = $tab;
    }

    public function openSalaryPaymentForm(?int $paymentId = null): void
    {
        if (! $paymentId) {
            $this->dispatch('toast', variant: 'error', text: 'Os pagamentos salariais são criados automaticamente.');

            return;
        }

        if ((int) $this->editingSalaryPaymentId === (int) $paymentId) {
            $this->editingSalaryPaymentId = null;
            $this->salaryPaymentForm = [];

            return;
        }

        $salaryId = $this->salaryPaymentHistoryContractId ?? $this->salaryDetailsId;
        abort_unless($salaryId, 404);
        $salary = $this->salaryDetailsContract((int) $salaryId);
        $payment = $this->salaryPaymentsQuery($salary)->findOrFail($paymentId);

        if (! in_array($payment->status, ['paid', 'pending', 'late'], true)) {
            $this->dispatch('toast', variant: 'error', text: 'Este pagamento não pode ser editado.');

            return;
        }

        $legacyMealBankAccountId = (int) ($salary->metadata['meal_bank_account_id'] ?? 0);
        $legacyMealDestination = $legacyMealBankAccountId > 0
            && (int) $payment->bank_account_id === $legacyMealBankAccountId
            && (int) $salary->bank_account_id !== $legacyMealBankAccountId;
        $paymentMainAccountId = $legacyMealDestination ? $salary->bank_account_id : $payment->bank_account_id;
        $paymentMealDestination = ($payment->meal_allowance_destination ?? 'meal_card') === 'bank' && $payment->meal_allowance_bank_account_id
            ? 'bank:'.(int) $payment->meal_allowance_bank_account_id
            : ($legacyMealDestination ? 'bank:'.$legacyMealBankAccountId : 'meal_card');

        $this->editingSalaryPaymentId = $payment->id;
        $this->salaryPaymentForm = [
            'payment_month' => (int) $payment->payment_month,
            'payment_year' => (int) $payment->payment_year,
            'paid_at' => $payment->paid_at?->format('Y-m-d') ?? '',
            'status' => $payment->status,
            'bank_account_id' => $paymentMainAccountId,
            'salary_base_gross' => (float) $payment->salary_base_gross,
            'allowances_duodecimos' => (float) $payment->allowances_duodecimos,
            'other_complements' => (float) $payment->other_complements,
            'social_security' => (float) $payment->social_security,
            'irs' => (float) $payment->irs,
            'other_deductions' => (float) $payment->other_deductions,
            'meal_allowance' => (float) $payment->meal_allowance,
            'meal_allowance_destination' => $paymentMealDestination,
            'net_received' => (float) $payment->net_received,
            'bank_balance_amount' => (float) $payment->bank_balance_amount,
            'is_automatic' => (bool) $payment->is_automatic,
            'notes' => $payment->notes ?? '',
        ];
        $this->salaryDetailsTab = 'payments';
    }

    public function saveSalaryPayment(): void
    {
        if (! $this->editingSalaryPaymentId) {
            $this->dispatch('toast', variant: 'error', text: 'Não é possível adicionar pagamentos. São criados automaticamente.');

            return;
        }

        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $this->validate([
            'salaryPaymentForm.payment_month' => 'required|integer|between:1,12',
            'salaryPaymentForm.payment_year' => 'required|integer|min:2000|max:2100',
            'salaryPaymentForm.paid_at' => 'nullable|date',
            'salaryPaymentForm.status' => 'required|in:pending,paid,late',
            'salaryPaymentForm.bank_account_id' => ['nullable', 'integer', Rule::exists('bank_accounts', 'id')->where('workspace_id', auth()->user()->current_workspace_id)],
            'salaryPaymentForm.salary_base_gross' => 'required|numeric|min:0',
            'salaryPaymentForm.allowances_duodecimos' => 'required|numeric|min:0',
            'salaryPaymentForm.other_complements' => 'required|numeric|min:0',
            'salaryPaymentForm.social_security' => 'required|numeric|min:0',
            'salaryPaymentForm.irs' => 'required|numeric|min:0',
            'salaryPaymentForm.other_deductions' => 'required|numeric|min:0',
            'salaryPaymentForm.meal_allowance' => 'required|numeric|min:0',
            'salaryPaymentForm.meal_allowance_destination' => ['required', 'string', Rule::in(array_merge(['meal_card'], $this->bankAccounts->map(fn (BankAccount $account): string => 'bank:'.$account->id)->all()))],
            'salaryPaymentForm.net_received' => 'required|numeric|min:0',
            'salaryPaymentForm.bank_balance_amount' => 'required|numeric|min:0',
            'salaryPaymentForm.is_automatic' => 'boolean',
            'salaryPaymentForm.notes' => 'nullable|string|max:2000',
        ]);

        $salaryId = $this->salaryPaymentHistoryContractId ?? $this->salaryDetailsId;
        abort_unless($salaryId, 404);
        $salary = $this->salaryDetailsContract((int) $salaryId);
        $payment = $this->salaryPaymentsQuery($salary)->findOrFail($this->editingSalaryPaymentId);

        if (! in_array($payment->status, ['paid', 'pending', 'late'], true)) {
            $this->editingSalaryPaymentId = null;
            $this->salaryPaymentForm = [];
            $this->dispatch('toast', variant: 'error', text: 'Este pagamento não pode ser editado.');

            return;
        }

        DB::transaction(function () use ($payment, $salary): void {
            $mealDestination = $this->salaryPaymentForm['meal_allowance_destination'] ?? 'meal_card';
            $mealBankAccountId = str_starts_with($mealDestination, 'bank:') ? (int) substr($mealDestination, 5) : null;
            if ($mealBankAccountId) {
                abort_unless(BankAccount::where('workspace_id', $salary->workspace_id)
                    ->whereKey($mealBankAccountId)
                    ->exists(), 422, 'Conta bancária do subsídio inválida.');
            }

            $previousAccountId = $payment->bank_account_id;
            $previousBankAmount = (float) $payment->bank_balance_amount;
            $previousMealAccountId = $payment->meal_allowance_bank_account_id;
            $previousMealBankAmount = (float) $payment->meal_allowance_bank_balance_amount;
            $wasAutomatic = (bool) $payment->is_automatic;
            $nextAccountId = $this->salaryPaymentForm['bank_account_id'] ?: null;
            $nextMealAccountId = $mealBankAccountId;
            $nextIsAutomatic = (bool) ($this->salaryPaymentForm['is_automatic'] ?? false);
            $mealAllowanceChanged = abs(
                (float) $this->salaryPaymentForm['meal_allowance'] - (float) $payment->meal_allowance
            ) >= 0.01;
            $rebuildMainBalance = $wasAutomatic && (! $nextIsAutomatic || (int) $previousAccountId !== (int) $nextAccountId);
            $rebuildMealBalance = $wasAutomatic && (! $nextIsAutomatic || (int) $previousMealAccountId !== (int) $nextMealAccountId);

            if ($rebuildMainBalance && $previousAccountId && $previousBankAmount > 0) {
                BankAccount::withoutGlobalScopes()
                    ->where('workspace_id', $payment->workspace_id)
                    ->whereKey($previousAccountId)
                    ->decrement('balance', $previousBankAmount);
                $payment->bank_balance_amount = 0;
            }
            if ($rebuildMealBalance && $previousMealAccountId && $previousMealBankAmount > 0) {
                BankAccount::withoutGlobalScopes()
                    ->where('workspace_id', $payment->workspace_id)
                    ->whereKey($previousMealAccountId)
                    ->decrement('balance', $previousMealBankAmount);
                $payment->meal_allowance_bank_balance_amount = 0;
            }

            $payment->fill([
                'payment_month' => $this->salaryPaymentForm['payment_month'],
                'payment_year' => $this->salaryPaymentForm['payment_year'],
                'paid_at' => $this->salaryPaymentForm['paid_at'] ?: null,
                'status' => $this->salaryPaymentForm['status'],
                'bank_account_id' => $nextAccountId,
                'meal_allowance_destination' => $mealBankAccountId ? 'bank' : 'meal_card',
                'meal_allowance_bank_account_id' => $mealBankAccountId,
                'meal_allowance_manual_override' => (bool) $payment->meal_allowance_manual_override || $mealAllowanceChanged,
                'is_automatic' => $nextIsAutomatic,
                'bank_balance_amount' => $this->salaryPaymentForm['bank_balance_amount'],
                'salary_base_gross' => $this->salaryPaymentForm['salary_base_gross'],
                'allowances_duodecimos' => $this->salaryPaymentForm['allowances_duodecimos'],
                'other_complements' => $this->salaryPaymentForm['other_complements'],
                'social_security' => $this->salaryPaymentForm['social_security'],
                'irs' => $this->salaryPaymentForm['irs'],
                'other_deductions' => $this->salaryPaymentForm['other_deductions'],
                'meal_allowance' => $this->salaryPaymentForm['meal_allowance'],
                'net_received' => $this->salaryPaymentForm['net_received'],
                'notes' => $this->salaryPaymentForm['notes'] ?? null,
            ]);

            if ($nextIsAutomatic) {
                $sameMainAccount = $wasAutomatic && (int) $previousAccountId === (int) $nextAccountId;
                $sameMealAccount = $wasAutomatic && (int) $previousMealAccountId === (int) $nextMealAccountId;
                $payment->bank_balance_amount = $sameMainAccount ? $previousBankAmount : 0;
                $payment->meal_allowance_bank_balance_amount = $sameMealAccount ? $previousMealBankAmount : 0;
            }

            $payment->save();
            $this->syncAutomaticSalaryPaymentBalance($payment, $salary);
        });

        $this->editingSalaryPaymentId = null;
        $this->salaryPaymentForm = [];
        $this->dispatch('toast', text: 'Pagamento salarial guardado.');
    }

    public function markSalaryPaymentPaid(int $paymentId): void
    {
        $this->dispatch('toast', variant: 'error', text: 'O pagamento será marcado como pago automaticamente na data prevista.');
    }

    public function deleteSalaryPayment(int $paymentId): void
    {
        if (! auth()->user()->isOwner()) {
            $this->dispatch('toast', variant: 'error', text: 'Apenas o administrador pode apagar pagamentos.');

            return;
        }

        $salary = $this->salaryDetailsContract((int) $this->salaryDetailsId);
        DB::transaction(function () use ($salary, $paymentId): void {
            $payment = $this->salaryPaymentsQuery($salary)->findOrFail($paymentId);
            if ($payment->is_automatic) {
                abort(409, 'Os pagamentos automáticos não podem ser eliminados.');
            }
            $payment->delete();
        });
        $this->dispatch('toast', text: 'Pagamento salarial eliminado.');
    }

    private function syncAutomaticSalaryPaymentBalance(SalaryPayment $payment, RecurringIncome $salary): void
    {
        if (! $payment->is_automatic) {
            return;
        }

        $mealGoesToBank = ($payment->meal_allowance_destination ?? 'meal_card') === 'bank';
        $startDate = ! empty($salary->metadata['start_date'])
            ? Carbon::parse($salary->metadata['start_date'])
            : null;
        $partialMonth = $startDate && $startDate->year === (int) $payment->payment_year
            && $startDate->month === (int) $payment->payment_month && $startDate->day > 1;
        $netIncludesMeal = ! $partialMonth && (! $mealGoesToBank || $payment->meal_allowance_bank_account_id);
        $targetMainAmount = 0.0;
        $targetMealAmount = 0.0;

        if ($payment->status === 'paid') {
            if ($payment->bank_account_id) {
                $targetMainAmount = (float) $payment->net_received
                    - ($netIncludesMeal ? (float) $payment->meal_allowance : 0);
                $targetMainAmount = round(max(0, $targetMainAmount), 2);
            }
            if ($mealGoesToBank && $payment->meal_allowance_bank_account_id) {
                $targetMealAmount = round(max(0, (float) $payment->meal_allowance), 2);
            }
        }

        $mainAccount = $payment->bank_account_id
            ? BankAccount::withoutGlobalScopes()
                ->where('workspace_id', $payment->workspace_id)
                ->find($payment->bank_account_id)
            : null;
        $mealAccount = $payment->meal_allowance_bank_account_id
            ? BankAccount::withoutGlobalScopes()
                ->where('workspace_id', $payment->workspace_id)
                ->find($payment->meal_allowance_bank_account_id)
            : null;

        $mainDelta = round($targetMainAmount - (float) $payment->bank_balance_amount, 2);
        if ($mainAccount && $mainDelta > 0) {
            $mainAccount->increment('balance', $mainDelta);
        } elseif ($mainAccount && $mainDelta < 0) {
            $mainAccount->decrement('balance', abs($mainDelta));
        } elseif (! $mainAccount) {
            $targetMainAmount = 0;
        }

        $mealDelta = round($targetMealAmount - (float) $payment->meal_allowance_bank_balance_amount, 2);
        if ($mealAccount && $mealDelta > 0) {
            $mealAccount->increment('balance', $mealDelta);
        } elseif ($mealAccount && $mealDelta < 0) {
            $mealAccount->decrement('balance', abs($mealDelta));
        } elseif (! $mealAccount) {
            $targetMealAmount = 0;
        }

        $payment->bank_balance_amount = $targetMainAmount;
        $payment->meal_allowance_bank_balance_amount = $targetMealAmount;
        $payment->save();
    }

    public function uploadSalaryDocument(): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $this->validate([
            'salaryDetailsId' => 'required|integer',
            'salaryDocumentFile' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'salaryDocumentType' => 'required|in:contract,payslip,irs,payment_proof,other',
        ]);

        $salary = $this->salaryDetailsContract((int) $this->salaryDetailsId);
        $path = $this->salaryDocumentFile->store("salary-documents/{$salary->workspace_id}/{$salary->user_id}/{$salary->id}", 'local');
        if (! $path) {
            throw new \RuntimeException('Não foi possível guardar o documento salarial.');
        }

        SalaryDocument::create([
            'recurring_income_id' => $salary->id,
            'user_id' => $salary->user_id,
            'workspace_id' => $salary->workspace_id,
            'document_type' => $this->salaryDocumentType,
            'original_name' => $this->salaryDocumentFile->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $this->salaryDocumentFile->getMimeType() ?: 'application/octet-stream',
            'file_size' => $this->salaryDocumentFile->getSize(),
        ]);
        $this->reset(['salaryDocumentFile']);
        $this->dispatch('toast', text: 'Documento salarial carregado.');
    }

    public function downloadSalaryDocument(int $documentId)
    {
        $document = $this->salaryDocumentsQuery($this->salaryDetailsContract((int) $this->salaryDetailsId))
            ->findOrFail($documentId);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function deleteSalaryDocument(int $documentId): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $document = $this->salaryDocumentsQuery($this->salaryDetailsContract((int) $this->salaryDetailsId))
            ->findOrFail($documentId);
        if (! Storage::disk('local')->delete($document->file_path)) {
            throw new \RuntimeException('Não foi possível eliminar o documento salarial.');
        }
        $document->delete();
        $this->dispatch('toast', text: 'Documento salarial eliminado.');
    }

    public function closeExtraModal()
    {
        $this->showExtraModal = false;
        $this->dispatch('modal-close-receita-extra');
    }

    public function closeRaiseModal()
    {
        $this->showRaiseModal = false;
    }

    public function editFixed($id, bool $showModal = true)
    {
        $record = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->findOrFail($id);
        abort_if($record->source === 'emprego' && (int) $record->user_id !== (int) auth()->id(), 404);

        $this->resetContractScanReview();
        $this->showPendingStatementSalaryPrompt = false;
        $this->pendingStatementSalaryDecision = '';
        $this->pendingStatementSalaryCompany = '';
        $this->pendingStatementSalaryIds = [];
        $this->pendingStatementSalaryAccountId = '';
        $this->pendingStatementSalaryChoices = [];

        // Guardamos o ID para saber que estamos em modo EDIÇÃO
        $this->editingFixedId = $record->id;

        // Dados Comuns
        $this->recDescription = $record->description;
        $this->recDay = $record->day_of_month;
        $this->recAmount = $record->amount;
        $this->recSource = $record->source;
        $this->recBankAccountId = $record->bank_account_id ?: '';

        // LÓGICA DE DECISÃO: Qual modal abrir?
        if ($record->source === 'imobiliario') {
            if (filled($this->recBankAccountId) && ! $this->rentalBankAccounts->contains('id', (int) $this->recBankAccountId)) {
                $this->recBankAccountId = '';
            }

            // Puxar dados da "metadata" para o modal de rendas
            $meta = $record->metadata;
            $this->recRentalGross = $meta['rental_gross'] ?? $record->amount;
            $this->recRentalExpenses = $meta['rental_expenses'] ?? 0;
            $this->recPropertyType = $meta['property_type'] ?? 'arrendamento';

            // Dispara o evento que o teu modal de rendas ouve
            $this->dispatch('modal-show-renda');
        } elseif ($record->source === 'emprego') {
            // Puxar dados da "metadata" para o modal de emprego
            $meta = $record->metadata ?? [];
            $this->recCompanyLogoFile = null;
            $this->recCompanyLogoPath = $meta['company_logo_path'] ?? null;
            $this->recSalaryDestination = $record->bank_account_id
                ? 'bank:'.$record->bank_account_id
                : 'cash';
            $this->recSalaryReceivedThisMonth = ($meta['received_month'] ?? null) === now()->format('Y-m');
            $this->recSalaryGross = $meta['salary_gross'] ?? 0;
            $this->recOriginalMonthlyTotal = (float) $record->amount
                + (! empty($meta['meal_card_income_id']) ? (float) ($meta['calculated_sa'] ?? 0) : 0);
            $this->recPosition = $meta['position'] ?? '';
            $this->recDepartment = $meta['department'] ?? '';
            $this->recContractType = $meta['contract_type'] ?? (($meta['statement_draft'] ?? false) ? 'outro' : 'sem_termo');
            $this->recContractStatus = $meta['contract_status'] ?? ($record->is_active ? 'active' : 'suspended');
            $this->recStartDate = ($meta['statement_draft'] ?? false)
                ? ($meta['start_date'] ?? '')
                : ($meta['start_date'] ?? $record->created_at?->toDateString() ?? '');
            $this->recEndDate = $meta['end_date'] ?? '';
            $this->recAnnualPayments = (int) ($meta['annual_payments'] ?? 14);
            $this->recDuodecimosPercentage = (int) ($meta['duodecimos_percentage'] ?? (! empty($meta['allowances_in_duodecimos']) ? 100 : 0));
            $this->recDuodecimosStartDate = $meta['duodecimos_start_date'] ?? '';
            $this->recCivilStatus = $meta['civil_status'] ?? 'solteiro';
            $this->recDependents = (int) ($meta['dependents'] ?? 0);
            $this->recTaxRegion = $meta['tax_region'] ?? 'continente';
            $this->recWithholdingStatus = $meta['withholding_status'] ?? 'normal';
            $this->recOtherComplements = (float) ($meta['other_complements'] ?? 0);
            $this->recProductivityBonus = (float) ($meta['productivity_bonus'] ?? 0);
            $this->recOvertime = (float) ($meta['overtime'] ?? 0);
            $this->recOtherIncome = (float) ($meta['other_income'] ?? 0);
            $this->recHealthInsurance = $meta['health_insurance'] ?? '';
            $this->recExpenseAllowance = (float) ($meta['expense_allowance'] ?? 0);
            $this->recAdditionalBenefits = $meta['additional_benefits'] ?? '';
            $this->recNotes = $record->notes ?? '';
            $this->recMealAllowance = $meta['meal_allowance'] ?? 0;
            $this->recWorkingDays = $meta['working_days'] ?? 22;
            $this->recMealDestination = match ($meta['meal_allowance_destination'] ?? 'same') {
                'bank' => ! empty($meta['meal_bank_account_id']) ? 'bank:'.$meta['meal_bank_account_id'] : 'cash',
                'meal_card', 'cash' => $meta['meal_allowance_destination'],
                default => 'cash',
            };
            $this->recHolidayAllowanceSameAsSalary = (bool) ($meta['holiday_allowance_same_as_salary'] ?? true);
            $this->recHolidayAllowanceGross = $meta['holiday_allowance_gross'] ?? 0;
            $this->recHolidayAllowancePaymentDate = $this->annualPaymentDateInput($meta['holiday_allowance_payment_month_day'] ?? null);
            $this->recChristmasAllowanceSameAsSalary = (bool) ($meta['christmas_allowance_same_as_salary'] ?? true);
            $this->recChristmasAllowanceGross = $meta['christmas_allowance_gross'] ?? 0;
            $this->recChristmasAllowancePaymentDate = $this->annualPaymentDateInput($meta['christmas_allowance_payment_month_day'] ?? null);
            $this->recAllowancesInDuodecimos = (bool) ($meta['allowances_in_duodecimos'] ?? false);
            $this->recIrsJovem = (bool) ($meta['irs_jovem'] ?? false);
            $this->recIrsJovemYear = (int) ($meta['irs_jovem_year'] ?? 1);
            $this->recIrsJovemStartYear = (string) ($meta['irs_jovem_start_year'] ?? '');
            $bonus = $meta['bonus'] ?? [];
            $this->recBonusType = $bonus['type'] ?? 'none';
            $this->recBonusCalculationMode = 'gross';
            $this->recBonusGross = $bonus['gross'] ?? 0;
            $this->recBonusNet = $bonus['net'] ?? '';
            $this->recBonusDate = $bonus['received_at'] ?? now()->format('Y-m-d');
            $this->recalculateEmploymentSalary();
            $payroll = $this->calculateEmploymentPayroll();
            $this->recBonusDeductIrs = (bool) ($bonus['deduct_irs'] ?? true);
            $this->recBonusIrsPercentage = (float) ($bonus['irs_percentage'] ?? $payroll['effective_irs_rate']);
            $this->recBonusDeductSocialSecurity = (bool) ($bonus['deduct_social_security'] ?? true);
            $this->recBonusSocialSecurityPercentage = (float) ($bonus['social_security_percentage'] ?? 11);
            $this->recalculateBonusAmounts();

            $this->closeSalaryDetails();
            if ($showModal) {
                $this->dispatch('modal-show-emprego');
            }
        } elseif ($record->source === 'freelance') {
            $meta = $record->metadata;
            $this->recFreelanceActivity = $meta['freelance_activity'] ?? '';
            $this->recFreelanceType = $meta['freelance_type'] ?? 'prestacao_servicos';
            $this->recFreelanceGross = $meta['freelance_gross'] ?? $record->amount;
            $this->recFreelanceExpenses = $meta['freelance_expenses'] ?? 0;
            $this->recFreelanceWithholding = $meta['freelance_withholding'] ?? 0;
            $this->recFreelanceFrequency = $record->frequency ?? 'mensal';

            $this->dispatch('modal-show-freelance');
        } elseif ($record->source === 'investimento') {
            $meta = $record->metadata;
            $this->recInvestmentType = $meta['investment_type'] ?? 'dividendos';
            $this->recInvestmentName = $meta['investment_name'] ?? '';
            $this->recInvestmentAmount = $meta['investment_amount'] ?? $record->amount;
            $this->recInvestmentExpenses = $meta['investment_expenses'] ?? 0;
            $this->recInvestmentFrequency = $record->frequency ?? 'mensal';

            $this->dispatch('modal-show-investimento');
        } elseif ($record->source === 'reforma') {
            $meta = $record->metadata;
            $this->recPensionType = $meta['pension_type'] ?? 'velhice';
            $this->recPensionEntity = $meta['pension_entity'] ?? '';
            $this->recPensionGross = $meta['pension_gross'] ?? $record->amount;
            $this->recPensionAmount = $record->amount;

            $this->dispatch('modal-show-reforma');
        } elseif ($record->source === 'bolsa') {
            $meta = $record->metadata;
            $this->recScholarshipType = $meta['scholarship_type'] ?? 'estudo';
            $this->recScholarshipEntity = $meta['scholarship_entity'] ?? '';
            $this->recScholarshipAmount = $record->amount;
            $this->recScholarshipFrequency = $record->frequency ?? 'mensal';
            $this->recScholarshipEndDate = $meta['scholarship_end_date'] ?? '';

            $this->dispatch('modal-show-bolsa');
        } elseif ($record->source === 'outro') {
            $meta = $record->metadata;
            $this->recOtherSourceDetail = $meta['other_source_detail'] ?? $record->description;
            $this->recOtherAmount = $record->amount;
            $this->recOtherFrequency = $record->frequency ?? 'mensal';

            $this->dispatch('modal-show-outro');
        }
    }

    public function editSalaryBonus(int $id): void
    {
        $this->mobileRecentBonusIncomeId = null;
        $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->where('source', 'emprego')
            ->whereNull('metadata->income_type')
            ->findOrFail($id);
        $metadata = $salary->metadata ?? [];
        $bonus = $metadata['bonus'] ?? [];

        $this->salaryBonusId = $salary->id;
        $this->recDescription = $salary->description;
        $this->recSalaryGross = $metadata['salary_gross'] ?? 0;
        $this->recPosition = $metadata['position'] ?? '';
        $this->recDepartment = $metadata['department'] ?? '';
        $this->recContractType = $metadata['contract_type'] ?? 'sem_termo';
        $this->recContractStatus = $metadata['contract_status'] ?? ($salary->is_active ? 'active' : 'suspended');
        $this->recStartDate = $metadata['start_date'] ?? $salary->created_at?->toDateString() ?? '';
        $this->recEndDate = $metadata['end_date'] ?? '';
        $this->recAnnualPayments = (int) ($metadata['annual_payments'] ?? 14);
        $this->recDuodecimosPercentage = (int) ($metadata['duodecimos_percentage'] ?? (! empty($metadata['allowances_in_duodecimos']) ? 100 : 0));
        $this->recDuodecimosStartDate = $metadata['duodecimos_start_date'] ?? '';
        $this->recCivilStatus = $metadata['civil_status'] ?? 'solteiro';
        $this->recDependents = (int) ($metadata['dependents'] ?? 0);
        $this->recTaxRegion = $metadata['tax_region'] ?? 'continente';
        $this->recWithholdingStatus = $metadata['withholding_status'] ?? 'normal';
        $this->recOtherComplements = (float) ($metadata['other_complements'] ?? 0);
        $this->recProductivityBonus = (float) ($metadata['productivity_bonus'] ?? 0);
        $this->recOvertime = (float) ($metadata['overtime'] ?? 0);
        $this->recOtherIncome = (float) ($metadata['other_income'] ?? 0);
        $this->recHealthInsurance = $metadata['health_insurance'] ?? '';
        $this->recExpenseAllowance = (float) ($metadata['expense_allowance'] ?? 0);
        $this->recAdditionalBenefits = $metadata['additional_benefits'] ?? '';
        $this->recMealAllowance = $metadata['meal_allowance'] ?? 0;
        $this->recWorkingDays = $metadata['working_days'] ?? 22;
        $this->recMealDestination = match ($metadata['meal_allowance_destination'] ?? 'same') {
            'bank' => ! empty($metadata['meal_bank_account_id']) ? 'bank:'.$metadata['meal_bank_account_id'] : 'same',
            'meal_card', 'cash' => $metadata['meal_allowance_destination'],
            default => 'same',
        };
        $this->recHolidayAllowanceSameAsSalary = (bool) ($metadata['holiday_allowance_same_as_salary'] ?? true);
        $this->recHolidayAllowanceGross = $metadata['holiday_allowance_gross'] ?? 0;
        $this->recChristmasAllowanceSameAsSalary = (bool) ($metadata['christmas_allowance_same_as_salary'] ?? true);
        $this->recChristmasAllowanceGross = $metadata['christmas_allowance_gross'] ?? 0;
        $this->recAllowancesInDuodecimos = (bool) ($metadata['allowances_in_duodecimos'] ?? false);
        $this->recIrsJovem = (bool) ($metadata['irs_jovem'] ?? false);
        $this->recIrsJovemYear = (int) ($metadata['irs_jovem_year'] ?? 1);
        $this->recIrsJovemStartYear = (string) ($metadata['irs_jovem_start_year'] ?? '');
        $this->recBonusCalculationMode = 'gross';
        $this->recBonusGross = $bonus['gross'] ?? 0;
        $this->recBonusNet = $bonus['net'] ?? '';
        $this->recBonusDate = $bonus['received_at'] ?? now()->format('Y-m-d');
        $this->recalculateEmploymentSalary();
        $payroll = $this->calculateEmploymentPayroll();
        $this->recBonusDeductIrs = (bool) ($bonus['deduct_irs'] ?? true);
        $this->recBonusIrsPercentage = (float) ($bonus['irs_percentage'] ?? $payroll['effective_irs_rate']);
        $this->recBonusDeductSocialSecurity = (bool) ($bonus['deduct_social_security'] ?? true);
        $this->recBonusSocialSecurityPercentage = (float) ($bonus['social_security_percentage'] ?? 11);
        $this->recalculateBonusAmounts();

        $this->showSalaryBonusModal = true;
        $this->dispatch('modal-show-salary-bonus');
    }

    public function saveSalaryBonus(): void
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        if ($this->recBonusCalculationMode === 'net') {
            $this->validate([
                'recBonusNet' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
                'recBonusIrsPercentage' => 'required|numeric|between:0,100|decimal:0,4',
                'recBonusSocialSecurityPercentage' => 'required|numeric|between:0,100|decimal:0,4',
            ], [
                'recBonusNet.required' => 'Indica o valor líquido do prémio.',
                'recBonusNet.numeric' => 'Indica um valor líquido válido.',
                'recBonusNet.min' => 'O valor líquido não pode ser negativo.',
                'recBonusNet.max' => 'O valor líquido ultrapassa o limite permitido.',
                'recBonusNet.decimal' => 'Indica o valor líquido com até duas casas decimais.',
                'recBonusIrsPercentage.decimal' => 'Indica a taxa de IRS com até quatro casas decimais.',
                'recBonusSocialSecurityPercentage.decimal' => 'Indica a taxa de Segurança Social com até quatro casas decimais.',
            ]);
            if (! $this->recalculateBonusFromNet()) {
                return;
            }
        } else {
            $this->recalculateBonusAmounts();
        }
        $this->validate([
            'salaryBonusId' => 'required|integer',
            'recBonusGross' => 'required|numeric|min:0',
            'recBonusDeductIrs' => 'required|boolean',
            'recBonusIrsPercentage' => 'required|numeric|between:0,100',
            'recBonusDeductSocialSecurity' => 'required|boolean',
            'recBonusSocialSecurityPercentage' => 'required|numeric|between:0,100',
            'recBonusDate' => 'required|date',
        ]);

        DB::transaction(function (): void {
            $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->lockForUpdate()
                ->findOrFail($this->salaryBonusId);
            $metadata = $salary->metadata ?? [];
            $oldBonus = $metadata['bonus'] ?? [];
            $oldBonusIncomeId = $oldBonus['income_id'] ?? null;

            $bonusData = null;
            if ((float) $this->recBonusGross > 0) {
                $bonusData = [
                    'type' => 'one_off',
                    'gross' => round((float) $this->recBonusGross, 2),
                    'net' => round((float) $this->recBonusNet, 2),
                    'deduct_irs' => $this->recBonusDeductIrs,
                    'irs_percentage' => (float) $this->recBonusIrsPercentage,
                    'irs_amount' => (float) $this->recBonusIrsAmount,
                    'deduct_social_security' => $this->recBonusDeductSocialSecurity,
                    'social_security_percentage' => (float) $this->recBonusSocialSecurityPercentage,
                    'social_security_amount' => (float) $this->recBonusSocialSecurityAmount,
                    'received_at' => $this->recBonusDate,
                ];
            }

            $basePayroll = $this->calculateEmploymentPayroll(duodecimos: $this->configuredMonthlyDuodecimos());

            $metadata['calculated_irs'] = $basePayroll['irs'];
            $metadata['calculated_ss'] = $basePayroll['social_security'];
            $metadata['bonus'] = $bonusData ?? null;
            $salary->amount = max(
                0,
                (float) $basePayroll['net']
                    - (! empty($metadata['meal_card_income_id']) ? (float) ($metadata['calculated_sa'] ?? 0) : 0),
            );
            $salary->metadata = $metadata;
            $salary->save();

            if ($bonusData !== null) {
                $bonusIncome = $oldBonusIncomeId
                    ? Income::where('workspace_id', $salary->workspace_id)
                        ->where('user_id', $salary->user_id)
                        ->whereKey($oldBonusIncomeId)
                        ->firstOrFail()
                    : new Income;
                $bonusIncome->fill([
                    'user_id' => $salary->user_id,
                    'workspace_id' => $salary->workspace_id,
                    'salary_recurring_income_id' => $salary->id,
                    'salary_income_type' => 'prize',
                    'description' => 'Prémio — '.$salary->description,
                    'amount' => $bonusData['net'],
                    'currency' => 'EUR',
                    'received_at' => $bonusData['received_at'],
                    'type' => 'Extra',
                    'source' => 'emprego',
                    'frequency' => 'pontual',
                    'notes' => 'Valor bruto: '.number_format($bonusData['gross'], 2, ',', ' ').' €. IRS: '.number_format($bonusData['irs_amount'], 2, ',', ' ').' €. Segurança Social: '.number_format($bonusData['social_security_amount'], 2, ',', ' ').' €. Valor líquido estimado: '.number_format($bonusData['net'], 2, ',', ' ').' €.',
                ]);
                $bonusIncome->save();
                $bonusData['income_id'] = $bonusIncome->id;
                $salary->metadata = array_merge($salary->metadata ?? [], ['bonus' => $bonusData]);
                $salary->save();
            } elseif ($oldBonusIncomeId) {
                Income::where('workspace_id', $salary->workspace_id)
                    ->where('user_id', $salary->user_id)
                    ->whereKey($oldBonusIncomeId)
                    ->delete();
            }
        });

        $this->showSalaryBonusModal = false;
        $this->dispatch('modal-close-salary-bonus');
        if ($this->dashboardMode) {
            $this->dispatch('dashboard-record-created');
        }
        $this->dispatch('toast', text: 'Prémio do contrato atualizado.');
        $this->reset(['salaryBonusId', 'recBonusGross', 'recBonusNet']);
        $this->recBonusType = 'none';
        $this->recBonusGross = 0;
        $this->recBonusCalculationMode = 'gross';
        $this->recBonusDeductIrs = true;
        $this->recBonusIrsPercentage = 0;
        $this->recBonusIrsAmount = 0;
        $this->recBonusDeductSocialSecurity = true;
        $this->recBonusSocialSecurityPercentage = 11;
        $this->recBonusSocialSecurityAmount = 0;
        $this->recBonusDate = now()->format('Y-m-d');
    }

    public function closeSalaryBonusModal(): void
    {
        $this->showSalaryBonusModal = false;
        $this->mobileRecentBonusIncomeId = null;
        $this->dispatch('modal-close-salary-bonus');
    }

    public function openSalaryIncomeHistory(int $salaryId, string $type = 'service'): void
    {
        abort_unless(in_array($type, ['service', 'prize', 'allowances'], true), 422);

        $user = auth()->user();
        $salary = RecurringIncome::where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->where('source', 'emprego')
            ->whereNull('metadata->income_type')
            ->findOrFail($salaryId);

        $this->salaryIncomeHistoryId = $salary->id;
        $this->salaryIncomeHistoryType = $type;
        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
    }

    public function closeSalaryIncomeHistory(): void
    {
        $this->salaryIncomeHistoryId = null;
        $this->salaryIncomeHistoryType = 'service';
        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
    }

    public function editAnnualAllowance(int $incomeId): void
    {
        abort_if(auth()->user()->isViewer(), 403);
        $income = $this->annualAllowanceHistoryQuery()->findOrFail($incomeId);

        if ($this->editingAnnualAllowanceId === $income->id) {
            $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
            $this->resetValidation('annualAllowanceAmount');

            return;
        }

        $this->editingAnnualAllowanceId = $income->id;
        $this->annualAllowanceAmount = (float) $income->amount;
        $this->resetValidation('annualAllowanceAmount');
    }

    public function saveAnnualAllowance(): void
    {
        abort_if(auth()->user()->isViewer(), 403);
        $data = $this->validate(['annualAllowanceAmount' => 'required|numeric|min:0.01|max:999999999']);

        DB::transaction(function () use ($data): void {
            $income = $this->annualAllowanceHistoryQuery()
                ->lockForUpdate()
                ->findOrFail($this->editingAnnualAllowanceId);
            $previousAmount = (float) $income->amount;
            $income->amount = round((float) $data['annualAllowanceAmount'], 2);
            if (! str_contains((string) $income->notes, 'Valor líquido corrigido manualmente.')) {
                $income->notes = trim(($income->notes ?? '').' Valor líquido corrigido manualmente.');
            }
            $income->save();

            $difference = round((float) $income->amount - $previousAmount, 2);
            if ($income->bank_account_id && $income->bank_balance_posted && $difference !== 0.0) {
                $updated = BankAccount::withoutGlobalScopes()
                    ->where('workspace_id', $income->workspace_id)
                    ->whereKey($income->bank_account_id)
                    ->increment('balance', $difference);
                if (! $updated) {
                    throw new \RuntimeException('Não foi possível atualizar o saldo da conta associada ao subsídio.');
                }
            }
        });

        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
        $this->dispatch('toast', text: 'Valor do subsídio atualizado.');
    }

    public function deleteAnnualAllowance(int $incomeId): void
    {
        abort_if(auth()->user()->isViewer(), 403);
        abort_unless($this->salaryIncomeHistoryType === 'allowances' && $this->salaryIncomeHistoryId, 404);

        DB::transaction(function () use ($incomeId): void {
            $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())->where('source', 'emprego')
                ->whereNull('metadata->income_type')->lockForUpdate()->findOrFail($this->salaryIncomeHistoryId);
            $income = $this->annualAllowanceHistoryQuery()
                ->where('salary_recurring_income_id', $salary->id)->lockForUpdate()->findOrFail($incomeId);

            if ($income->bank_account_id && $income->bank_balance_posted) {
                $updated = BankAccount::withoutGlobalScopes()->where('workspace_id', $income->workspace_id)
                    ->where('user_id', $income->user_id)->whereKey($income->bank_account_id)
                    ->decrement('balance', (float) $income->amount);
                if (! $updated) {
                    throw new \RuntimeException('Não foi possível atualizar o saldo da conta associada ao subsídio.');
                }
            }

            foreach ($income->goalContributions()->lockForUpdate()->get() as $contribution) {
                $goal = Goal::where('workspace_id', $income->workspace_id)
                    ->lockForUpdate()->findOrFail($contribution->goal_id);
                $goal->current_amount = max(0, round((float) $goal->current_amount - (float) $contribution->amount, 2));
                $goal->save();
                $contribution->delete();
            }

            $year = (string) $income->received_at->year;
            $type = $income->salary_income_type;
            $metadata = $salary->metadata ?? [];
            if (($metadata['annual_allowance_records'][$year][$type] ?? null) == $income->id) {
                unset($metadata['annual_allowance_records'][$year][$type]);
            }
            unset($metadata['annual_allowance_pending_amounts'][$year][$type]);
            $metadata['annual_allowance_deleted'][$year][$type] = true;
            $salary->metadata = $metadata;
            $salary->save();
            $income->delete();
        });

        $this->reset(['editingAnnualAllowanceId', 'annualAllowanceAmount']);
        Cache::forget('dashboard:top-accounts:'.auth()->user()->current_workspace_id.':'.auth()->id());
        Cache::forget('dashboard:account-overview:v1:'.auth()->user()->current_workspace_id.':'.auth()->id());
        $this->dispatch('dashboard-record-created');
        $this->dispatch('toast', text: 'Registo do subsídio eliminado.');
    }

    private function annualAllowanceHistoryQuery()
    {
        return Income::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->whereIn('salary_recurring_income_id', array_filter([
                $this->salaryIncomeHistoryId,
                $this->salaryPaymentHistoryContractId,
            ]))
            ->whereIn('salary_income_type', ['holiday_allowance', 'christmas_allowance'])
            ->whereDate('received_at', '<=', now()->toDateString());
    }

    public function updated($propertyName)
    {
        if ($propertyName === 'recDescription') {
            $this->showPendingStatementSalaryPrompt = false;
            $this->pendingStatementSalaryDecision = '';
            $this->pendingStatementSalaryIds = [];
        }

        if ($propertyName === 'recContractType' && $this->recContractType === 'sem_termo') {
            $this->recEndDate = '';
        }

        if ($propertyName === 'source' && $this->source !== 'emprego') {
            $this->extraSalaryId = '';
            $this->serviceUnitAmount = '';
            $this->serviceQuantity = 1;
            $this->amount = '';
        } elseif ($propertyName === 'extraSalaryId' && ! $this->extraSalaryId) {
            $this->serviceUnitAmount = '';
            $this->serviceQuantity = 1;
            $this->amount = '';
        } elseif ($propertyName === 'extraSalaryId' && $this->mobileMode && $this->extraTab === 'service') {
            $salary = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())->where('source', 'emprego')
                ->whereNull('metadata->income_type')->findOrFail($this->extraSalaryId);
            $this->serviceUnitAmount = $salary->metadata['service_unit_price'] ?? '';
            $this->extraDestination = 'salary';
            $this->amount = round((float) $this->serviceUnitAmount * $this->serviceQuantity, 2);
        }

        if (in_array($propertyName, ['serviceUnitAmount', 'serviceQuantity'], true)) {
            $this->amount = round((float) $this->serviceUnitAmount * max(0, (int) $this->serviceQuantity), 2);
        }

        // --- 1. LÓGICA DE SALÁRIO (EMPREGO) ---
        if (($propertyName === 'recDay' && $this->recDuodecimosStartDate !== '') || in_array($propertyName, [
            'recSalaryGross', 'recMealAllowance', 'recWorkingDays',
            'recHolidayAllowanceSameAsSalary', 'recHolidayAllowanceGross',
            'recChristmasAllowanceSameAsSalary', 'recChristmasAllowanceGross',
            'recAllowancesInDuodecimos', 'recDuodecimosPercentage', 'recDuodecimosStartDate', 'recIrsJovem', 'recIrsJovemYear',
            'recIrsJovemStartYear', 'recCivilStatus', 'recDependents', 'recWithholdingStatus',
            'recOtherComplements', 'recProductivityBonus', 'recOvertime', 'recOtherIncome',
            'recMealDestination', 'recSalaryDestination',
        ], true)) {
            if ($propertyName === 'recAllowancesInDuodecimos') {
                $this->recDuodecimosPercentage = $this->recAllowancesInDuodecimos
                    ? max(0, $this->recDuodecimosPercentage) ?: 100
                    : 0;
            } elseif ($propertyName === 'recDuodecimosPercentage') {
                $this->recAllowancesInDuodecimos = (int) $this->recDuodecimosPercentage > 0;
            }

            $this->recalculateEmploymentSalary();
        }

        if ($propertyName === 'recBonusNet') {
            $this->recBonusCalculationMode = 'net';
            $this->recalculateBonusFromNet();
        } elseif (in_array($propertyName, [
            'recBonusGross',
            'recBonusDeductIrs',
            'recBonusIrsPercentage',
            'recBonusDeductSocialSecurity',
            'recBonusSocialSecurityPercentage',
        ], true)) {
            if ($propertyName === 'recBonusGross') {
                $this->recBonusCalculationMode = 'gross';
                $this->resetValidation('recBonusNet');
            }
            if ($this->recBonusCalculationMode === 'net') {
                $this->recalculateBonusFromNet();
            } else {
                $this->recalculateBonusAmounts();
            }
        }

        // --- 2. LÓGICA DE RENDAS (IMOBILIÁRIO) ---
        if (in_array($propertyName, ['recRentalGross', 'recRentalExpenses'])) {
            $grossIncome = (float) $this->recRentalGross;
            $expenses = (float) $this->recRentalExpenses;

            /*
             * No imobiliário, o valor líquido que vai para a BD é:
             * Renda Bruta - Despesas (com um mínimo de 0)
             */
            $this->recAmount = round(max(0, $grossIncome - $expenses), 2);
        }

        // --- 3. LÓGICA DE FREELANCE / RECIBOS VERDES ---
        if (in_array($propertyName, ['recFreelanceGross', 'recFreelanceExpenses', 'recFreelanceWithholding'])) {
            $this->recAmount = round(max(0, (float) $this->recFreelanceGross - (float) $this->recFreelanceExpenses - (float) $this->recFreelanceWithholding), 2);
        }

        // --- 4. LÓGICA DE INVESTIMENTOS / DIVIDENDOS ---
        if (in_array($propertyName, ['recInvestmentAmount', 'recInvestmentExpenses'])) {
            $this->recAmount = round(max(0, (float) $this->recInvestmentAmount - (float) $this->recInvestmentExpenses), 2);
        }

        // --- 5. LÓGICA DE REFORMA / PENSÃO ---
        if (in_array($propertyName, ['recPensionAmount'])) {
            $this->recAmount = round((float) $this->recPensionAmount, 2);
        }

        // --- 6. LÓGICA DE BOLSA DE ESTUDO ---
        if (in_array($propertyName, ['recScholarshipAmount'])) {
            $this->recAmount = round((float) $this->recScholarshipAmount, 2);
        }

        // --- 7. LÓGICA DE OUTRA FONTE ---
        if (in_array($propertyName, ['recOtherAmount'])) {
            $this->recAmount = round((float) $this->recOtherAmount, 2);
        }
    }

    public function saveRental()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recRentalGross' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        if (filled($this->recBankAccountId) && ! $this->rentalBankAccounts->contains('id', (int) $this->recBankAccountId)) {
            throw ValidationException::withMessages([
                'recBankAccountId' => 'Seleciona uma conta bancária válida. As contas de investimento não podem receber este rendimento.',
            ]);
        }

        $data = [
            'description' => $this->recDescription,
            'amount' => $this->recAmount, // Valor já calculado pelo updated()
            'day_of_month' => $this->recDay,
            'source' => 'imobiliario',
            'frequency' => 'mensal',
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'rental_gross' => $this->recRentalGross,
                'rental_expenses' => $this->recRentalExpenses,
                'property_type' => $this->recPropertyType,
            ],
        ];

        if ($this->editingFixedId) {
            // ATUALIZAÇÃO
            RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)->where('user_id', auth()->id())->findOrFail($this->editingFixedId)->update($data);
            $this->dispatch('toast', text: 'Renda atualizada com sucesso! 🏠');
        } else {
            // CRIAÇÃO NOVA
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Novo rendimento imobiliário registado! 🏠');
        }

        $this->editingFixedId = null; // Limpa o estado de edição
        $this->dispatch('modal-close-renda');
        $this->reset(['recDescription', 'recAmount', 'recRentalGross', 'recRentalExpenses', 'recDay', 'recBankAccountId']);
    }

    // ══════════════════════════════════════════════════════════════
    // 💻 FREELANCE / RECIBOS VERDES
    // ══════════════════════════════════════════════════════════════
    public function openFreelanceModal()
    {
        $this->editingFixedId = null;
        $this->reset(['recDescription', 'recFreelanceActivity', 'recFreelanceGross', 'recFreelanceExpenses', 'recFreelanceWithholding', 'recAmount', 'recDay', 'recBankAccountId']);
        $this->recFreelanceType = 'prestacao_servicos';
        $this->recFreelanceFrequency = 'mensal';
        $this->recDay = 1;
        $this->dispatch('modal-show-freelance');
    }

    public function saveFreelance()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recFreelanceGross' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        $data = [
            'description' => $this->recDescription,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'source' => 'freelance',
            'frequency' => $this->recFreelanceFrequency,
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'freelance_activity' => $this->recFreelanceActivity,
                'freelance_type' => $this->recFreelanceType,
                'freelance_gross' => $this->recFreelanceGross,
                'freelance_expenses' => $this->recFreelanceExpenses,
                'freelance_withholding' => $this->recFreelanceWithholding,
            ],
        ];

        if ($this->editingFixedId) {
            RecurringIncome::where('id', $this->editingFixedId)
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
                ->update($data);
            $this->dispatch('toast', text: 'Rendimento de freelance atualizado! 💻');
        } else {
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Novo rendimento de freelance registado! 💻');
        }

        $this->editingFixedId = null;
        $this->dispatch('modal-close-freelance');
        $this->reset(['recDescription', 'recFreelanceActivity', 'recFreelanceGross', 'recFreelanceExpenses', 'recFreelanceWithholding', 'recAmount', 'recDay', 'recBankAccountId']);
    }

    // ══════════════════════════════════════════════════════════════
    // 📈 INVESTIMENTOS / DIVIDENDOS
    // ══════════════════════════════════════════════════════════════
    public function openInvestmentModal()
    {
        $this->editingFixedId = null;
        $this->reset(['recDescription', 'recInvestmentName', 'recInvestmentAmount', 'recInvestmentExpenses', 'recAmount', 'recDay', 'recBankAccountId']);
        $this->recInvestmentType = 'dividendos';
        $this->recInvestmentFrequency = 'mensal';
        $this->recDay = 1;
        $this->dispatch('modal-show-investimento');
    }

    public function saveInvestment()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recInvestmentAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        $data = [
            'description' => $this->recDescription,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'source' => 'investimento',
            'frequency' => $this->recInvestmentFrequency,
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'investment_type' => $this->recInvestmentType,
                'investment_name' => $this->recInvestmentName,
                'investment_amount' => $this->recInvestmentAmount,
                'investment_expenses' => $this->recInvestmentExpenses,
            ],
        ];

        if ($this->editingFixedId) {
            RecurringIncome::where('id', $this->editingFixedId)
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
                ->update($data);
            $this->dispatch('toast', text: 'Rendimento de investimento atualizado! 📈');
        } else {
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Novo rendimento de investimento registado! 📈');
        }

        $this->editingFixedId = null;
        $this->dispatch('modal-close-investimento');
        $this->reset(['recDescription', 'recInvestmentName', 'recInvestmentAmount', 'recInvestmentExpenses', 'recAmount', 'recDay', 'recBankAccountId']);
    }

    // ══════════════════════════════════════════════════════════════
    // 👴 REFORMA / PENSÃO
    // ══════════════════════════════════════════════════════════════
    public function openPensionModal()
    {
        $this->editingFixedId = null;
        $this->reset(['recDescription', 'recPensionEntity', 'recPensionGross', 'recPensionAmount', 'recAmount', 'recDay', 'recBankAccountId']);
        $this->recPensionType = 'velhice';
        $this->recDay = 1;
        $this->dispatch('modal-show-reforma');
    }

    public function savePension()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recPensionAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        $data = [
            'description' => $this->recDescription,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'source' => 'reforma',
            'frequency' => 'mensal',
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'pension_type' => $this->recPensionType,
                'pension_entity' => $this->recPensionEntity,
                'pension_gross' => $this->recPensionGross,
            ],
        ];

        if ($this->editingFixedId) {
            RecurringIncome::where('id', $this->editingFixedId)
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->update($data);
            $this->dispatch('toast', text: 'Pensão atualizada! 👴');
        } else {
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Nova pensão registada! 👴');
        }

        $this->editingFixedId = null;
        $this->dispatch('modal-close-reforma');
        $this->reset(['recDescription', 'recPensionEntity', 'recPensionGross', 'recPensionAmount', 'recAmount', 'recDay', 'recBankAccountId']);
    }

    // ══════════════════════════════════════════════════════════════
    // 🎓 BOLSA DE ESTUDO / APOIO À FORMAÇÃO
    // ══════════════════════════════════════════════════════════════
    public function openScholarshipModal()
    {
        $this->editingFixedId = null;
        $this->reset(['recDescription', 'recScholarshipEntity', 'recScholarshipAmount', 'recScholarshipEndDate', 'recAmount', 'recDay', 'recBankAccountId']);
        $this->recScholarshipType = 'estudo';
        $this->recScholarshipFrequency = 'mensal';
        $this->recDay = 1;
        $this->dispatch('modal-show-bolsa');
    }

    public function saveScholarship()
    {
        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recScholarshipAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        $data = [
            'description' => $this->recDescription,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'source' => 'bolsa',
            'frequency' => $this->recScholarshipFrequency,
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'scholarship_type' => $this->recScholarshipType,
                'scholarship_entity' => $this->recScholarshipEntity,
                'scholarship_end_date' => $this->recScholarshipEndDate ?: null,
            ],
        ];

        if ($this->editingFixedId) {
            RecurringIncome::where('id', $this->editingFixedId)
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->update($data);
            $this->dispatch('toast', text: 'Bolsa atualizada! 🎓');
        } else {
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Nova bolsa registada! 🎓');
        }

        $this->editingFixedId = null;
        $this->dispatch('modal-close-bolsa');
        $this->reset(['recDescription', 'recScholarshipEntity', 'recScholarshipAmount', 'recScholarshipEndDate', 'recAmount', 'recDay', 'recBankAccountId']);
    }

    // ══════════════════════════════════════════════════════════════
    // ✨ OUTRA FONTE
    // ══════════════════════════════════════════════════════════════
    public function openOtherModal()
    {
        $this->editingFixedId = null;
        $this->reset(['recDescription', 'recOtherSourceDetail', 'recOtherAmount', 'recAmount', 'recDay', 'recBankAccountId']);
        $this->recOtherFrequency = 'mensal';
        $this->recDay = 1;
        $this->dispatch('modal-show-outro');
    }

    public function saveOther()
    {
        $this->validate([
            'recOtherSourceDetail' => 'required|string|max:255',
            'recOtherAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        $data = [
            'description' => $this->recOtherSourceDetail,
            'amount' => $this->recAmount,
            'day_of_month' => $this->recDay,
            'source' => 'outro',
            'frequency' => $this->recOtherFrequency,
            'is_active' => true,
            'bank_account_id' => $this->recBankAccountId ?: null,
            'metadata' => [
                'other_source_detail' => $this->recOtherSourceDetail,
            ],
        ];

        if ($this->editingFixedId) {
            RecurringIncome::where('id', $this->editingFixedId)
                ->where('workspace_id', auth()->user()->current_workspace_id)
                ->update($data);
            $this->dispatch('toast', text: 'Rendimento atualizado! ✨');
        } else {
            auth()->user()->currentWorkspace->recurringIncomes()->create(array_merge($data, [
                'user_id' => auth()->id(),
            ]));
            $this->dispatch('toast', text: 'Novo rendimento registado! ✨');
        }

        $this->editingFixedId = null;
        $this->dispatch('modal-close-outro');
        $this->reset(['recDescription', 'recOtherSourceDetail', 'recOtherAmount', 'recAmount', 'recDay']);
    }

    protected function recalculateEmploymentSalary(): void
    {
        if ((float) $this->recSalaryGross <= 0) {
            $this->reset([
                'calculatedIRS',
                'calculatedIRSBeforeJovem',
                'calculatedIRSJovemSavings',
                'calculatedIRSJovemRate',
                'calculatedIRSJovemExemptIncome',
                'calculatedSS',
                'calculatedSA',
            ]);

            return;
        }

        $result = $this->calculateEmploymentPayroll();

        $this->calculatedSS = $result['social_security'];
        $this->calculatedIRS = $result['irs'];
        $this->calculatedIRSBeforeJovem = $result['irs_before_jovem'];
        $this->calculatedIRSJovemSavings = $result['irs_jovem_estimated_savings'];
        $this->calculatedIRSJovemRate = $result['irs_jovem_rate'];
        $this->calculatedIRSJovemExemptIncome = $result['irs_jovem_exempt_income'];
        $this->calculatedSA = $result['meal_total'];
        $this->recAmount = $result['net'];
    }

    private function recalculateBonusFromNet(): bool
    {
        $this->resetValidation('recBonusNet');
        $this->recBonusGross = '';
        $this->recBonusIrsAmount = 0;
        $this->recBonusSocialSecurityAmount = 0;

        if (! is_numeric($this->recBonusNet) || (float) $this->recBonusNet < 0
            || (float) $this->recBonusNet > 99999999.99
            || round((float) $this->recBonusNet, 2) != (float) $this->recBonusNet) {
            $this->addError('recBonusNet', 'Indica um valor líquido válido, com até duas casas decimais.');

            return false;
        }
        foreach ([$this->recBonusIrsPercentage, $this->recBonusSocialSecurityPercentage] as $rate) {
            if ($rate < 0 || $rate > 100 || round($rate, 4) != $rate) {
                $this->addError('recBonusNet', 'Indica taxas entre 0 e 100%, com até quatro casas decimais.');

                return false;
            }
        }
        $net = (int) round((float) $this->recBonusNet * 100);
        $irsRate = $this->recBonusDeductIrs ? (int) round($this->recBonusIrsPercentage * 10000) : 0;
        $socialRate = $this->recBonusDeductSocialSecurity ? (int) round($this->recBonusSocialSecurityPercentage * 10000) : 0;
        $remaining = 1000000 - $irsRate - $socialRate;
        if ($net > 0 && $remaining <= 0) {
            $this->addError('recBonusNet', 'Para calcular um líquido positivo, a soma dos descontos selecionados tem de ser inferior a 100%.');

            return false;
        }
        if ($net === 0) {
            $this->recBonusGross = 0;
            $this->recalculateBonusAmounts();

            return true;
        }

        $calculate = fn (int $gross): int => $gross
            - intdiv($gross * $irsRate + 500000, 1000000)
            - intdiv($gross * $socialRate + 500000, 1000000);
        $low = 0;
        $high = 9999999999;
        if ($calculate($high) < $net) {
            $minimum = max(0, intdiv(max(0, $net - 1) * 1000000, $remaining));
            while ($high > $minimum && $calculate($high) !== $net) {
                $high--;
            }
            if ($calculate($high) !== $net) {
                $this->addError('recBonusNet', 'O bruto calculado ultrapassa o limite permitido de 99 999 999,99 €.');

                return false;
            }
        }
        // Cada cêntimo de bruto aumenta o líquido, no máximo, em um cêntimo, mesmo com arredondamentos.
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($calculate($middle) < $net) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        if ($calculate($low) !== $net) {
            $this->addError('recBonusNet', 'Não foi possível calcular o bruto para este líquido e estas taxas.');

            return false;
        }
        $estimate = min(9999999999, intdiv($net * 1000000 + intdiv($remaining, 2), $remaining));
        $distance = abs($low - $estimate);
        for ($offset = 0; $offset <= $distance; $offset++) {
            foreach ([$estimate - $offset, $estimate + $offset] as $candidate) {
                if ($candidate >= 0 && $candidate <= 9999999999 && $calculate($candidate) === $net) {
                    $low = $candidate;
                    break 2;
                }
            }
        }
        $this->recBonusGross = $low / 100;
        $this->recBonusIrsAmount = intdiv($low * $irsRate + 500000, 1000000) / 100;
        $this->recBonusSocialSecurityAmount = intdiv($low * $socialRate + 500000, 1000000) / 100;
        $this->recBonusNet = $net / 100;

        return true;
    }

    private function recalculateBonusAmounts(): void
    {
        $gross = max(0, (float) $this->recBonusGross);
        $this->recBonusIrsAmount = $this->recBonusDeductIrs
            ? round($gross * max(0, min(100, $this->recBonusIrsPercentage)) / 100, 2)
            : 0;
        $this->recBonusSocialSecurityAmount = $this->recBonusDeductSocialSecurity
            ? round($gross * max(0, min(100, $this->recBonusSocialSecurityPercentage)) / 100, 2)
            : 0;
        $this->recBonusNet = round(max(0, $gross - $this->recBonusIrsAmount - $this->recBonusSocialSecurityAmount), 2);
    }

    private function calculateEmploymentPayroll(float $additionalGross = 0, ?float $duodecimos = null): array
    {
        $result = app(PortugueseNetPayCalculator::class)->calculate(
            gross: (float) $this->recSalaryGross
                + ($duodecimos ?? $this->salaryPaymentDuodecimos())
                + (float) $this->recOtherComplements
                + (float) $this->recProductivityBonus
                + (float) $this->recOvertime
                + (float) $this->recOtherIncome
                + $additionalGross,
            civilStatus: $this->recCivilStatus,
            dependents: (int) $this->recDependents,
            mealPerDay: (float) $this->recMealAllowance,
            workingDays: (int) $this->recWorkingDays,
            mealPayment: $this->recMealDestination === 'meal_card' ? 'cartao' : 'numerario',
            irsJovem: $this->recIrsJovem,
            irsJovemYear: $this->recIrsJovemYear,
        );

        if ($this->recWithholdingStatus === 'exempt') {
            $result['irs'] = 0.0;
            $result['effective_irs_rate'] = 0.0;
            $result['net'] = round($result['gross'] - $result['social_security'] + $result['meal_total'], 2);
        }

        return $result;
    }

    #[Computed]
    public function salaryPaymentDuodecimos(): float
    {
        $month = now()->startOfMonth();
        $paymentDate = $month->day(max(1, min($month->daysInMonth, (int) $this->recDay)));

        if ($this->recDuodecimosStartDate !== '' && $paymentDate->toDateString() < $this->recDuodecimosStartDate) {
            return 0;
        }

        return $this->configuredMonthlyDuodecimos();
    }

    #[Computed]
    public function configuredMonthlyDuodecimos(): float
    {
        if (! $this->recAllowancesInDuodecimos) {
            return 0;
        }

        $percentage = max(0, min(100, $this->recDuodecimosPercentage));

        $allowancesGross = ($this->recHolidayAllowanceSameAsSalary
            ? (float) $this->recSalaryGross
            : (float) $this->recHolidayAllowanceGross)
            + ($this->recChristmasAllowanceSameAsSalary
                ? (float) $this->recSalaryGross
                : (float) $this->recChristmasAllowanceGross);

        return round(($allowancesGross * $percentage / 100) / 12, 2);
    }

    private function annualPaymentDateInput(mixed $monthDay): string
    {
        if (! is_string($monthDay)
            || ! preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $monthDay)) {
            return '';
        }

        [$month, $day] = array_map('intval', explode('-', $monthDay));
        $referenceMonth = Carbon::create(2000, $month, 1);
        if ($day > $referenceMonth->daysInMonth) {
            return '';
        }

        return sprintf('%02d/%02d', $day, $month);
    }

    private function isValidAnnualPaymentDate(mixed $dayMonth): bool
    {
        if (! is_string($dayMonth)
            || ! preg_match('/^(0[1-9]|[12][0-9]|3[01])\/(0[1-9]|1[0-2])$/', $dayMonth)) {
            return false;
        }

        [$day, $month] = array_map('intval', explode('/', $dayMonth));

        return checkdate($month, $day, 2000);
    }

    private function annualPaymentMonthDay(string $dayMonth): string
    {
        [$day, $month] = array_map('intval', explode('/', $dayMonth));

        return sprintf('%02d-%02d', $month, $day);
    }

    public function updateFixed()
    {
        if (auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Ação negada.');

            return;
        }

        $this->validate([
            'recDescription' => 'required|string|max:255',
            'recAmount' => 'required|numeric|min:0.01',
            'recDay' => 'required|integer|between:1,31',
        ]);

        RecurringIncome::where('id', $this->editingFixedId)
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->update([
                'description' => $this->recDescription,
                'amount' => $this->recAmount,
                'day_of_month' => $this->recDay,
                'source' => $this->recSource,
                'frequency' => $this->recFrequency,
                'tax_estimate' => $this->recTaxEstimate ?: null,
                'notes' => $this->recNotes ?: null,
                'bank_account_id' => $this->recBankAccountId ?: null,
            ]);

        $this->editingFixedId = null;
        $this->reset(['recWorkspaceId', 'recDescription', 'recAmount', 'recDay', 'recTaxEstimate', 'recNotes', 'recBankAccountId']);
        $this->recSource = 'emprego';
        $this->recFrequency = 'mensal';
        $this->dispatch('modal-close-salario');
        $this->dispatch('toast', text: 'Salário atualizado!');
    }

    public function deleteFixed($id)
    {
        if (! auth()->user()->isOwner()) {
            $this->dispatch('toast', variant: 'error', text: 'Apenas o administrador pode apagar rendimentos.');

            return;
        }
        $fixed = RecurringIncome::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->whereKey($id)->firstOrFail();
        abort_if($fixed->source === 'emprego' && (int) $fixed->user_id !== (int) auth()->id(), 404);

        $documentPaths = $this->salaryDocumentsQuery($fixed)->pluck('file_path');
        DB::transaction(function () use ($fixed): void {
            $mealCardIncomeId = $fixed->metadata['meal_card_income_id'] ?? null;
            $mealCardReference = $mealCardIncomeId
                ? RecurringIncome::where('workspace_id', $fixed->workspace_id)
                    ->where('user_id', $fixed->user_id)
                    ->whereKey($mealCardIncomeId)->value('created_at')
                : null;
            $mealCardReference = $mealCardReference
                ? Carbon::parse($mealCardReference)->toDateString()
                : $fixed->created_at?->toDateString();

            SalaryPayment::where('workspace_id', $fixed->workspace_id)
                ->where('user_id', $fixed->user_id)
                ->where('recurring_income_id', $fixed->id)
                ->where('status', 'paid')
                ->lockForUpdate()
                ->get()
                ->each(function (SalaryPayment $payment) use ($fixed, $mealCardReference): void {
                    $payment->setRelation('recurringIncome', $fixed);
                    $isMealCard = $payment->isReceivedOnMealCard();
                    $payment->contract_description = $fixed->description;
                    $payment->meal_card_reference_date = $isMealCard ? $mealCardReference : null;
                    $payment->meal_allowance_destination = $isMealCard ? 'meal_card' : 'bank';
                    $payment->save();
                });
            SalaryPayment::where('workspace_id', $fixed->workspace_id)
                ->where('user_id', $fixed->user_id)
                ->where('recurring_income_id', $fixed->id)
                ->where('status', '!=', 'paid')
                ->delete();
            \App\Models\IncomeSimulation::where('workspace_id', $fixed->workspace_id)
                ->where('user_id', $fixed->user_id)
                ->where('recurring_income_id', $fixed->id)
                ->delete();
            if ($mealCardIncomeId) {
                RecurringIncome::where('workspace_id', $fixed->workspace_id)
                    ->where('user_id', $fixed->user_id)
                    ->whereKey($mealCardIncomeId)
                    ->delete();
            }
            $fixed->delete();
        });
        $documentDeletionFailed = false;
        foreach ($documentPaths as $path) {
            if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                \Illuminate\Support\Facades\Log::error('Não foi possível eliminar um documento do contrato.', ['path' => $path]);
                $documentDeletionFailed = true;
            }
        }
        if ($documentDeletionFailed) {
            $this->dispatch('toast', variant: 'error', text: 'Contrato removido, mas não foi possível eliminar um documento associado.');

            return;
        }
        $this->dispatch('toast', text: 'Registo removido.');
    }

    public function deleteExtra($id)
    {
        if (! auth()->user()->isOwner()) {
            $this->dispatch('toast', variant: 'error', text: 'Não tens permissão para apagar este registo.');

            return;
        }
        $income = Income::where('workspace_id', auth()->user()->current_workspace_id)
            ->when(auth()->user()->currentWorkspace?->type === 'personal', fn ($q) => $q->where('user_id', auth()->id()))
            ->whereKey($id)
            ->firstOrFail();
        if (in_array($income->salary_income_type, ['holiday_allowance', 'christmas_allowance'], true)) {
            $this->dispatch('toast', variant: 'error', text: 'Altera as datas dos subsídios no contrato salarial.');

            return;
        }
        $income->delete();
        $this->dispatch('toast', text: 'Receita removida.');
    }

    private function salaryDetailsContract(int $id): RecurringIncome
    {
        $user = auth()->user();

        return RecurringIncome::where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->where('source', 'emprego')
            ->whereNull('metadata->income_type')
            ->findOrFail($id);
    }

    private function salaryPaymentsQuery(RecurringIncome $salary)
    {
        $user = auth()->user();

        return SalaryPayment::with(['bankAccount', 'mealAllowanceBankAccount'])
            ->where('recurring_income_id', $salary->id)
            ->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id);
    }

    private function salaryDocumentsQuery(RecurringIncome $salary)
    {
        $user = auth()->user();

        return SalaryDocument::where('recurring_income_id', $salary->id)
            ->where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id);
    }

    private function projectedEmploymentDeposits(RecurringIncome $salary): float
    {
        $month = now()->startOfMonth();
        $firstPayday = $salary->paymentDateInMonth($month);
        $configuredAmount = (float) $salary->amount;
        $startingAmount = $salary->amountOnPaymentDate($firstPayday);

        if ($startingAmount === $configuredAmount) {
            return $configuredAmount * 12;
        }

        $total = 0;
        for ($offset = 0; $offset < 12; $offset++) {
            $payday = $salary->paymentDateInMonth($month->copy()->addMonths($offset));
            $total += $salary->duodecimosOn($payday) > 0 ? $configuredAmount : $startingAmount;
        }

        return $total;
    }

    public function associateExtraWithSalary(int $incomeId, $salaryId): void
    {
        $user = auth()->user();
        $income = Income::where('workspace_id', $user->current_workspace_id)
            ->where('user_id', $user->id)
            ->whereNull('salary_recurring_income_id')
            ->findOrFail($incomeId);

        $salary = null;
        if (filled($salaryId)) {
            $salary = RecurringIncome::where('workspace_id', $user->current_workspace_id)
                ->where('user_id', $user->id)
                ->where('source', 'emprego')
                ->whereNull('metadata->income_type')
                ->findOrFail((int) $salaryId);
        }

        $income->salary_recurring_income_id = $salary?->id;
        $income->save();
        $this->dispatch('toast', text: $salary ? 'Entrada associada ao contrato.' : 'Associação ao contrato removida.');
    }

    public function exportIncomeStatement(string $period = 'previous_month')
    {
        $user = auth()->user();
        $workspace = $user?->currentWorkspace;
        abort_unless($user && $workspace && (int) $workspace->id === (int) $user->current_workspace_id, 403);

        $isBusiness = in_array($workspace->type, ['business', 'company'], true);
        if ($isBusiness) {
            app(\App\Services\BusinessAccessService::class)->assert('export_reports', $user, $workspace);
        }

        if ($period === 'previous_month') {
            $start = Carbon::now()->subMonthNoOverflow()->startOfMonth();
            $periodLabel = 'Último mês — '.$start->translatedFormat('F Y');
        } elseif ($period === 'previous_year') {
            $start = Carbon::now()->subYear()->startOfYear();
            $periodLabel = 'Último ano — '.$start->year;
        } elseif ($period === 'specific_month') {
            $this->validate([
                'statementExportMonth' => 'required|integer|between:1,12',
                'statementExportYear' => 'required|integer|between:2000,'.now()->year,
            ]);

            $start = Carbon::create((int) $this->statementExportYear, (int) $this->statementExportMonth, 1)->startOfMonth();
            $periodLabel = ucfirst($start->translatedFormat('F Y'));
        } elseif ($period === 'specific_year') {
            $this->validate([
                'statementExportYear' => 'required|integer|between:2000,'.now()->year,
            ]);

            $start = Carbon::create((int) $this->statementExportYear, 1, 1)->startOfYear();
            $periodLabel = 'Ano específico — '.$start->year;
        } else {
            abort(422, 'Período de exportação inválido.');
        }

        $end = in_array($period, ['previous_year', 'specific_year'], true)
            ? $start->copy()->endOfYear()
            : $start->copy()->endOfMonth();

        $scopeIncome = fn ($query) => $query
            ->where('workspace_id', $workspace->id)
            ->when(! $isBusiness, fn ($q) => $q->where('user_id', $user->id));

        $incomes = Income::with(['bankAccount', 'salaryContract'])
            ->where($scopeIncome)
            ->whereBetween('received_at', [$start->toDateString(), $end->toDateString()])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $salaryPayments = SalaryPayment::with(['recurringIncome', 'bankAccount'])
            ->where('workspace_id', $workspace->id)
            ->when(! $isBusiness, fn ($q) => $q->where('user_id', $user->id))
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
                    ->orWhere(function ($pending) use ($start, $end): void {
                        $pending->where('status', '!=', 'paid')
                            ->whereRaw(
                                '(payment_year * 100 + payment_month) between ? and ?',
                                [$start->year * 100 + $start->month, $end->year * 100 + $end->month],
                            );
                    });
            })
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        $recurringIncomes = RecurringIncome::with('bankAccount')
            ->where('workspace_id', $workspace->id)
            ->when(! $isBusiness, fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('source')
            ->orderBy('description')
            ->get();

        $currency = strtoupper((string) ($workspace->currency ?? 'EUR'));
        $normalIncomes = $incomes->filter(fn (Income $income) => ! (bool) $income->added_to_salary);
        $deferredIncomes = $incomes->filter(fn (Income $income) => (bool) $income->added_to_salary);

        $incomeReceivedTotal = (float) $normalIncomes->sum(
            fn (Income $income) => (float) ($income->amount_converted ?? $income->amount)
        );
        $deferredIncomeTotal = (float) $deferredIncomes->sum(
            fn (Income $income) => (float) ($income->amount_converted ?? $income->amount)
        );

        $salaryPaymentValue = fn (SalaryPayment $payment): float => round(
            (float) $payment->net_received
                + (($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card'
                    ? 0
                    : (float) $payment->meal_allowance),
            2
        );

        $paidSalaryPayments = $salaryPayments->filter(fn (SalaryPayment $payment) => $payment->status === 'paid');
        $pendingSalaryPayments = $salaryPayments->reject(fn (SalaryPayment $payment) => $payment->status === 'paid');
        $paidSalaryTotal = (float) $paidSalaryPayments->sum($salaryPaymentValue);
        $pendingSalaryTotal = (float) $pendingSalaryPayments->sum($salaryPaymentValue);

        $incomeBySource = $normalIncomes
            ->groupBy(fn (Income $income) => $income->source ?: 'outro')
            ->map(fn ($group) => (float) $group->sum(fn (Income $income) => (float) ($income->amount_converted ?? $income->amount)));

        $data = [
            'workspaceName' => $workspace->name,
            'userName' => $user->name,
            'periodLabel' => $periodLabel,
            'startDate' => $start->format('d/m/Y'),
            'endDate' => $end->format('d/m/Y'),
            'generatedAt' => now()->format('d/m/Y H:i'),
            'currency' => $currency,
            'incomes' => $incomes,
            'salaryPayments' => $salaryPayments,
            'recurringIncomes' => $recurringIncomes,
            'incomeReceivedTotal' => $incomeReceivedTotal,
            'deferredIncomeTotal' => $deferredIncomeTotal,
            'paidSalaryTotal' => $paidSalaryTotal,
            'pendingSalaryTotal' => $pendingSalaryTotal,
            'totalReceived' => round($incomeReceivedTotal + $paidSalaryTotal, 2),
            'incomeBySource' => $incomeBySource,
            'salaryPaymentValue' => $salaryPaymentValue,
        ];

        $fileName = 'Extrato_Receitas_'.$start->format('Ymd').'-'.$end->format('Ymd').'.pdf';
        $pdfContent = Pdf::loadView('pdf.income-statement', $data)
            ->setPaper('a4', 'landscape')
            ->setOptions(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->output();

        $token = \Illuminate\Support\Str::random(48);
        $filePath = 'income-statements/'.$user->id.'/'.$token.'.pdf';
        Storage::disk('local')->put($filePath, $pdfContent);
        session()->put('income_statement_downloads.'.$token, ['path' => $filePath, 'name' => $fileName]);

        $this->dispatch('income-statement-download', url: route('hub.incomes.statement.download', ['token' => $token]));
    }

    public function render()
    {
        $user = auth()->user();
        $workspaceId = $user->current_workspace_id;

        // --- BUSCAR APENAS EMPRESAS ONDE O UTILIZADOR É COLABORADOR (Exclui Admin e Pessoal) ---
        $collabBusinesses = $user->workspaces()
            ->where('type', '!=', 'personal')
            ->wherePivot('role', '!=', 'admin')
            ->get();

        $isPersonalWorkspace = $user->currentWorkspace?->type === 'personal';

        $fixedIncomes = RecurringIncome::with('bankAccount')
            ->where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->get();

        $allSalaryContracts = $fixedIncomes
            ->where('source', 'emprego')
            ->where('user_id', $user->id)
            ->reject(fn (RecurringIncome $income) => ($income->metadata['income_type'] ?? null) === 'meal_card_allowance');

        if ($this->dashboardMode) {
            return view('livewire.income-hub', [
                'salaryContractOptions' => $allSalaryContracts->filter(
                    fn (RecurringIncome $income) => ($income->metadata['income_type'] ?? null) === null
                ),
            ]);
        }

        $salaryContracts = $allSalaryContracts->values();
        foreach ($salaryContracts as $salaryContract) {
            $this->serviceFixedPrices[$salaryContract->id] ??= (float) ($salaryContract->metadata['service_unit_price'] ?? 0);
            $this->serviceQuickQuantities[$salaryContract->id] ??= 1;
        }
        $salaryContractIds = $allSalaryContracts->modelKeys();
        $salaryExtraIncomes = Income::with('bankAccount')
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)
            ->whereIn('salary_recurring_income_id', $salaryContractIds)
            ->latest('received_at')
            ->get();
        $unlinkedExtraIncomes = Income::where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)
            ->whereNull('salary_recurring_income_id')
            ->latest('received_at')
            ->get();

        $netPayCalculator = app(PortugueseNetPayCalculator::class);
        $currentMonth = now();
        $fixedIncomes->each(function (RecurringIncome $income) use ($netPayCalculator, $currentMonth): void {
            if ($income->source === 'emprego' && ($income->metadata['income_type'] ?? null) !== 'meal_card_allowance') {
                $income->setAttribute('estimated_salary_amount', $income->amountOnPaymentDate($income->paymentDateInMonth($currentMonth)));
                $income->setAttribute('annual_net_estimate', $this->estimateAnnualEmploymentNet($income, $netPayCalculator));
            }
        });

        $extraIncomes = Income::with('bankAccount')
            ->where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->whereMonth('received_at', now()->month)
            ->whereYear('received_at', now()->year)
            ->where(function ($query): void {
                $query->whereNull('added_to_salary')->orWhere('added_to_salary', false);
            })
            ->latest()
            ->get();

        // Movimentos efetivamente recebidos em contas bancárias (inclui contas
        // identificadas como MB WAY pelo nome). Não inclui previsões nem dinheiro físico.
        $bankReceivedIncomes = Income::with('bankAccount')
            ->where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->whereNotNull('bank_account_id')
            ->where(function ($query): void {
                $query->whereNull('added_to_salary')->orWhere('added_to_salary', false);
            })
            ->latest('received_at')
            ->get();

        $bankReceivedSalaryPayments = SalaryPayment::with(['recurringIncome', 'bankAccount'])
            ->where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->where('status', 'paid')
            ->whereNotNull('bank_account_id')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $bankTransactionsTotal = (float) $bankReceivedIncomes->sum(
            fn (Income $income) => (float) ($income->amount_converted ?? $income->amount)
        );
        $bankTransactionsTotal += (float) $bankReceivedSalaryPayments->sum(function (SalaryPayment $payment): float {
            $mainAmount = (float) $payment->bank_balance_amount > 0
                ? (float) $payment->bank_balance_amount
                : max(0, (float) $payment->net_received - (($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card' ? (float) $payment->meal_allowance : 0));

            return $mainAmount + (float) $payment->meal_allowance_bank_balance_amount;
        });
        $bankTransactionsTotal = round($bankTransactionsTotal, 2);

        $salaryIncomeHistoryContract = $this->salaryIncomeHistoryId
            ? $allSalaryContracts->firstWhere('id', $this->salaryIncomeHistoryId)
            : null;
        $salaryIncomeHistory = $salaryIncomeHistoryContract
            ? $salaryExtraIncomes
                ->where('salary_recurring_income_id', $salaryIncomeHistoryContract->id)
                ->filter(fn ($extra) => match ($this->salaryIncomeHistoryType) {
                    'prize' => $extra->salary_income_type === 'prize',
                    'allowances' => in_array($extra->salary_income_type, ['holiday_allowance', 'christmas_allowance'], true),
                    default => in_array($extra->salary_income_type ?? 'service', ['service'], true),
                })
                ->values()
            : collect();

        $salaryPaymentHistoryContract = $this->salaryPaymentHistoryContractId
            ? $this->salaryDetailsContract($this->salaryPaymentHistoryContractId)
            : null;
        $salaryPaymentHistoryPayments = $salaryPaymentHistoryContract
            ? $this->salaryPaymentsQuery($salaryPaymentHistoryContract)
                ->orderBy('payment_year')
                ->orderBy('payment_month')
                ->orderBy('id')
                ->get()
            : collect();
        if ($salaryPaymentHistoryContract) {
            $salaryPaymentHistoryPayments
                ->each(function (SalaryPayment $payment) use ($salaryPaymentHistoryContract): void {
                    $month = Carbon::create($payment->payment_year, $payment->payment_month, 1);
                    $payment->setAttribute('meal_working_days_breakdown', app(MealAllowanceWorkingDays::class)
                        ->breakdown($salaryPaymentHistoryContract, $month));
                });
        }
        $salaryPaymentHistoryAllowances = $salaryPaymentHistoryContract
            ? $salaryExtraIncomes
                ->where('salary_recurring_income_id', $salaryPaymentHistoryContract->id)
                ->whereIn('salary_income_type', ['holiday_allowance', 'christmas_allowance'])
                ->filter(fn (Income $income): bool => $income->received_at !== null && ! $income->added_to_salary)
                ->values()
            : collect();

        $salaryDetails = $this->salaryDetailsId ? $this->salaryDetailsContract($this->salaryDetailsId) : null;
        $salaryDetailsPayday = $salaryDetails?->paymentDateInMonth($currentMonth);
        $salaryDetailsDuodecimos = $salaryDetails ? $salaryDetails->duodecimosOn($salaryDetailsPayday) : 0;
        $salaryDetailsAmount = $salaryDetails ? $salaryDetails->amountOnPaymentDate($salaryDetailsPayday) : 0;
        $salaryDetailsPayroll = $salaryDetails
            ? $netPayCalculator->calculateEmployment($salaryDetails->metadata ?? [], $salaryDetailsDuodecimos)
            : [];
        $salaryPayments = $salaryDetails
            ? $this->salaryPaymentsQuery($salaryDetails)->orderBy('payment_year')->orderBy('payment_month')->orderBy('id')->get()
            : collect();
        $salaryDocuments = $salaryDetails
            ? $this->salaryDocumentsQuery($salaryDetails)->latest()->get()
            : collect();
        $projectedSalaryContracts = $allSalaryContracts
            ->filter(fn (RecurringIncome $income) => ($income->metadata['contract_status'] ?? ($income->is_active ? 'active' : 'suspended')) === 'active')
            ->values();
        $projectedSalaryContracts->each(function (RecurringIncome $income): void {
            $metadata = $income->metadata ?? [];
            $mealAllowance = (float) ($metadata['calculated_sa'] ?? 0);
            $income->setAttribute(
                'projected_salary_net',
                round(max(0, (float) $income->estimated_salary_amount - (empty($metadata['meal_card_income_id']) ? $mealAllowance : 0)), 2),
            );
        });
        $salaryActiveCount = $projectedSalaryContracts->count();
        $salaryMonthlyTotal = $projectedSalaryContracts->sum('estimated_salary_amount');
        $projectedContractIds = $projectedSalaryContracts->modelKeys();
        $previousMonth = now()->copy()->subMonthNoOverflow();
        $salaryAdditionsThisMonth = $salaryExtraIncomes
            ->whereIn('salary_recurring_income_id', $projectedContractIds)
            ->where('added_to_salary', true)
            ->filter(fn (Income $income) => $income->received_at?->month === $previousMonth->month && $income->received_at?->year === $previousMonth->year)
            ->sum(fn (Income $income) => (float) ($income->amount_converted ?? $income->amount));
        $projectedSalaryNetTotal = $projectedSalaryContracts->sum('projected_salary_net') + $salaryAdditionsThisMonth;
        $projectedSalaryAnnualTotal = round($projectedSalaryNetTotal * 12 + $projectedSalaryContracts->sum(
            fn (RecurringIncome $income): float => $this->projectedEmploymentDeposits($income) - (float) $income->estimated_salary_amount * 12,
        ), 2);
        $projectedMealCardContracts = $projectedSalaryContracts
            ->filter(function (RecurringIncome $income): bool {
                $metadata = $income->metadata ?? [];
                $destination = $metadata['meal_allowance_destination']
                    ?? (! empty($metadata['meal_card_income_id']) ? 'meal_card' : null);

                return $destination === 'meal_card' && (float) ($metadata['calculated_sa'] ?? 0) > 0;
            })
            ->values();
        $projectedMealAllowanceTotal = $projectedMealCardContracts
            ->sum(fn (RecurringIncome $income) => (float) ($income->metadata['calculated_sa'] ?? 0));
        $salaryAnnualTotal = $projectedSalaryContracts->sum(fn (RecurringIncome $income) => (float) ($income->annual_net_estimate ?? ((float) $income->amount * (int) ($income->metadata['annual_payments'] ?? 12))));

        // Total anual líquido de todos os rendimentos recorrentes ativos do workspace.
        // Os contratos de trabalho usam a estimativa de processamento salarial;
        // os restantes registos são anualizados pela periodicidade configurada.
        $allRecordsAnnualNetTotal = $fixedIncomes
            ->filter(function (RecurringIncome $income): bool {
                $metadata = $income->metadata ?? [];
                $status = $metadata['contract_status'] ?? ($income->is_active ? 'active' : 'suspended');

                return $status === 'active'
                    && ($metadata['income_type'] ?? null) !== 'meal_card_allowance';
            })
            ->sum(function (RecurringIncome $income): float {
                if ($income->source === 'emprego') {
                    return (float) ($income->annual_net_estimate ?? (
                        (float) $income->amount * (int) ($income->metadata['annual_payments'] ?? 12)
                    ));
                }

                $annualOccurrences = match ($income->frequency ?? 'mensal') {
                    'semanal' => 52,
                    'trimestral' => 4,
                    'semestral' => 2,
                    'anual' => 1,
                    'variavel' => 12,
                    default => 12,
                };

                return max(0, (float) $income->amount) * $annualOccurrences;
            });
        $allRecordsAnnualNetTotal = round($allRecordsAnnualNetTotal, 2);

        // Histórico detalhado apresentado nos cartões de salário e alimentação.
        $salaryHistoryPayments = SalaryPayment::with(['recurringIncome', 'bankAccount'])
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereIn('recurring_income_id', $salaryContractIds)
                ->orWhere(fn ($orphan) => $orphan->whereNull('recurring_income_id')->where('status', 'paid')))
            ->orderBy('payment_year')
            ->orderBy('payment_month')
            ->orderBy('paid_at')
            ->get();
        $projectedSalaryHistoryPayments = $salaryHistoryPayments
            ->where('status', 'paid')
            ->values();
        $receivedMealCardPayments = $salaryHistoryPayments
            ->filter(fn (SalaryPayment $payment): bool => $payment->isReceivedOnMealCard())
            ->values();
        $receivedMealAllowanceTotal = round((float) $receivedMealCardPayments->sum('meal_allowance'), 2);
        $receivedSalaryPayments = $bankReceivedSalaryPayments
            ->filter(fn (SalaryPayment $payment) => $payment->recurring_income_id === null
                || in_array((int) $payment->recurring_income_id, $salaryContractIds, true))
            ->values();
        $receivedAnnualAllowances = $salaryExtraIncomes->concat($unlinkedExtraIncomes)
            ->whereIn('salary_income_type', ['holiday_allowance', 'christmas_allowance'])
            ->filter(fn (Income $income): bool => $income->bank_account_id !== null
                && ! $income->added_to_salary
                && $income->received_at !== null
                && $income->received_at->toDateString() <= now()->toDateString())
            ->values();
        $receivedStatementSalaries = $salaryExtraIncomes->concat($unlinkedExtraIncomes)
            ->where('salary_income_type', 'statement_salary')
            ->filter(fn (Income $income): bool => $income->bank_account_id !== null
                && $income->received_at !== null && $income->received_at->toDateString() <= now()->toDateString())
            ->values();
        $receivedSalaryTotal = round((float) $receivedSalaryPayments->sum(function (SalaryPayment $payment): float {
            $mealCard = ($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card';
            $salaryAmount = (float) $payment->bank_balance_amount > 0
                ? (float) $payment->bank_balance_amount
                : max(0, (float) $payment->net_received - ($mealCard ? (float) $payment->meal_allowance : 0));

            return $salaryAmount + (float) $payment->meal_allowance_bank_balance_amount;
        }) + (float) $receivedAnnualAllowances->sum(fn (Income $income): float => (float) ($income->amount_converted ?? $income->amount))
            + (float) $receivedStatementSalaries->sum(fn (Income $income): float => (float) ($income->amount_converted ?? $income->amount)), 2);

        $projectedSalaryHistoryExtras = $salaryExtraIncomes
            ->where('salary_income_type', '!=', 'statement_salary')
            ->sortByDesc(fn (Income $income) => $income->received_at?->timestamp ?? 0)
            ->values();

        $totalMonthly = $fixedIncomes->sum(fn (RecurringIncome $income) => (float) ($income->estimated_salary_amount ?? $income->amount)) + $extraIncomes->sum(fn ($i) => (float) ($i->amount_converted ?? $i->amount));

        // Estatísticas
        $allIncomes = Income::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->get();

        // Salário fixo mensal (soma dos rendimentos recorrentes ativos)
        $monthlySalary = $fixedIncomes->where('is_active', true)
            ->sum(fn (RecurringIncome $income) => (float) ($income->estimated_salary_amount ?? $income->amount));

        $lastMonth = now()->startOfMonth()->subMonth();
        $lastMonthReceived = (float) Income::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->whereMonth('received_at', $lastMonth->month)
            ->whereYear('received_at', $lastMonth->year)
            ->sum(DB::raw('COALESCE(amount_converted, amount)'));
        $lastMonthReceived += (float) SalaryPayment::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->where('status', 'paid')
            ->whereMonth('paid_at', $lastMonth->month)
            ->whereYear('paid_at', $lastMonth->year)
            ->sum('net_received');

        $thisMonth = now();
        // Recebimentos do mês: salário líquido + subsídio de alimentação + serviços/prémios.
        // As receitas associadas a contratos são somadas separadamente para evitar duplicações.
        $thisMonthIncomeTotal = (float) Income::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->whereMonth('received_at', $thisMonth->month)
            ->whereYear('received_at', $thisMonth->year)
            ->whereNull('salary_recurring_income_id')
            ->sum(DB::raw('COALESCE(amount_converted, amount)'));

        $paidSalaryPayments = SalaryPayment::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->where('status', 'paid')
            ->whereMonth('paid_at', $thisMonth->month)
            ->whereYear('paid_at', $thisMonth->year)
            ->get(['recurring_income_id', 'net_received', 'meal_allowance', 'meal_allowance_destination']);

        $thisMonthPaidSalaryNet = (float) $paidSalaryPayments->sum(function (SalaryPayment $payment): float {
            // O subsídio já está incluído no líquido quando é pago em cartão.
            $mealCard = ($payment->meal_allowance_destination ?? 'meal_card') === 'meal_card';

            return (float) $payment->net_received + ($mealCard ? 0 : (float) $payment->meal_allowance);
        });
        $thisMonthPaidSalaryNet += (float) $salaryExtraIncomes
            ->where('salary_income_type', 'statement_salary')
            ->filter(fn (Income $income): bool => $income->received_at?->format('Y-m') === $thisMonth->format('Y-m')
                && $income->received_at->toDateString() <= now()->toDateString())
            ->sum(fn (Income $income): float => (float) ($income->amount_converted ?? $income->amount));

        // Só contar contratos sem pagamento registado quando o utilizador
        // confirmou explicitamente que já recebeu o salário neste mês.
        $currentReceivedMonth = $thisMonth->format('Y-m');
        $receivedSalaryContracts = $projectedSalaryContracts
            ->filter(fn (RecurringIncome $income) => ($income->metadata['received_month'] ?? null) === $currentReceivedMonth)
            ->reject(fn (RecurringIncome $income) => $paidSalaryPayments->contains('recurring_income_id', $income->id)
                || $receivedStatementSalaries->contains(fn (Income $salary) => (int) $salary->salary_recurring_income_id === (int) $income->id
                    && $salary->received_at?->format('Y-m') === $currentReceivedMonth));

        $thisMonthPendingSalaryNet = (float) $receivedSalaryContracts->sum(function (RecurringIncome $income): float {
            $metadata = $income->metadata ?? [];

            return (float) $income->estimated_salary_amount + (float) ($metadata['calculated_sa'] ?? 0);
        });

        $thisMonthSalaryExtras = (float) $salaryExtraIncomes
            ->filter(fn (Income $income) => $income->salary_income_type !== 'statement_salary'
                && $income->received_at?->month === $thisMonth->month
                && $income->received_at?->year === $thisMonth->year
                && ! (bool) $income->added_to_salary)
            ->sum(fn (Income $income) => (float) ($income->amount_converted ?? $income->amount));

        $thisMonthSalaryTotal = $thisMonthPaidSalaryNet + $thisMonthPendingSalaryNet;
        $thisMonthPaidSalaryTotal = $thisMonthPaidSalaryNet;
        $thisMonthPendingSalaryTotal = $thisMonthPendingSalaryNet;
        $thisMonthReceived = $thisMonthIncomeTotal + $thisMonthSalaryTotal + $thisMonthSalaryExtras;

        // Média mensal (últimos 6 meses) — inclui salário fixo
        $monthlyTotals = collect();

        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);

            $monthExtra = Income::where('workspace_id', $workspaceId)
                ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
                ->whereMonth('received_at', $date->month)
                ->whereYear('received_at', $date->year)
                ->sum(DB::raw('COALESCE(amount_converted, amount)'));

            $monthlyTotals->push([
                'label' => $date->translatedFormat('M'),
                'total' => $monthlySalary + $monthExtra,
            ]);
        }

        $avgMonthly = $monthlyTotals->avg('total');
        $bestMonth = $monthlyTotals->sortByDesc('total')->first();

        // Total anual
        $monthsElapsed = min(now()->month, 12);
        $totalYear = (float) Income::where('workspace_id', $workspaceId)
            ->when($isPersonalWorkspace, fn ($q) => $q->where('user_id', $user->id))
            ->whereYear('received_at', now()->year)
            ->sum(DB::raw('COALESCE(amount_converted, amount)')) + ($monthlySalary * $monthsElapsed);

        // Breakdown por fonte
        $bySource = $allIncomes->groupBy('source')->map(fn ($group) => $group->sum(fn ($i) => (float) ($i->amount_converted ?? $i->amount)));

        // Imposto estimado
        $taxEstimated = $extraIncomes->sum(function ($i) {
            return $i->tax_estimate > 0 ? ($i->amount * $i->tax_estimate / 100) : 0;
        });

        return view('livewire.income-hub', [
            'collabBusinesses' => $collabBusinesses, // <--- ENVIADO PARA O BLADE
            'fixedIncomes' => $fixedIncomes,
            'salaryContracts' => $salaryContracts,
            'salaryContractOptions' => $allSalaryContracts,
            'salaryDetails' => $salaryDetails,
            'salaryPaymentHistoryContract' => $salaryPaymentHistoryContract,
            'salaryPaymentHistoryPayments' => $salaryPaymentHistoryPayments,
            'salaryPaymentHistoryAllowances' => $salaryPaymentHistoryAllowances,
            'salaryDetailsPayroll' => $salaryDetailsPayroll,
            'salaryDetailsDuodecimos' => $salaryDetailsDuodecimos,
            'salaryDetailsAmount' => $salaryDetailsAmount,
            'salaryPayments' => $salaryPayments,
            'salaryDocuments' => $salaryDocuments,
            'salaryActiveCount' => $salaryActiveCount,
            'salaryMonthlyTotal' => $salaryMonthlyTotal,
            'salaryAnnualTotal' => $salaryAnnualTotal,
            'allRecordsAnnualNetTotal' => $allRecordsAnnualNetTotal,
            'projectedSalaryContracts' => $projectedSalaryContracts,
            'projectedMealCardContracts' => $projectedMealCardContracts,
            'projectedSalaryNetTotal' => $projectedSalaryNetTotal,
            'projectedSalaryAnnualTotal' => $projectedSalaryAnnualTotal,
            'projectedMealAllowanceTotal' => $projectedMealAllowanceTotal,
            'receivedMealCardPayments' => $receivedMealCardPayments,
            'receivedMealAllowanceTotal' => $receivedMealAllowanceTotal,
            'receivedSalaryPayments' => $receivedSalaryPayments,
            'receivedAnnualAllowances' => $receivedAnnualAllowances,
            'receivedStatementSalaries' => $receivedStatementSalaries,
            'receivedSalaryTotal' => $receivedSalaryTotal,
            'projectedSalaryHistoryPayments' => $projectedSalaryHistoryPayments,
            'projectedSalaryHistoryExtras' => $projectedSalaryHistoryExtras,
            'salaryExtraIncomes' => $salaryExtraIncomes,
            'unlinkedExtraIncomes' => $unlinkedExtraIncomes
                ->reject(fn (Income $income): bool => in_array($income->salary_income_type, ['holiday_allowance', 'christmas_allowance', 'statement_salary'], true))
                ->values(),
            'salaryIncomeHistoryContract' => $salaryIncomeHistoryContract,
            'salaryIncomeHistory' => $salaryIncomeHistory,
            'extraIncomes' => $extraIncomes,
            'bankReceivedIncomes' => $bankReceivedIncomes,
            'bankReceivedSalaryPayments' => $bankReceivedSalaryPayments,
            'bankTransactionsTotal' => $bankTransactionsTotal,
            'totalMonthly' => $totalMonthly,
            'avgMonthly' => $avgMonthly,
            'lastMonth' => $lastMonth,
            'lastMonthReceived' => $lastMonthReceived,
            'thisMonthReceived' => $thisMonthReceived,
            'thisMonthIncomeTotal' => $thisMonthIncomeTotal,
            'thisMonthPaidSalaryTotal' => $thisMonthPaidSalaryTotal,
            'thisMonthPendingSalaryTotal' => $thisMonthPendingSalaryTotal,
            'thisMonthSalaryExtras' => $thisMonthSalaryExtras,
            'bestMonth' => $bestMonth,
            'totalYear' => $totalYear,
            'monthlyTotals' => $monthlyTotals,
            'bySource' => $bySource,
            'taxEstimated' => $taxEstimated,
            'currencyOptions' => CurrencyService::getSymbols(),
            'workspaceCurrency' => strtoupper((string) ($user->currentWorkspace?->currency ?? 'EUR')),
            'isOwner' => $user->isOwner(),
            'canManage' => ! $user->isViewer(),
        ]);
    }

    private function estimateAnnualEmploymentNet(RecurringIncome $income, PortugueseNetPayCalculator $calculator): float
    {
        $metadata = $income->metadata ?? [];
        $mealAllowance = (float) ($metadata['calculated_sa'] ?? 0);
        $hasSeparateMealCard = ! empty($metadata['meal_card_income_id']);

        $annualNet = $this->projectedEmploymentDeposits($income);
        $annualNet += $hasSeparateMealCard ? $mealAllowance * 11 : -$mealAllowance;

        $bonus = $metadata['bonus'] ?? [];
        if (($bonus['type'] ?? null) === 'annual') {
            $annualNet += (float) ($bonus['net'] ?? 0);
        } elseif (($bonus['type'] ?? null) === 'one_off' && ! empty($bonus['received_at'])) {
            $bonusDate = \Illuminate\Support\Carbon::parse($bonus['received_at']);
            if ($bonusDate->betweenIncluded(now()->startOfDay(), now()->addYear()->endOfDay())) {
                $annualNet += (float) ($bonus['net'] ?? 0);
            }
        }

        $duodecimosPercentage = (int) ($metadata['duodecimos_percentage'] ?? (($metadata['allowances_in_duodecimos'] ?? false) ? 100 : 0));
        if ((int) ($metadata['annual_payments'] ?? 14) === 14 && $duodecimosPercentage < 100) {
            $salaryGross = (float) ($metadata['salary_gross'] ?? 0);
            $holidayGross = ($metadata['holiday_allowance_same_as_salary'] ?? true)
                ? $salaryGross
                : (float) ($metadata['holiday_allowance_gross'] ?? 0);
            $christmasGross = ($metadata['christmas_allowance_same_as_salary'] ?? true)
                ? $salaryGross
                : (float) ($metadata['christmas_allowance_gross'] ?? 0);
            $irsJovem = (bool) ($metadata['irs_jovem'] ?? false);
            $irsJovemYear = (int) ($metadata['irs_jovem_year'] ?? 1);

            foreach ([$holidayGross, $christmasGross] as $allowanceGross) {
                $remainingAllowanceGross = $allowanceGross * (100 - $duodecimosPercentage) / 100;
                if ($remainingAllowanceGross > 0) {
                    $allowancePayroll = $calculator->calculate(
                        gross: $remainingAllowanceGross,
                        civilStatus: (string) ($metadata['civil_status'] ?? 'solteiro'),
                        dependents: (int) ($metadata['dependents'] ?? 0),
                        irsJovem: $irsJovem,
                        irsJovemYear: $irsJovemYear,
                    );
                    $annualNet += ($metadata['withholding_status'] ?? 'normal') === 'exempt'
                        ? max(0, $allowancePayroll['gross'] - $allowancePayroll['social_security'])
                        : $allowancePayroll['net'];
                }
            }
        }

        return round(max(0, $annualNet), 2);
    }
}