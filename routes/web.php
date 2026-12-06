<?php

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Api\OfflineExpenseController;
use App\Http\Controllers\Api\WhatsappWebhookController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FitnessPhotoController;
use App\Http\Controllers\MiFitnessImportController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SalaryDocumentPreviewController;
use App\Http\Controllers\SmartwatchController;
use App\Http\Controllers\StoreCheckoutStripeController;
use App\Http\Controllers\StoreDownloadController;
use App\Http\Controllers\StravaController;
use App\Http\Controllers\WorkspaceContextController;
use App\Livewire\ActivityFeed;
use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\AiMonitor;
use App\Livewire\Admin\AnalyticsHub;
use App\Livewire\Admin\CommunicationManager;
use App\Livewire\Admin\GamificationHub;
use App\Livewire\Admin\GlobalLogs;
use App\Livewire\Admin\PlanManager;
use App\Livewire\Admin\ProductivityHub;
use App\Livewire\Admin\RemindersMonitor;
use App\Livewire\Admin\SiteSettings;
use App\Livewire\Admin\StoreHub;
use App\Livewire\Admin\SubscriptionHub as AdminSubscriptionHub;
use App\Livewire\Admin\SupportManager;
use App\Livewire\Admin\UserManagement;
use App\Livewire\AiInsights;
use App\Livewire\AnomalyHub;
use App\Livewire\BancoHub;
use App\Livewire\Business\AbsenceHub;
use App\Livewire\Business\AtInvoiceHub;
use App\Livewire\Business\BankAccountHub;
use App\Livewire\Business\BusinessAiHub;
use App\Livewire\Business\BusinessDashboard;
use App\Livewire\Business\BusinessGateway;
use App\Livewire\Business\BusinessMessenger;
use App\Livewire\Business\BusinessOnboarding;
use App\Livewire\Business\BusinessPnlHub;
use App\Livewire\Business\BusinessSettings;
use App\Livewire\Business\CashFlowHub;
use App\Livewire\Business\ClientHub;
use App\Livewire\Business\ClientLogin;
use App\Livewire\Business\CollaboratorDashboard;
use App\Livewire\Business\CollaboratorExpenseHub;
use App\Livewire\Business\CompanyCalendar;
use App\Livewire\Business\CompanyExpenses;
use App\Livewire\Business\DocumentVault;
use App\Livewire\Business\ExpenseApprovalHub;
use App\Livewire\Business\InventoryHub;
use App\Livewire\Business\InvoicingHub;
use App\Livewire\Business\MyCompanyProfile;
use App\Livewire\Business\ProjectCostsHub;
use App\Livewire\Business\ProjectHub;
use App\Livewire\Business\ProposalHub;
use App\Livewire\Business\RecruitmentHub;
use App\Livewire\Business\SupplierHub;
use App\Livewire\Business\TaskHub;
use App\Livewire\Business\TaskTimeline;
use App\Livewire\Business\TaxHub;
use App\Livewire\Business\TeamHub;
use App\Livewire\Categories;
use App\Livewire\CategoryFields;
use App\Livewire\CategoryHub;
use App\Livewire\ClientPortal;
use App\Livewire\Dashboard;
use App\Livewire\BankTransactionsHub;
use App\Livewire\ExpenseForecastHub;
use App\Livewire\Expenses;
use App\Livewire\FamilyRanking;
use App\Livewire\FamilyScenarioHub;
use App\Livewire\FitnessHub;
use App\Livewire\GoalsHub;
use App\Livewire\Hub\RemindersHub;
use App\Livewire\IncomeHub;
use App\Livewire\Incomes;
use App\Livewire\InflationHub;
use App\Livewire\InvestmentsHub;
use App\Livewire\LockInHub;
use App\Livewire\ManageExpense;
use App\Livewire\ManageFamily;
use App\Livewire\NetWorthHub;
use App\Livewire\NewsHub;
use App\Livewire\PersonalCalendar;
use App\Livewire\Public\BankDashboard;
use App\Livewire\Public\BankPortal;
use App\Livewire\Public\CareersHub;
use App\Livewire\Public\ContactPage;
use App\Livewire\Public\SupplierDashboard;
use App\Livewire\Public\SupplierPortal;
use App\Livewire\RetirementSimulator;
use App\Livewire\Social\SocialHub;
use App\Livewire\Social\SocialProfile;
use App\Livewire\SplitHub;
use App\Livewire\StatementImportHub;
use App\Livewire\Store\Checkout;
use App\Livewire\Store\HubStore;
use App\Livewire\Store\ProductCompare;
use App\Livewire\Store\ProductShow;
use App\Livewire\Store\ShoppingCart;
use App\Livewire\Store\UserInventory;
use App\Livewire\Store\WishlistHub;
use App\Livewire\SubscriptionHub;
use App\Livewire\SubscriptionPlans;
use App\Livewire\SupportHub;
use App\Livewire\WrappedReport;
use App\Livewire\YearlyReport;
use App\Mail\VerifyAccountMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

// Alguns browsers/proxies continuam a pedir /favicon.ico diretamente.
// Servimos o mesmo favicon oficial do saco de moedas, em SVG.
Route::get('/favicon.ico', function () {
    return response()->file(public_path('favicon.svg'), [
        'Content-Type' => 'image/svg+xml',
        'Cache-Control' => 'public, max-age=31536000, immutable',
    ]);
})->name('favicon');

// ══════════════════════════════════════════════════════════════════
// 1. ÁREAS EXTERNAS E PÚBLICAS (Acessíveis por Visitantes)
// ══════════════════════════════════════════════════════════════════

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();

        return response()->json(['status' => 'ok'], 200, ['Cache-Control' => 'no-store']);
    } catch (Throwable $e) {
        Log::error('Health check failed', ['exception' => get_class($e)]);

        return response()->json(['status' => 'degraded'], 503, ['Cache-Control' => 'no-store']);
    }
})->middleware('throttle:public')->name('health.status');

Route::get('/robots.txt', function () {
    return response(implode("\n", [
        'User-agent: *',
        'Allow: /',
        'Disallow: /dashboard',
        'Disallow: /empresa',
        'Disallow: /admin',
        'Disallow: /profile',
        'Disallow: /expenses',
        'Disallow: /despesas-pessoais',
        'Disallow: /receitas',
        'Disallow: /receitas-todas',
        'Disallow: /categorias',
        'Disallow: /banco',
        'Disallow: /calendario',
        'Disallow: /lembretes',
        'Disallow: /investimentos',
        'Disallow: /patrimonio',
        'Disallow: /assinaturas',
        'Disallow: /social',
        'Disallow: /loja',
        'Disallow: /api',
        'Sitemap: '.url('/sitemap.xml'),
    ]), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('seo.robots');

Route::get('/sitemap.xml', function () {
    $urls = [
        ['loc' => url('/'), 'changefreq' => 'weekly', 'priority' => '1.0'],
        ['loc' => url('/termos'), 'changefreq' => 'yearly', 'priority' => '0.3'],
        ['loc' => url('/privacidade'), 'changefreq' => 'yearly', 'priority' => '0.3'],
        ['loc' => url('/cookies'), 'changefreq' => 'yearly', 'priority' => '0.2'],
        ['loc' => url('/acessibilidade'), 'changefreq' => 'yearly', 'priority' => '0.2'],
        ['loc' => url('/contacto'), 'changefreq' => 'monthly', 'priority' => '0.6'],
        ['loc' => url('/carreiras'), 'changefreq' => 'monthly', 'priority' => '0.6'],
    ];

    return response()->view('seo.sitemap', compact('urls'))
        ->header('Content-Type', 'application/xml; charset=UTF-8');
})->name('seo.sitemap');

Route::view('/llms.txt', 'seo.llms')->name('seo.llms');

Route::get('/', function (Request $request) {
    $isMobileDevice = preg_match('/Android|iPhone|iPad|iPod|Mobile|Windows Phone|webOS/i', $request->userAgent() ?? '') === 1;

    if ($isMobileDevice && $request->user()) {
        $request->session()->put('mobile_access_mode', 'mobile');

        return redirect()->route('mobile.home');
    }

    return redirect()->route($isMobileDevice ? 'app.launch' : 'public.home');
})->name('home');

Route::view('/inicio', 'welcome')->name('public.home');

Route::get('/abrir-app', function (Request $request) {
    if ($request->user()) {
        $request->session()->put('mobile_access_mode', 'mobile');

        return redirect()->route('mobile.home');
    }

    return view('auth.app-launch');
})->name('app.launch');

Route::post('/abrir-app', function (Request $request) {
    $validated = $request->validate(['mode' => ['required', 'in:mobile,full']]);

    if ($validated['mode'] === 'full') {
        $request->session()->forget(['pending_mobile_login', 'pending_app_launch', 'mobile_access_mode']);

        return redirect()->route('public.home');
    }

    if ($request->user()) {
        $request->session()->put('mobile_access_mode', 'mobile');

        return redirect()->route('mobile.home');
    }

    $request->session()->put('pending_mobile_login', true);

    return redirect()->route('login');
})->middleware('throttle:20,1')->name('app.launch.choose');
Route::view('/termos', 'pages.legal.terms')->name('legal.terms');
Route::view('/privacidade', 'pages.legal.privacy')->name('legal.privacy');
Route::view('/cookies', 'pages.legal.cookies')->name('legal.cookies');
Route::view('/acessibilidade', 'pages.legal.accessibility')->name('legal.accessibility');
Route::get('/contacto', ContactPage::class)->middleware('throttle:public')->name('public.contact');

Route::prefix('portal')->group(function () {
    Route::get('/fornecedor', SupplierPortal::class)->name('supplier.portal');
    Route::get('/banco', BankPortal::class)->name('bank.portal');
    Route::get('/fornecedor/dashboard', SupplierDashboard::class)->name('supplier.dashboard');
    Route::get('/banco/dashboard', BankDashboard::class)->name('bank.dashboard');
    Route::get('/login', ClientLogin::class)->name('client.login');
    Route::get('/cliente/portal', ClientPortal::class)->name('client.portal');
});

Route::get('/carreiras', CareersHub::class)->name('careers.apply');

Route::get('/api/whatsapp/webhook', [WhatsappWebhookController::class, 'verify']);
Route::post('/api/whatsapp/webhook', [WhatsappWebhookController::class, 'handle'])->middleware('throttle:api');

// ══════════════════════════════════════════════════════════════════
// 2. SISTEMA DE VERIFICAÇÃO E LOGOUT
// ══════════════════════════════════════════════════════════════════

Route::middleware('auth')->group(function () {
    Route::get('/verificar-conta', function () {
        if (Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-email');
    })->name('verificar.conta');

    Route::get('/verify-email', function () {
        if (Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-email');
    })->name('verification.notice');

    Route::post('/verificar-codigo', function (Request $request) {
        $request->validate(['code' => 'required|digits:6']);
        $user = Auth::user();

        if ($user->verification_code_expires_at && now()->greaterThan($user->verification_code_expires_at)) {
            $user->forceFill([
                'verification_code_hash' => null,
                'verification_code_expires_at' => null,
                'verification_code_attempts' => 0,
            ])->save();

            return back()->withErrors(['code' => 'O código expirou. Solicita um novo código.']);
        }

        if (($user->verification_code_attempts ?? 0) >= 5) {
            return back()->withErrors(['code' => 'Limite de tentativas atingido. Solicita um novo código.']);
        }

        $valid = $user->verification_code_hash
            && hash_equals($user->verification_code_hash, hash('sha256', (string) $request->code));

        if ($valid) {
            $user->markEmailAsVerified();
            $user->forceFill([
                'verification_code_hash' => null,
                'verification_code_expires_at' => null,
                'verification_code_attempts' => 0,
            ])->save();

            return redirect()->route('dashboard')->with('ok', 'Conta ativada!');
        }

        $user->increment('verification_code_attempts');

        return back()->withErrors(['code' => 'Código incorreto.']);
    })->middleware('throttle:10,1')->name('verification.verify-code');

    Route::post('/logout', function (Request $request) {
        $endpoint = $request->session()->get('daily_push_endpoint');
        if (is_string($endpoint)) {
            $request->user()->pushSubscriptions()->where('endpoint', $endpoint)
                ->update(['daily_balance_enabled' => false]);
        }
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    })->name('logout');
});

// ══════════════════════════════════════════════════════════════════
// 3. GRUPO PROTEGIDO (ÁREA LOGADA - ACESSO BÁSICO / FREE)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/escolher-acesso', function (Request $request) {
        abort_unless(preg_match('/Android|iPhone|iPad|iPod|Mobile|Windows Phone|webOS/i', $request->userAgent() ?? '') === 1, 404);

        return view('auth.device-access');
    })->name('device.access');

    Route::post('/preferencia-dispositivo', function (Request $request) {
        $validated = $request->validate([
            'mode' => ['required', 'in:mobile,full'],
        ]);

        $request->session()->put('mobile_access_mode', $validated['mode']);

        if ($validated['mode'] === 'mobile') {
            return redirect()->route('mobile.home');
        }

        $user = $request->user();

        return redirect()->route(($user->isAdminRole() || $user->is_admin) ? 'admin.dashboard' : 'dashboard');
    })->middleware('throttle:10,1')->name('device.mode');

    Route::get('/salary-documents/{salaryDocument}/preview', SalaryDocumentPreviewController::class)
        ->whereNumber('salaryDocument')
        ->name('salary-documents.preview');
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/mobile', function () {
        return view('mobile');
    })->name('mobile.home');
    Route::view('/mobile/calendario', 'mobile-calendar')->name('mobile.calendar');
    Route::view('/mobile/novidades', 'mobile-updates')->name('mobile.updates');
    Route::get('/noticias', NewsHub::class)->name('hub.news');
    Route::get('/atividades', ActivityFeed::class)->name('activity-log');
    Route::get('/planos', SubscriptionPlans::class)->name('hub.pricing');
    Route::get('/suporte', SupportHub::class)->name('support.hub');
    Route::view('/profile', 'profile')->name('profile.edit');
    Route::get('/ranking', FamilyRanking::class)->name('hub.ranking');

    Route::get('/receitas', IncomeHub::class)->name('hub.incomes');
    Route::get('/rendimentos-fixos/{recurringIncome}', \App\Livewire\RecurringIncomeDetails::class)->whereNumber('recurringIncome')->name('hub.incomes.fixed.show');
    Route::get('/calculadora-rendimentos/{recurringIncome?}', \App\Livewire\IncomeReturnsCalculator::class)
        ->whereNumber('recurringIncome')
        ->name('income-simulations.index');
    Route::get('/calculadora-rendimentos/simulacao/{simulation}/pdf', \App\Http\Controllers\IncomeSimulationPdfController::class)
        ->whereNumber('simulation')
        ->name('income-simulations.pdf');
    Route::get('/receitas/extrato/download/{token}', function (string $token) {
        $download = session()->pull('income_statement_downloads.'.$token);
        abort_unless(is_array($download) && isset($download['path'], $download['name']), 404);
        $path = $download['path'];
        abort_unless(is_string($path) && preg_match('#^income-statements/[0-9]+/[A-Za-z0-9]+\.pdf$#', $path), 404);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return response()->download(
            \Illuminate\Support\Facades\Storage::disk('local')->path($path),
            $download['name'],
            ['Content-Type' => 'application/pdf']
        )->deleteFileAfterSend(true);
    })->name('hub.incomes.statement.download');
    Route::get('/dividas', BankTransactionsHub::class)->name('hub.debts');
    Route::get('/objetivos', GoalsHub::class)->name('hub.goals');
    Route::get('/wrapped', WrappedReport::class)->name('hub.wrapped');
    Route::get('/banco', BancoHub::class)->name('hub.banco');
    Route::get('/calendario', PersonalCalendar::class)->name('hub.calendar');
    Route::get('/lembretes', RemindersHub::class)->name('hub.reminders');

    Route::get('/expenses/pending-scan/preview', function () {
        $user = auth()->user();
        $key = 'pending_expense_scan_preview:'.$user->current_workspace_id.':'.$user->id;
        $path = session()->get($key);

        abort_unless(
            is_string($path)
                && str_starts_with($path, 'expenses/pending-scans/')
                && \Illuminate\Support\Facades\Storage::disk('public')->exists($path),
            404
        );

        return \Illuminate\Support\Facades\Storage::disk('public')->response(
            $path,
            null,
            ['Cache-Control' => 'private, no-store']
        );
    })->name('expenses.pending-scan.preview');

    Route::get('/movimentos', \App\Livewire\MovementsHub::class)->name('movements.index');
    Route::get('/expenses', Expenses::class)->name('expenses');
    Route::get('/despesas-pessoais', Expenses::class)->name('expenses.index');
    Route::get('/expenses/create', ManageExpense::class)->name('expenses.create');
    Route::get('/expenses/{expense}/edit', ManageExpense::class)->name('expenses.edit');
    Route::get('/expenses/{id}/modal', \App\Livewire\ExpenseForm::class)->whereNumber('id')->name('expenses.edit-modal');
    Route::get('/receitas-todas', Incomes::class)->name('incomes.index');

    Route::get('/categorias', Categories::class)->name('categories');
    Route::get('/categories/{category}/campos', CategoryFields::class)->name('categories.fields');
    Route::get('/hub/{slug}', CategoryHub::class)->where('slug', '[a-z0-9\-]+')->name('hub.category');

    Route::get('/familia/gestao', ManageFamily::class)->name('hub.family.manage');
    Route::get('/importar-extrato', StatementImportHub::class)->name('hub.import');

    // Trocas de contexto são POST: não podem alterar sessão através de GET.
    Route::post('/trocar-espaco/{id}', [WorkspaceContextController::class, 'switch'])->name('workspace.switch');
    Route::post('/sair-empresa', [WorkspaceContextController::class, 'exitBusiness'])->name('hub.business.exit');

    Route::get('/loja', HubStore::class)->name('hub.store');
    Route::get('/loja/carrinho', ShoppingCart::class)->name('store.cart');
    Route::get('/loja/checkout', Checkout::class)->name('store.checkout');
    Route::get('/loja/checkout/stripe/sucesso/{pending}', [StoreCheckoutStripeController::class, 'success'])->name('store.checkout.stripe.success');
    Route::get('/loja/checkout/stripe/cancelado/{pending}', [StoreCheckoutStripeController::class, 'cancel'])->name('store.checkout.stripe.cancel');
    Route::get('/loja/produto/{product}', ProductShow::class)->name('store.product.show');
    Route::get('/loja/favoritos', WishlistHub::class)->name('store.wishlist');
    Route::get('/loja/comparar', ProductCompare::class)->name('store.compare');

    Route::get('/social', SocialHub::class)->name('social.hub');
    Route::get('/social/u/{username}', SocialProfile::class)->name('social.profile');

    Route::get('/reforma', RetirementSimulator::class)->name('hub.retirement');
    Route::get('/inflacao', InflationHub::class)->name('hub.inflation');
    Route::get('/anomalias', AnomalyHub::class)->name('hub.anomalies');
    Route::get('/previsao-despesas', ExpenseForecastHub::class)->name('hub.expense-forecast');
    Route::get('/assinaturas', SubscriptionHub::class)->name('hub.subscriptions');
    Route::get('/dividir', SplitHub::class)->name('hub.split');
    Route::get('/investimentos', InvestmentsHub::class)->name('hub.investments');
    Route::get('/patrimonio', NetWorthHub::class)->name('hub.networth');
});

// ══════════════════════════════════════════════════════════════════
// 4. MÓDULO PREMIUM (REQUER PLANO PLUS OU SUPERIOR)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'plan:premium'])->group(function () {
    Route::get('/ai', AiInsights::class)->name('ai');
    Route::get('/ia-pilot', AiInsights::class)->name('insights');
    Route::get('/lock-in', LockInHub::class)->name('hub.lockin');
    Route::get('/fitness', FitnessHub::class)->name('hub.fitness');
    Route::get('/fitness/activity/{id}/photo', [FitnessPhotoController::class, 'show'])->middleware('throttle:public')->name('fitness.activity.photo');
    Route::get('/inventario', UserInventory::class)->name('hub.inventory');
    Route::get('/familia/simulacao', FamilyScenarioHub::class)->name('hub.family.scenario');
    Route::get('/relatorios', YearlyReport::class)->name('hub.reports');
    Route::get('/fitness/strava/connect', [StravaController::class, 'connect'])->name('strava.connect');
    Route::get('/fitness/strava/callback', [StravaController::class, 'callback'])->name('strava.callback');
    Route::post('/fitness/strava/disconnect', [StravaController::class, 'disconnect'])->name('strava.disconnect');
});

// ══════════════════════════════════════════════════════════════════
// 5. MÓDULO EMPRESARIAL (REQUER PLANO BUSINESS / DIAMOND)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'plan:business'])->group(function () {
    Route::get('/empresa/acesso', BusinessGateway::class)->name('hub.business.gateway');
    Route::get('/empresa/onboarding', BusinessOnboarding::class)->name('hub.business.onboarding');

    Route::prefix('empresa')->group(function () {
        Route::get('/dashboard', function () {
            $user = auth()->user();
            if (session()->has('viewing_as_collaborator_id')) {
                return app()->make(CollaboratorDashboard::class)();
            }
            if (! ($user->isOwner() || $user->isAdminRole())) {
                return app()->make(CollaboratorDashboard::class)();
            }

            return app()->make(BusinessDashboard::class)();
        })->name('hub.business.dashboard');

        Route::get('/analise-custos', ProjectCostsHub::class)->name('hub.business.costs');
        Route::get('/ia-estrategista', BusinessAiHub::class)->name('hub.business.ai');
        Route::get('/arquivo', DocumentVault::class)->name('hub.business.vault');
        Route::get('/despesas', CompanyExpenses::class)->name('company-expenses');
        Route::get('/faturacao', InvoicingHub::class)->name('hub.business.invoices');
        Route::get('/propostas', ProposalHub::class)->name('hub.business.proposals');
        Route::get('/clientes', ClientHub::class)->name('hub.business.clients');
        Route::get('/projetos', ProjectHub::class)->name('hub.business.projects');
        Route::get('/stock', InventoryHub::class)->name('hub.business.inventory');
        Route::get('/fornecedores', SupplierHub::class)->name('hub.business.suppliers');
        Route::get('/contas', BankAccountHub::class)->name('hub.business.accounts');
        Route::get('/fluxo-caixa', CashFlowHub::class)->name('hub.business.cashflow');
        Route::get('/resultados', BusinessPnlHub::class)->name('hub.business.pnl');
        Route::get('/impostos', TaxHub::class)->name('hub.business.taxes');
        Route::get('/e-fatura', AtInvoiceHub::class)->name('hub.business.at-invoices');

        Route::get('/equipa', TeamHub::class)->name('hub.business.team');
        Route::get('/tarefas', TaskHub::class)->name('hub.business.tasks');
        Route::get('/timeline', TaskTimeline::class)->name('hub.business.timeline');
        Route::get('/messenger', BusinessMessenger::class)->name('hub.business.messenger');
        Route::get('/calendario-empresa', CompanyCalendar::class)->name('hub.business.calendar');
        Route::get('/ferias', AbsenceHub::class)->name('hub.business.absences');
        Route::get('/recrutamento', RecruitmentHub::class)->name('hub.business.recruitment');

        Route::get('/meu-perfil', MyCompanyProfile::class)->name('hub.business.my-profile');
        Route::get('/minhas-despesas', CollaboratorExpenseHub::class)->name('hub.business.my-expenses');
        Route::get('/aprovacoes', ExpenseApprovalHub::class)->name('hub.business.expense-approvals');

        Route::get('/suporte-empresa', SupportHub::class)->name('hub.business.support');
        Route::get('/perfil', BusinessSettings::class)->name('hub.business.settings');
    });

    Route::post('/trocar-contexto/{id}', [WorkspaceContextController::class, 'switchFast'])->name('workspace.switch.fast');
});

Route::delete('/empresa/sair-modo-colaborador', [ImpersonationController::class, 'stop'])
    ->middleware('auth')
    ->name('hub.business.leave-impersonation');

Route::post('/empresa/sair-vista-colaborador', function () {
    session()->forget('viewing_as_collaborator_id');

    return redirect()->route('hub.business.dashboard');
})->middleware(['auth', 'verified'])->name('hub.business.stop-viewing-collaborator');

// ══════════════════════════════════════════════════════════════════
// 6. ÁREA DE ADMINISTRAÇÃO (APENAS EQUIPA INTERNA)
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', AdminDashboard::class)->name('admin.dashboard')->middleware('admin.only');
    Route::get('/planos-config', PlanManager::class)->name('admin.plans')->middleware('admin.only');
    Route::get('/estatisticas', AnalyticsHub::class)->name('admin.stats')->middleware('admin.only');
    Route::get('/ai-monitor', AiMonitor::class)->name('admin.ai')->middleware('admin.only');
    Route::get('/produtividade', ProductivityHub::class)->name('admin.productivity')->middleware('admin.only');
    Route::get('/lembretes', RemindersMonitor::class)->name('admin.reminders')->middleware('admin.only');
    Route::get('/utilizadores', UserManagement::class)->name('admin.users')->middleware('admin.only');
    Route::get('/faturacao', AdminSubscriptionHub::class)->name('admin.billing')->middleware('admin.only');
    Route::get('/suporte-global', SupportManager::class)->name('admin.support')->middleware('admin.only');
    Route::get('/comunicacao', CommunicationManager::class)->name('admin.communication')->middleware('admin.only');
    Route::get('/gamificacao', GamificationHub::class)->name('admin.gamification')->middleware('admin.only');
    Route::get('/loja', StoreHub::class)->name('admin.store')->middleware('admin.only');
    Route::get('/logs', GlobalLogs::class)->name('admin.logs')->middleware('admin.only');
    Route::get('/configuracoes', SiteSettings::class)->name('admin.settings')->middleware('admin.only');
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])->name('admin.impersonate')->middleware('admin.only');
});

Route::delete('/stop-impersonating', [ImpersonationController::class, 'stop'])
    ->middleware('auth')
    ->name('admin.stop-impersonating');

// ══════════════════════════════════════════════════════════════════
// 7. EXPORTAÇÕES E APIS EXTERNAS
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/export/dashboard-pdf', [ExportController::class, 'dashboardPdf'])->name('export.dashboard.pdf');
    Route::get('/export/movimentos-pdf', [ExportController::class, 'movementsPdf'])->name('export.movements.pdf');
    Route::get('/export/expenses', [ExportController::class, 'expensesPdf'])->name('export.expenses');
    Route::get('/export/empresa', [ExportController::class, 'businessExport'])->name('export.business');
    Route::get('/loja/download/{purchase}/request', [StoreDownloadController::class, 'requestToken'])->middleware('throttle:30,1')->name('store.download.request');
    Route::get('/loja/download/{purchase}', [StoreDownloadController::class, 'download'])->middleware('throttle:30,1')->name('store.download');
    Route::post('/api/smartwatch-info', [SmartwatchController::class, 'info'])->middleware('throttle:ai');
    Route::post('/api/mifitness/import', [MiFitnessImportController::class, 'import'])->middleware('throttle:api')->name('mifitness.import');
    Route::post('/api/offline/expenses/sync', [OfflineExpenseController::class, 'sync'])->middleware('throttle:api')->name('api.offline.sync');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'update'])->middleware('throttle:api')->name('push-subscriptions.store');
    Route::post('/push-subscriptions/daily-status', [PushSubscriptionController::class, 'dailyStatus'])->middleware('throttle:api')->name('push-subscriptions.daily-status');
    Route::post('/push-subscriptions/disable-daily', [PushSubscriptionController::class, 'disableDaily'])->middleware('throttle:api')->name('push-subscriptions.disable-daily');
    Route::post('/push-subscriptions/send-daily', [PushSubscriptionController::class, 'sendDaily'])->middleware('throttle:6,1')->name('push-subscriptions.send-daily');
});

// ══════════════════════════════════════════════════════════════════
// 8. SERVIÇOS DE E-MAIL E CONFIGURAÇÕES FINAIS
// ══════════════════════════════════════════════════════════════════
Route::post('/email/verification-notification', function (Request $request) {
    $user = $request->user();
    $newCode = (string) random_int(100000, 999999);
    $user->forceFill([
        'verification_code' => null,
        'verification_code_hash' => hash('sha256', $newCode),
        'verification_code_expires_at' => now()->addMinutes(10),
        'verification_code_attempts' => 0,
    ])->save();
    try {
        Mail::to($user->email)->send(new VerifyAccountMail($newCode));

        return back()->with('status', 'verification-link-sent');
    } catch (Exception $e) {
        report($e);
        $user->update([
            'verification_code_hash' => null,
            'verification_code_expires_at' => null,
            'verification_code_attempts' => 0,
        ]);

        return back()->withErrors(['code' => 'Erro de conexão ao servidor de e-mail.']);
    }
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
