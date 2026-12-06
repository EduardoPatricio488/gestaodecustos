<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\DebtHub;
use App\Livewire\CategoryHub;
use App\Livewire\ExpenseForm;
use App\Livewire\Expenses;
use App\Livewire\GoalsHub;
use App\Livewire\IncomeHub;
use App\Livewire\InvestmentsHub;
use App\Livewire\MobileQuickActions;
use App\Livewire\MobileAccountSummary;
use App\Livewire\MobileRecentRecords;
use App\Livewire\MobileShortcutSettings;
use App\Livewire\BankTransactionsHub;
use App\Livewire\BancoHub;
use App\Livewire\PersonalCalendar;
use App\Livewire\SubscriptionHub;
use App\Livewire\Hub\RemindersHub;
use App\Models\Category;
use App\Models\BankAccount;
use App\Models\BankTransfer;
use App\Models\CalendarVacation;
use App\Models\DailyMealAllowance;
use App\Models\Debt;
use App\Models\Expense;
use App\Models\FitnessActivity;
use App\Models\Goal;
use App\Models\Income;
use App\Models\Investment;
use App\Models\InvestmentIncome;
use App\Models\RecurringIncome;
use App\Models\Reminder;
use App\Models\SalaryPayment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Investments\AforroNetSeriesEUpdater;
use App\Services\SalaryPaymentAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardQuickCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_column_checks_are_reused_only_within_each_request(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        $category = $this->createCategory($user, $workspace, 'Teste');
        Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Despesa', 'amount' => 15, 'spent_at' => today(),
        ]);
        $otherUser = User::factory()->create(['current_workspace_id' => $workspace->id]);
        DB::table('expenses')->insert([
            'user_id' => $otherUser->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Outra despesa', 'amount' => 20, 'spent_at' => today(),
        ]);
        Route::get('/test-workspace-column-cache', fn () => response()->json([
            'counts' => [Expense::count(), Expense::count()],
            'total' => (int) Expense::sum('amount'),
        ]));

        $columnChecks = 0;
        DB::listen(function ($query) use (&$columnChecks) {
            if (str_contains($query->sql, 'pragma_table_xinfo') && str_contains($query->sql, 'expenses')) {
                $columnChecks++;
            }
        });

        $this->get('/test-workspace-column-cache')->assertOk()->assertExactJson(['counts' => [1, 1], 'total' => 15]);
        $this->assertSame(1, $columnChecks);
        $this->actingAs($otherUser)->get('/test-workspace-column-cache')->assertOk()->assertExactJson(['counts' => [1, 1], 'total' => 20]);
        $this->assertSame(2, $columnChecks);
    }

    public function test_dashboard_loads_only_the_requested_quick_create_form(): void
    {
        $this->signInWithWorkspace();

        $dashboard = Livewire::test(Dashboard::class)
            ->assertSet('quickCreateLoaded', [])
            ->assertDontSeeHtml('wire:init="loadQuickCreate"')
            ->assertDontSee('wire:name="expenses"', false)
            ->assertDontSee('wire:name="income-hub"', false)
            ->call('loadQuickCreate', 'expense')
            ->assertDispatched('open-expense-category-picker')
            ->assertSeeLivewire('expenses')
            ->assertSeeLivewire('expense-form')
            ->assertDontSee('wire:name="income-hub"', false)
            ->assertDontSee('wire:name="subscription-hub"', false);

        $dashboard->call('loadQuickCreate', 'income')
            ->assertDispatched('dashboard-income-create')
            ->assertSeeLivewire('income-hub')
            ->assertDontSee('wire:name="subscription-hub"', false)
            ->call('loadQuickCreate', 'subscription')
            ->assertDispatched('dashboard-subscription-create')
            ->assertSeeLivewire('subscription-hub')
            ->call('loadQuickCreate', 'invalid')->assertNotFound();
    }

    public function test_dashboard_loads_news_after_initial_render(): void
    {
        [, $workspace] = $this->signInWithWorkspace(false);
        $published = now()->toRfc2822String();
        Http::fake(['news.google.com/*' => Http::response(
            "<rss><channel><item><title>Notícia de teste</title><link>https://example.test/news</link><pubDate>{$published}</pubDate></item></channel></rss>"
        )]);

        $dashboard = Livewire::test(Dashboard::class)
            ->assertSee('A obter notícias recentes')
            ->assertDontSee('Notícia de teste');
        Http::assertNothingSent();

        $dashboard->call('loadNews');
        Http::assertSentCount(2);
        $this->assertNotEmpty(Cache::get("dashboard:news-24h:{$workspace->id}"));
        $dashboard->assertSee('Notícia de teste');
    }

    public function test_account_overview_aggregates_preserve_counts_and_totals(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Teste');
        Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Despesa', 'amount' => 15, 'spent_at' => today(),
        ]);
        Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Receita', 'amount' => 40, 'currency' => 'EUR',
            'received_at' => today(), 'type' => 'Extra', 'source' => 'outro', 'frequency' => 'pontual',
        ]);
        Goal::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Objetivo', 'target_amount' => 500, 'current_amount' => 100,
        ]);
        foreach ([['owe', 20, false], ['owed', 30, false], ['owe', 90, true]] as [$type, $amount, $paid]) {
            Debt::create([
                'user_id' => $user->id, 'workspace_id' => $workspace->id,
                'person_name' => 'Pessoa', 'type' => $type, 'amount' => $amount, 'is_paid' => $paid,
            ]);
        }
        foreach ([false, true] as $completed) {
            Reminder::create([
                'user_id' => $user->id, 'workspace_id' => $workspace->id, 'title' => 'Lembrete',
                'remind_at' => now()->addDay(), 'priority' => 'medium', 'frequency' => 'once',
                'category' => 'personal', 'is_completed' => $completed,
            ]);
        }

        Livewire::test(Dashboard::class)->assertViewHas('accountOverview', function ($overview) {
            return $overview['income_count'] === 1 && $overview['income_total'] === 40.0
                && $overview['expense_count'] === 1 && $overview['expense_total'] === 15.0
                && $overview['goal_count'] === 1 && $overview['goal_target'] === 500.0 && $overview['goal_saved'] === 100.0
                && $overview['debt_count'] === 2 && $overview['debt_pay'] === 20.0 && $overview['debt_receive'] === 30.0
                && $overview['reminder_open'] === 1 && $overview['reminder_done'] === 1
                && $overview['activity_count'] === 0 && $overview['activity_km'] === 0.0;
        });
    }

    public function test_dashboard_sidebar_counts_remain_correct_when_loaded_together(): void
    {
        Http::fake();
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Teste');
        Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Despesa', 'amount' => 15, 'spent_at' => today(),
        ]);
        Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Receita', 'amount' => 40, 'currency' => 'EUR',
            'received_at' => today(), 'type' => 'Extra', 'source' => 'outro', 'frequency' => 'pontual',
        ]);
        BankAccount::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Conta', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
        ]);

        $this->get(route('dashboard'))->assertOk();
        $counts = Cache::get("layout:sidebar-counts:v8:{$user->id}:{$workspace->id}::");
        $this->assertSame(1, $counts['expenses']);
        $this->assertSame(2, $counts['movements']);
        $this->assertSame(1, $counts['bank_accounts']);
        $this->assertSame(1, $counts['members']);
        $this->assertSame($counts['members'], $counts['ranking']);
    }

    public function test_dashboard_checks_notifications_after_rendering(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Teste');
        Subscription::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'name' => 'Assinatura teste',
            'amount' => 10,
            'billing_day' => now()->day,
            'cycle' => 'monthly',
            'is_active' => true,
        ]);

        Livewire::test(Dashboard::class);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id' => $user->id,
            'title' => 'Pagamento Hoje: Assinatura teste',
        ]);

        app(DeferredCallbackCollection::class)->invoke();
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $user->id,
            'title' => 'Pagamento Hoje: Assinatura teste',
        ]);
    }

    public function test_dashboard_quick_create_opens_subscription_modal_without_navigation(): void
    {
        $this->signInWithWorkspace();

        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true])
            ->dispatch('dashboard-subscription-create')
            ->assertSet('showExtraModal', true);
    }

    public function test_subscription_modal_lists_only_the_current_users_bank_accounts_and_hides_investment_accounts(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $otherUser = User::factory()->create();

        BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta à ordem',
            'bank_name' => 'Banco de teste',
            'type' => 'corrente',
            'balance' => 500,
            'currency' => 'EUR',
            'include_in_total' => true,
        ]);

        foreach (['XTB', 'AforroNet'] as $investmentAccountName) {
            BankAccount::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'name' => $investmentAccountName,
                'type' => 'investimentos',
                'balance' => 0,
                'currency' => 'EUR',
                'include_in_total' => false,
            ]);
        }

        BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $otherUser->id,
            'name' => 'Conta de outro utilizador',
            'bank_name' => 'Outro banco',
            'type' => 'corrente',
            'balance' => 250,
            'currency' => 'EUR',
            'include_in_total' => true,
        ]);

        Livewire::test(SubscriptionHub::class)
            ->call('openExtraModal')
            ->assertSee('Conta à ordem')
            ->assertDontSee('XTB')
            ->assertDontSee('AforroNet')
            ->assertDontSee('Conta de outro utilizador');
    }

    public function test_subscription_renewal_date_is_calculated_from_start_date_and_billing_cycle(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        $this->signInWithWorkspace();

        $subscription = Livewire::test(SubscriptionHub::class)
            ->set('started_at', '2026-10-01')
            ->set('billing_cycle', 'monthly')
            ->assertSet('renewal_date', '2026-12-01')
            ->set('billing_cycle', 'quarterly')
            ->assertSet('renewal_date', '2027-01-01')
            ->set('billing_cycle', 'semiannual')
            ->assertSet('renewal_date', '2027-04-01')
            ->set('billing_cycle', 'annual')
            ->assertSet('renewal_date', '2027-10-01')
            ->set('started_at', '2026-11-20')
            ->assertSet('renewal_date', '2027-11-20');

        $this->assertSame('2027-11-20', $subscription->get('renewal_date'));
    }

    public function test_calendar_scheduled_record_modal_offers_the_existing_create_flows(): void
    {
        $this->signInWithWorkspace();

        Livewire::test(PersonalCalendar::class)
            ->assertSee('Nova Despesa')
            ->assertSee('Nova Receita extra')
            ->assertSee('Novo Bónus')
            ->assertSee('Nova Assinatura')
            ->assertSee('Transferência bancária')
            ->assertSee('Novo lembrete')
            ->assertSee('calendar-expense-create')
            ->assertSee('calendar-bonus-create')
            ->assertSee('calendar-bank-transfer-create')
            ->assertSee('calendar-reminder-create')
            ->assertDontSee("window.location.href='/expenses/create");
    }

    public function test_calendar_create_flows_use_the_selected_date(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $date = '2026-11-13';
        $category = $this->createCategory($user, $workspace, 'Alimentação');
        $salary = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Contrato de trabalho',
            'amount' => 1500,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1500],
        ]);

        Livewire::test(Expenses::class, ['dashboardMode' => true])
            ->dispatch('calendar-expense-create', date: $date)
            ->assertSet('calendarCreateDate', $date)
            ->assertDispatched('open-expense-category-picker')
            ->call('selectCategory', $category->id)
            ->assertDispatched('dashboard-expense-category-selected', categoryId: $category->id, date: $date);

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->dispatch('dashboard-expense-category-selected', categoryId: $category->id, date: $date)
            ->assertSet('spent_at', $date)
            ->assertSet('modalOpen', true);

        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->dispatch('dashboard-income-create', date: $date)
            ->assertSet('received_at', $date)
            ->assertSet('manualAllowanceDate', $date)
            ->assertSet('showExtraModal', true);

        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true])
            ->dispatch('dashboard-subscription-create', date: $date)
            ->assertSet('started_at', $date)
            ->assertSet('billing_day', 13)
            ->assertSet('showExtraModal', true);

        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->dispatch('calendar-bonus-create', date: $date)
            ->assertSet('showCalendarBonusContractPicker', true)
            ->assertSee('Escolher contrato para o prémio')
            ->call('openCalendarBonusForContract', $salary->id)
            ->assertSet('showSalaryBonusModal', true)
            ->assertSet('recBonusDate', $date)
            ->assertSee('Prémio do contrato');

        Livewire::test(BankTransactionsHub::class, ['dashboardMode' => true])
            ->dispatch('calendar-bank-transfer-create', date: $date)
            ->assertSet('showEditModal', true)
            ->assertSet('editDate', $date);

        Livewire::test(RemindersHub::class, ['dashboardMode' => true])
            ->dispatch('calendar-reminder-create', date: $date)
            ->assertSet('openModal', true)
            ->assertSet('remind_at', $date.'T09:00');
    }

    public function test_dashboard_quick_create_saves_subscription_and_offers_its_page(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Streaming');
        $account = BankAccount::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'name' => 'Conta de teste',
            'type' => 'corrente',
            'balance' => 500,
            'currency' => 'EUR',
        ]);

        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true])
            ->dispatch('open-mobile-subscription-create')
            ->assertSet('showExtraModal', true)
            ->set('bank_account_id', $account->id)
            ->set('name', 'Video Teste')
            ->set('amount', '9.99')
            ->set('category_id', $category->id)
            ->set('billing_day', 12)
            ->set('billing_cycle', 'monthly')
            ->call('save')
            ->assertSet('showExtraModal', false)
            ->assertDispatched('modal-close-subscription')
            ->assertDispatched('toast')
            ->assertDispatched('dashboard-quick-create-saved');

        $subscription = Subscription::where('workspace_id', $workspace->id)->firstOrFail();
        $this->assertSame('Video Teste', $subscription->name);
        $this->assertSame($category->id, $subscription->category_id);
        Livewire::test(MobileRecentRecords::class)
            ->assertSee('Video Teste')
            ->assertSee("recent-record-subscription-{$subscription->id}");
    }

    public function test_mobile_shortcut_opens_and_saves_a_subscription_without_navigation(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Streaming');
        $account = BankAccount::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Conta móvel', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
        ]);

        Livewire::test(MobileQuickActions::class)
            ->call('loadAction', 'subscription')
            ->assertSet('loaded.subscription', true)
            ->assertDispatched('open-mobile-subscription-create');

        $hub = Livewire::test(SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('open-mobile-subscription-create')
            ->assertSet('showExtraModal', true)
            ->assertDispatched('modal-show-subscription')
            ->set('name', 'Assinatura móvel')
            ->set('amount', 9.99)
            ->set('category_id', $category->id)
            ->set('billing_day', 12)
            ->set('bank_account_id', $account->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showExtraModal', false)
            ->assertDispatched('dashboard-record-created')
            ->assertDispatched('modal-close-subscription')
            ->assertNoRedirect();

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Assinatura móvel', 'bank_account_id' => $account->id,
        ]);

        $hub->dispatch('open-mobile-subscription-create')
            ->assertSet('showExtraModal', true)
            ->assertSet('name', null)
            ->assertSet('editingId', null);
    }

    public function test_mobile_shortcut_can_create_a_transport_pass_and_blocks_viewers(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('open-mobile-subscription-create')
            ->set('transportPassMode', true)
            ->set('transportPassName', 'Passe móvel')
            ->set('transportPassAmount', 40)
            ->set('transportPassStartedAt', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created')
            ->assertNoRedirect();
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Passe móvel',
        ]);

        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        $user->unsetRelation('workspaces');
        Livewire::test(MobileQuickActions::class)->call('loadAction', 'subscription')->assertForbidden();
        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->call('save')->assertForbidden();
    }

    public function test_mobile_recent_records_refresh_after_quick_entries_without_being_clickable(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Transportes');
        $records = Livewire::test(MobileRecentRecords::class)
            ->assertSee('Sem registos recentes')
            ->assertDontSee('Bilhete de teste')
            ->assertDontSee('Plano mobile');

        $expense = Expense::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'amount' => 2.50,
            'description' => 'Bilhete de teste',
            'spent_at' => now()->toDateString(),
        ]);
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'name' => 'Plano mobile',
            'amount' => 8.99,
            'billing_day' => 12,
            'cycle' => 'monthly',
            'is_active' => true,
        ]);

        $records->dispatch('dashboard-record-created')
            ->assertSee('Bilhete de teste')
            ->assertSee("recent-record-expense-{$expense->id}")
            ->assertSee('Plano mobile')
            ->assertSee("recent-record-subscription-{$subscription->id}")
            ->assertDontSee('mobile-request-record')
            ->assertDontSeeHtml('<button')
            ->assertDontSeeHtml('aria-haspopup="dialog"')
            ->assertDontSee('Sem registos recentes')
            ->assertDontSee('Em breve');
    }

    public function test_mobile_reminder_saves_category_and_notes_and_updates_recent_records(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();

        Livewire::test(RemindersHub::class, ['dashboardMode' => true])
            ->call('openReminderModal')
            ->set('title', 'Lembrete móvel')
            ->set('remind_at', now()->addDay()->format('Y-m-d\TH:i'))
            ->set('category', 'work')
            ->set('notes', 'Notas de teste')
            ->call('saveReminder')
            ->assertHasNoErrors()
            ->assertSet('openModal', false)
            ->assertDispatched('dashboard-record-created');

        $this->assertDatabaseHas(Reminder::class, [
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'title' => 'Lembrete móvel',
            'category' => 'work',
            'notes' => 'Notas de teste',
        ]);
    }

    public function test_recent_records_open_existing_editors_and_the_same_record_in_the_full_site(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Transportes');
        $account = BankAccount::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Conta', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
        ]);
        $expense = Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Despesa original', 'amount' => 15, 'spent_at' => today(),
            'metadata' => ['receipt_reference' => 'ABC'],
        ]);
        $income = Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Receita original', 'amount' => 40, 'currency' => 'EUR',
            'received_at' => today(), 'type' => 'Extra', 'source' => 'outro', 'frequency' => 'pontual',
        ]);
        $investment = Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'bank_account_id' => $account->id,
            'name' => 'Ativo original', 'symbol' => 'TEST', 'type' => 'Acao',
            'quantity' => 1, 'average_price' => 10, 'current_price' => 10,
        ]);
        $goal = Goal::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Objetivo original', 'target_amount' => 500, 'current_amount' => 0,
        ]);
        $reminder = Reminder::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'title' => 'Lembrete original',
            'remind_at' => now()->addDay(), 'priority' => 'medium', 'frequency' => 'once', 'category' => 'personal',
        ]);
        $subscription = Subscription::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'name' => 'Assinatura original', 'amount' => 9, 'billing_day' => 12,
            'cycle' => 'monthly', 'is_active' => true, 'bank_account_id' => $account->id,
        ]);

        $records = [
            'expense' => [$expense, ExpenseForm::class, ['dashboardMode' => true], 'expenseId', 'hub.category'],
            'income' => [$income, IncomeHub::class, ['dashboardMode' => true], 'editingSalaryExtraIncomeId', 'hub.incomes'],
            'investment' => [$investment, InvestmentsHub::class, ['mobileMode' => true], 'editingId', 'hub.investments'],
            'goal' => [$goal, GoalsHub::class, ['mobileMode' => true], 'editingGoalId', 'hub.goals'],
            'reminder' => [$reminder, RemindersHub::class, ['dashboardMode' => true], 'editingReminderId', 'hub.reminders'],
            'subscription' => [$subscription, SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true], 'editingId', 'hub.subscriptions'],
        ];

        foreach ($records as $type => [$record, $component, $parameters, $property, $route]) {
            Livewire::test(MobileQuickActions::class)
                ->call('openRecord', $type, $record->id)
                ->assertSet("loaded.$type", true)
                ->assertDispatched('mobile-open-recent-'.$type, id: $record->id);

            Livewire::test($component, $parameters)
                ->dispatch('mobile-open-recent-'.$type, id: $record->id)
                ->assertSet($property, $record->id)
                ->assertSee('Abrir registo no site completo');

            $expectedUrl = $type === 'expense'
                ? route($route, ['slug' => $category->slug, 'open_expense' => $record->id])
                : route($route, ['edit_record' => $record->id]);
            session()->put('mobile_access_mode', 'mobile');
            Livewire::test(MobileQuickActions::class)
                ->call('openFullRecord', $type, $record->id)
                ->assertRedirect($expectedUrl);
            $this->assertSame('full', session('mobile_access_mode'));

            if ($type === 'expense') {
                Livewire::withQueryParams(['open_expense' => $record->id])
                    ->test(CategoryHub::class, ['slug' => (string) $category->slug])
                    ->assertSet('editingId', $record->id)
                    ->assertDispatched('open-add-expense-modal')
                    ->assertSee('<option value="Outro">Outro</option>', false)
                    ->set('description', 'Editada no site')
                    ->call('save')
                    ->assertHasNoErrors();
                $this->assertSame($category->id, $expense->fresh()->category_id);
                $this->assertNull($expense->fresh()->subcategory);
                $this->assertSame('ABC', $expense->fresh()->metadata['receipt_reference']);
                $this->get($expectedUrl)->assertOk();
            } else {
                $fullEditor = Livewire::withQueryParams(['edit_record' => $record->id])
                    ->test($component)
                    ->assertSet($property, $record->id);
                if ($type === 'reminder') {
                    $fullEditor->assertSet('openModal', true);
                } else {
                    $event = match ($type) {
                        'income' => 'modal-show-receita-extra',
                        'investment' => 'modal-show-add-investment',
                        'goal' => 'modal-show-goal',
                        'subscription' => 'modal-show-subscription',
                    };
                    $fullEditor->assertDispatched($event);
                }
            }
        }

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openRecentExpense', $expense->id)
            ->set('description', 'Despesa editada')
            ->call('save')
            ->assertDispatched('dashboard-record-created')
            ->assertSet('modalOpen', false);
        $this->assertSame('ABC', $expense->fresh()->metadata['receipt_reference']);
        $this->assertSame('Despesa editada', $expense->fresh()->description);

        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->call('openRecentIncome', $income->id)
            ->set('description', 'Receita editada')
            ->call('saveExtra')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('outro', $income->fresh()->source);
        $this->assertSame('Receita editada', $income->fresh()->description);

        Livewire::test(GoalsHub::class, ['mobileMode' => true])
            ->call('openRecentGoal', $goal->id)
            ->set('name', 'Objetivo editado')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Objetivo editado', $goal->fresh()->name);

        Livewire::test(RemindersHub::class, ['dashboardMode' => true])
            ->call('openRecentReminder', $reminder->id)
            ->set('title', 'Lembrete editado')
            ->call('saveReminder')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Lembrete editado', $reminder->fresh()->title);

        Livewire::test(InvestmentsHub::class, ['mobileMode' => true])
            ->call('openRecentInvestment', $investment->id)
            ->set('name', 'Ativo editado')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Ativo editado', $investment->fresh()->name);

        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->call('openRecentSubscription', $subscription->id)
            ->set('name', 'Assinatura editada')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Assinatura editada', $subscription->fresh()->name);
    }

    public function test_recent_salary_income_opens_the_matching_service_or_bonus_editor(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $salary = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Contrato', 'amount' => 1500, 'day_of_month' => 25,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1500],
        ]);
        $service = Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $salary->id, 'salary_income_type' => 'service',
            'service_unit_amount' => 20, 'service_quantity' => 2,
            'description' => 'Serviço', 'amount' => 40, 'currency' => 'EUR',
            'received_at' => today(), 'type' => 'Extra',
        ]);
        $bonus = Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'salary_recurring_income_id' => $salary->id, 'salary_income_type' => 'prize',
            'description' => 'Prémio', 'amount' => 100, 'currency' => 'EUR',
            'received_at' => today(), 'type' => 'Extra',
        ]);
        $salary->metadata = ['salary_gross' => 1500, 'bonus' => ['income_id' => $bonus->id, 'gross' => 120, 'net' => 100]];
        $salary->save();

        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->call('openRecentIncome', $service->id)
            ->assertSet('editingSalaryExtraIncomeId', $service->id)
            ->assertSet('serviceQuantity', 2)
            ->assertDispatched('modal-show-receita-extra');
        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->call('openRecentIncome', $bonus->id)
            ->assertSet('salaryBonusId', $salary->id)
            ->assertSet('mobileRecentBonusIncomeId', $bonus->id)
            ->assertSee('Abrir registo no site completo')
            ->assertDispatched('modal-show-salary-bonus');
        Livewire::withQueryParams(['edit_record' => $bonus->id])
            ->test(IncomeHub::class)
            ->assertSet('salaryBonusId', $salary->id);
    }

    public function test_recent_scanned_expense_opens_its_original_category_editor(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Alimentação');
        $expense = Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Fatura original', 'amount' => 15, 'spent_at' => today(),
            'subcategory' => 'Supermercado / Hiper', 'receipt_path' => 'expenses/receipts/fatura.pdf',
            'metadata' => ['item_name' => 'Produto'],
        ]);
        Livewire::test(MobileQuickActions::class)
            ->call('openRecord', 'expense', $expense->id)
            ->assertSet('recentScannedExpense.id', $expense->id)
            ->assertDispatched('mobile-open-recent-scanned-expense', id: $expense->id);

        Livewire::test(CategoryHub::class, ['slug' => 'alimentacao', 'mobileRecentExpenseId' => $expense->id])
            ->dispatch('mobile-open-recent-scanned-expense', id: $expense->id)
            ->assertSet('editingId', $expense->id)
            ->assertDispatched('open-add-expense-modal')
            ->assertSee('Abrir registo no site completo')
            ->assertDontSee('Hub Inteligente')
            ->set('description', 'Fatura editada')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Fatura editada', $expense->fresh()->description);
        $this->assertSame('Produto', $expense->fresh()->metadata['item_name']);

        Livewire::test(MobileQuickActions::class)
            ->call('openFullRecord', 'expense', $expense->id)
            ->assertRedirect(route('hub.category', ['slug' => 'alimentacao', 'open_expense' => $expense->id]));
        Livewire::withQueryParams(['open_expense' => $expense->id])
            ->test(CategoryHub::class, ['slug' => 'alimentacao'])
            ->assertSet('editingId', $expense->id)
            ->assertDispatched('open-add-expense-modal');
    }

    public function test_recent_expense_without_a_category_can_be_edited_without_losing_metadata(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Outros');
        $expense = Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Importada', 'amount' => 12, 'spent_at' => today(),
            'metadata' => ['import_reference' => 'REF'],
        ]);
        Livewire::test(MobileQuickActions::class)
            ->call('openFullRecord', 'expense', $expense->id)
            ->assertRedirect(route('expenses.edit-modal', $expense->id));
        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openRecentExpense', $expense->id)
            ->assertDispatched('dashboard-expense-modal-opened')
            ->call('setCategory', $category->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame($category->id, $expense->fresh()->category_id);
        $this->assertSame('REF', $expense->fresh()->metadata['import_reference']);
    }

    public function test_full_category_editor_preserves_shared_category_and_vat_for_a_recent_expense(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory(User::factory()->create(), $workspace, 'Carro');
        $expense = Expense::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'category_id' => $category->id,
            'description' => 'Inspeção', 'amount' => 200, 'vat_amount' => 23,
            'spent_at' => today(), 'metadata' => ['import_reference' => 'REF'],
        ]);
        $url = route('hub.category', ['slug' => 'carro', 'open_expense' => $expense->id]);
        Livewire::test(MobileQuickActions::class)
            ->call('openFullRecord', 'expense', $expense->id)
            ->assertRedirect($url);
        Livewire::withQueryParams(['open_expense' => $expense->id])
            ->test(CategoryHub::class, ['slug' => 'carro'])
            ->assertSet('editingId', $expense->id)
            ->assertSet('meta.vat_amount', '23.00')
            ->assertDispatched('open-add-expense-modal')
            ->set('description', 'Inspeção editada')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame($category->id, $expense->fresh()->category_id);
        $this->assertSame('23.00', $expense->fresh()->vat_amount);
        $this->assertSame('REF', $expense->fresh()->metadata['import_reference']);
    }

    public function test_recent_record_access_rejects_foreign_and_invalid_records_without_switching_mode(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $other = User::factory()->create();
        $goal = Goal::create([
            'user_id' => $other->id, 'workspace_id' => $workspace->id,
            'name' => 'De outra pessoa', 'target_amount' => 500, 'current_amount' => 0,
        ]);
        session()->put('mobile_access_mode', 'mobile');
        Livewire::test(MobileQuickActions::class)->call('openRecord', 'goal', $goal->id)->assertNotFound();
        Livewire::test(MobileQuickActions::class)->call('openFullRecord', 'goal', $goal->id)->assertNotFound();
        Livewire::test(MobileQuickActions::class)->call('openRecord', 'invalid', 1)->assertNotFound();
        $this->assertSame('mobile', session('mobile_access_mode'));
        Livewire::test(SubscriptionHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->call('openDashboardSubscriptionModal')->assertForbidden();
    }

    public function test_viewer_cannot_open_or_redirect_to_an_editable_recent_record(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        $goal = Goal::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Objetivo', 'target_amount' => 100, 'current_amount' => 0,
        ]);
        session()->put('mobile_access_mode', 'mobile');
        Livewire::test(MobileQuickActions::class)->call('openRecord', 'goal', $goal->id)->assertForbidden();
        Livewire::test(MobileQuickActions::class)->call('openFullRecord', 'goal', $goal->id)->assertForbidden();
        $this->assertSame('mobile', session('mobile_access_mode'));
    }

    public function test_mobile_goal_and_investment_creation_refresh_recent_records(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();

        Livewire::test(GoalsHub::class, ['mobileMode' => true])
            ->set('name', 'Férias')
            ->set('target_amount', '1000')
            ->set('current_amount', '0')
            ->call('save')
            ->assertDispatched('dashboard-record-created');

        $account = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta corrente',
            'bank_name' => 'Banco de teste',
            'type' => 'corrente',
            'balance' => 500,
            'currency' => 'EUR',
            'include_in_total' => true,
        ]);

        Livewire::test(InvestmentsHub::class, ['mobileMode' => true])
            ->call('createAsset')
            ->set('bank_account_id', $account->id)
            ->set('symbol', 'VWCE')
            ->set('name', 'ETF global')
            ->set('quantity', '1')
            ->set('average_price', '100')
            ->call('save')
            ->assertDispatched('dashboard-record-created');
    }

    public function test_mobile_page_greets_the_signed_in_user(): void
    {
        [$user] = $this->signInWithWorkspace();
        $user->update(['name' => 'Eduardo <Teste>']);

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1'])
            ->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('Olá, Eduardo <Teste>!')
            ->assertDontSee('Olá, Eduardo <Teste>!', false);
    }

    public function test_mobile_update_notice_is_above_the_navigation_and_initially_hidden(): void
    {
        $this->signInWithWorkspace();

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('data-mobile-update', false)
            ->assertSee('data-updates-url="'.route('mobile.updates').'"', false)
            ->assertSee('hidden role="status"', false)
            ->assertSee('data-mobile-updates-close', false)
            ->assertSee('Regresso mais rápido à aplicação')
            ->assertSeeInOrder(['Nova versão disponível', 'Navegação móvel', 'Registo rápido', 'Resumo da conta']);
    }

    public function test_mobile_updates_page_is_accessible_in_mobile_mode(): void
    {
        $this->signInWithWorkspace();

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->get(route('mobile.updates'))
            ->assertOk()
            ->assertSee('O que há de novo')
            ->assertSee('Nova assinatura no mobile')
            ->assertSee('href="'.route('mobile.home').'"', false);
    }

    public function test_mobile_updates_page_requires_authentication(): void
    {
        $this->get(route('mobile.updates'))->assertRedirect(route('login'));
    }

    public function test_mobile_page_disables_the_requested_navigation_shortcuts(): void
    {
        $this->signInWithWorkspace();

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1'])
            ->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('Criar ou editar conta')
            ->assertDontSee('data-shortcut="bank" disabled', false)
            ->assertSeeHtml('data-shortcut="fitness" disabled')
            ->assertSeeHtml('data-shortcut="connect" disabled')
            ->assertSee('Registar custo recorrente')
            ->assertDontSee('data-shortcut="subscription" disabled', false)
            ->assertSee('Indisponível no acesso móvel')
            ->assertDontSee('href="'.route('hub.banco').'"', false)
            ->assertDontSee('href="'.route('hub.fitness').'"', false)
            ->assertDontSee('href="'.route('hub.calendar').'"', false)
            ->assertSee('href="'.route('mobile.calendar').'"', false)
            ->assertDontSee('href="'.route('social.hub').'"', false)
            ->assertSee('mobile-request-action', false)
            ->assertSee('Resumo da conta')
            ->assertSee('mobile-summary-requested', false)
            ->assertSee('A carregar o resumo da conta');
    }

    public function test_mobile_calendar_opens_the_shared_calendar_without_the_desktop_layout(): void
    {
        $this->signInWithWorkspace();

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->get(route('mobile.calendar'))
            ->assertOk()
            ->assertSee('wire:name="personal-calendar"', false)
            ->assertSee('Roda o telemóvel para veres melhor o calendário.')
            ->assertSee('href="'.route('mobile.home').'"', false)
            ->assertDontSee('calendar-quick-add')
            ->assertDontSee('wire:name="dashboard"', false);

        $this->get(route('dashboard'))->assertRedirect(route('mobile.home'));
        Livewire::test(PersonalCalendar::class)->assertSee('calendar-quick-add');
    }

    public function test_mobile_calendar_opens_day_details_through_livewire(): void
    {
        $this->signInWithWorkspace();
        $initial = Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true]);
        preg_match('/wire:snapshot="([^"]+)"/', $initial->html(), $matches);
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->postJson(route('default-livewire.update'), ['components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'openDayDetail', 'params' => ['2026-12-24']]],
            ]]], ['X-Livewire' => 'true'])
            ->assertOk()
            ->assertSee('registo(s) neste dia');
    }

    public function test_mobile_calendar_selects_month_and_year_without_opening_the_summary(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        $this->signInWithWorkspace();

        $calendar = Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true]);
        $html = $calendar->html();
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $toggle = $xpath->query('//button[@aria-controls="calendar-navigation"]')->item(0);
        $navigation = $xpath->query('//*[@id="calendar-navigation"]')->item(0);
        $filterToggle = $xpath->query('//button[@aria-label="Filtros"]')->item(0);
        $this->assertNotNull($toggle);
        $this->assertNotNull($navigation);
        $this->assertNotNull($filterToggle);
        $this->assertTrue($toggle->parentNode->isSameNode($filterToggle->parentNode));
        $this->assertStringContainsString('calendarNavigationOpen: false', $html);
        $this->assertSame('calendarNavigationOpen.toString()', $toggle->getAttribute(':aria-expanded'));
        $this->assertSame('calendarNavigationOpen', $navigation->getAttribute('x-show'));
        $this->assertTrue($navigation->hasAttribute('x-cloak'));

        $calendar
            ->assertSeeHtml('wire:submit="applyCalendarMonth"')
            ->assertSeeHtml('id="calendar-month"')
            ->assertSeeHtml('id="calendar-year"')
            ->set('calendarMonthInput', 7)
            ->set('calendarYearInput', 2027)
            ->call('applyCalendarMonth')
            ->assertSet('month', 7)
            ->assertSet('year', 2027)
            ->assertSeeHtml("wire:click=\"openDayDetail('2027-07-01')\"")
            ->assertDontSeeHtml("wire:click=\"openDayDetail('2026-12-01')\"")
            ->set('summaryDayInput', 31)
            ->set('summaryMonthInput', 1)
            ->set('summaryYearInput', 2028)
            ->call('applySummaryDate')
            ->assertSet('calendarMonthInput', 1)
            ->assertSet('calendarYearInput', 2028)
            ->set('calendarMonthInput', 2)
            ->call('applyCalendarMonth')
            ->assertSet('month', 2)
            ->assertSet('year', 2028)
            ->assertSet('summaryDate', '2028-02-29')
            ->assertSee('fevereiro 2028')
            ->call('nextMonth')
            ->assertSet('calendarMonthInput', 3)
            ->set('calendarYearInput', 10000)
            ->call('applyCalendarMonth')
            ->assertHasErrors('calendarYearInput')
            ->assertSet('year', 2028)
            ->call('resetSummaryDate')
            ->assertHasNoErrors()
            ->assertSet('calendarMonthInput', 12)
            ->assertSet('calendarYearInput', 2026);

        Livewire::test(PersonalCalendar::class)->assertDontSee('id="calendar-month"', false);
    }

    public function test_mobile_calendar_groups_financial_indicators_in_a_collapsed_summary(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        $this->signInWithWorkspace();

        $html = Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true])->html();
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $summary = $xpath->query('//*[@id="mobile-calendar-summary"]')->item(0);

        $this->assertNotNull($summary);
        $this->assertSame('summaryOpen', $summary->getAttribute('x-show'));
        $this->assertTrue($summary->hasAttribute('x-cloak'));
        $this->assertStringContainsString('summaryOpen: false', $html);
        $toggle = $xpath->query('//button[@aria-controls="mobile-calendar-summary"]')->item(0);
        $this->assertNotNull($toggle);
        $this->assertSame('summaryOpen.toString()', $toggle->getAttribute(':aria-expanded'));
        $this->assertStringContainsString('@click="summaryOpen = !summaryOpen"', $html);
        foreach (['Entradas até hoje', 'Saídas até hoje', 'Total até hoje', 'Média diária do balanço', 'Entradas previstas no mês', 'Saídas previstas no mês', 'Saldo previsto do mês', 'A carregar o balanço anual'] as $label) {
            $this->assertStringContainsString($label, $summary->textContent);
        }
        $this->assertSame(1, $xpath->query('.//*[@id="calendar-summary-date"]', $summary)->length);
        $this->assertSame(0, $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " calendar-grid ")]', $summary)->length);
        $grids = $xpath->query('./div[contains(concat(" ", normalize-space(@class), " "), " grid ")]', $summary);
        $this->assertSame(2, $grids->length);
        $this->assertSame(4, $xpath->query('./div', $grids->item(0))->length);
        $this->assertSame(4, $xpath->query('./div', $grids->item(1))->length);

        Livewire::test(PersonalCalendar::class)
            ->assertDontSee('id="mobile-calendar-summary"', false)
            ->assertSee('A carregar o balanço anual');
    }

    public function test_mobile_calendar_defers_annual_balance_and_forms_until_needed(): void
    {
        $this->signInWithWorkspace();
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $calendar = Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true])
            ->assertSee('A carregar o balanço anual')
            ->assertDontSee('wire:name="income-hub"', false)
            ->assertDontSee('wire:name="expenses"', false);

        $this->assertLessThanOrEqual(60, $queries);

        $calendar->call('loadCalendarAction', 'expense', '2026-12-24')
            ->assertDispatched('calendar-expense-create', date: '2026-12-24')
            ->assertSee('wire:name="expenses"', false)
            ->assertSee('wire:name="expense-form"', false)
            ->assertDontSee('wire:name="income-hub"', false);

        $calendar->call('loadCalendarAction', 'bonus', '2026-12-24')
            ->assertDispatched('calendar-bonus-create', date: '2026-12-24')
            ->assertSee('wire:name="income-hub"', false);

        $calendar->call('loadCalendarAction', 'transfer', '2026-12-24')
            ->assertDispatched('calendar-bank-transfer-create', date: '2026-12-24')
            ->assertSee('wire:name="bank-transactions-hub"', false);
        $calendar->call('loadCalendarAction', 'reminder', 'data inválida')->assertHasErrors('date');
        $calendar->call('loadCalendarAction', 'inexistente', '2026-12-24')->assertNotFound();
    }

    public function test_mobile_annual_calendar_balance_refreshes_after_a_record_changes(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $income = Income::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'amount' => 100, 'description' => 'Receita', 'received_at' => '2026-05-01',
        ]);

        $annual = Livewire::test(PersonalCalendar::class, ['annualOnly' => true, 'year' => 2026])
            ->assertSee('Balanço do ano 2026')
            ->assertSee('100,00');

        $income->update(['amount' => 150]);
        $annual->dispatch('dashboard-record-created')->assertSee('150,00');

        Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true])
            ->call('openVacationModal')
            ->set('vacationForm.start_date', '2026-12-24')
            ->set('vacationForm.end_date', '2026-12-24')
            ->call('saveVacationPeriod')
            ->assertDispatched('calendar-annual-refresh');
    }

    public function test_mobile_annual_calendar_balance_loads_through_livewire(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10'));
        $this->signInWithWorkspace();
        $html = Livewire::test(PersonalCalendar::class, ['mobileCalendar' => true])->html();
        $matched = preg_match('/wire:snapshot="([^"]+)"[^>]*x-intersect="\$wire\.__lazyLoad\(&#039;([^&]+)&#039;\)"/', $html, $matches);
        $this->assertSame(1, $matched);

        $response = $this->withSession(['mobile_access_mode' => 'mobile'])
            ->postJson(route('default-livewire.update'), ['components' => [[
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
                'updates' => [],
                'calls' => [['path' => '', 'method' => '__lazyLoad', 'params' => [$matches[2]]]],
            ]]], ['X-Livewire' => 'true'])
            ->assertOk();

        $this->assertStringContainsString('Balanço do ano 2026', $response->json('components.0.effects.html'));
    }

    public function test_mobile_summary_loads_on_request_and_excludes_forecasts_and_other_users(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        $category = $this->createCategory($user, $workspace, 'Despesas');
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta principal',
            'type' => 'corrente', 'balance' => 500, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Empresa de teste', 'amount' => 800, 'day_of_month' => 5, 'is_active' => true,
            'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['start_date' => '2026-11-16', 'calculated_sa' => 120],
        ]);
        RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Cartão alimentação',
            'amount' => 120, 'day_of_month' => 5, 'is_active' => true, 'source' => 'emprego',
            'frequency' => 'mensal', 'metadata' => ['income_type' => 'meal_card_allowance'],
        ]);
        $posted = Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Já creditado', 'amount' => 125, 'received_at' => '2026-12-02',
        ]);
        $posted->forceFill(['bank_balance_posted' => true])->save();
        foreach ([['2026-12-10', 20], ['2026-12-11', 70]] as [$date, $amount]) {
            Income::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
                'description' => 'Receita', 'amount' => $amount, 'received_at' => $date,
            ]);
        }
        foreach ([['2026-12-10', 30], ['2026-12-11', 40]] as [$date, $amount]) {
            Expense::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
                'category_id' => $category->id, 'description' => 'Despesa', 'amount' => $amount, 'spent_at' => $date,
            ]);
        }
        Investment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Ativo',
            'type' => 'Acao', 'quantity' => 2, 'average_price' => 40, 'fees' => 5, 'current_price' => 99,
        ]);
        Goal::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Poupança',
            'target_amount' => 500, 'current_amount' => 100,
        ]);
        Debt::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'person_name' => 'Pessoa',
            'type' => 'owe', 'amount' => 60, 'is_paid' => false,
        ]);
        Subscription::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Plano anual',
            'category_id' => $category->id, 'amount' => 120, 'billing_day' => 5, 'cycle' => 'annual', 'is_active' => true,
        ]);
        $otherUser = User::factory()->create(['current_workspace_id' => $workspace->id]);
        DB::table('bank_accounts')->insert([
            'workspace_id' => $workspace->id, 'user_id' => $otherUser->id, 'name' => 'Conta de outra pessoa',
            'type' => 'corrente', 'balance' => 9000,
        ]);
        $otherWorkspace = Workspace::withoutEvents(fn () => Workspace::factory()->create(['owner_id' => $otherUser->id]));
        DB::table('bank_accounts')->insert([
            'workspace_id' => $otherWorkspace->id, 'user_id' => $user->id, 'name' => 'Conta de outro espaço',
            'type' => 'corrente', 'balance' => 8000,
        ]);

        $component = Livewire::test(MobileAccountSummary::class)
            ->assertSet('loaded', false)
            ->assertDontSee('Conta principal');
        $this->assertNull($component->viewData('summary'));

        $component->dispatch('mobile-summary-requested')
            ->assertSet('loaded', true)
            ->assertSee('Conta principal')
            ->assertSee('490,00 EUR')
            ->assertSee('Empresa de teste')
            ->assertSee('120,00 €')
            ->assertDontSee('Cartão alimentação')
            ->assertDontSee('Conta de outra pessoa')
            ->assertDontSee('Conta de outro espaço');
        $summary = $component->viewData('summary');
        $this->assertSame(1, $summary['accounts']->count());
        $this->assertSame(1, $summary['contracts']->count());
        $this->assertSame(215.0, $summary['income_total']);
        $this->assertSame(70.0, $summary['expense_total']);
        $this->assertEquals(85, $summary['invested']);
        $this->assertSame(100.0, $summary['goal_saved']);
        $this->assertSame(60.0, $summary['debt_pay']);
        $this->assertEquals(10, $summary['subscription_personal']);
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Receita posterior', 'amount' => 5, 'received_at' => '2026-12-10',
        ]);
        $component->dispatch('mobile-summary-requested')->assertSee('495,00 EUR');
    }

    public function test_mobile_summary_displays_empty_states_and_reconciled_bank_balance(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->assertSee('Ainda não tens contas bancárias registadas.')
            ->assertSee('Ainda não tens contratos de trabalho registados.')
            ->assertSee('Sem movimentos registados.');

        BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta com extrato',
            'type' => 'corrente', 'balance' => 120, 'currency' => 'EUR', 'include_in_total' => true,
            'statement_available_balance' => 500, 'statement_base_balance' => 100,
            'statement_balance_date' => '2026-12-01', 'statement_balance_recorded_at' => '2026-12-01 10:00:00',
            'statement_income_watermark' => 0, 'statement_expense_watermark' => 0,
        ]);
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id,
            'bank_account_id' => BankAccount::where('name', 'Conta com extrato')->firstOrFail()->id,
            'description' => 'Receita após extrato', 'amount' => 30, 'received_at' => '2026-12-02',
        ]);
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')->assertSee('550,00 EUR');
    }

    public function test_mobile_summary_shows_recorded_bank_and_meal_card_balances(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        \Illuminate\Support\Facades\Queue::fake();
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        $category = $this->createCategory($user, $workspace, 'Alimentação');
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Principal',
            'type' => 'corrente', 'balance' => 300, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        foreach ([
            ['Outra conta', 50, 'EUR', true, 'active'],
            ['Conta em dólares', 42, 'USD', true, 'active'],
            ['Conta excluída', 500, 'EUR', false, 'active'],
            ['Conta arquivada', 600, 'EUR', true, 'archived'],
        ] as [$name, $balance, $currency, $included, $status]) {
            BankAccount::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => $name, 'type' => 'corrente',
                'balance' => $balance, 'currency' => $currency, 'include_in_total' => $included, 'status' => $status,
            ]);
        }
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Receita', 'amount' => 25, 'received_at' => '2026-12-10',
        ]);
        Expense::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'category_id' => $category->id, 'description' => 'Despesa bancária', 'amount' => 10, 'spent_at' => '2026-12-10',
        ]);
        $contract = RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Contrato terminado',
            'amount' => 800, 'day_of_month' => 5, 'is_active' => false, 'source' => 'emprego',
            'frequency' => 'mensal', 'metadata' => ['contract_status' => 'ended'],
        ]);
        foreach ([
            [$contract->id, 'paid', 'meal_card', 100, '2026-11-26'],
            [null, 'paid', 'meal_card', 50, '2026-12-01'],
            [$contract->id, 'pending', 'meal_card', 500, null],
            [$contract->id, 'paid', 'bank', 200, '2026-12-02'],
            [$contract->id, 'paid', 'meal_card', 350, '2026-12-11'],
            [null, 'paid', 'meal_card', 5, null],
        ] as $index => [$contractId, $status, $destination, $amount, $paidAt]) {
            SalaryPayment::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contractId,
                'payment_month' => $index + 1, 'payment_year' => 2026, 'net_received' => 800,
                'status' => $status, 'meal_allowance_destination' => $destination, 'meal_allowance' => $amount,
                'paid_at' => $paidAt,
            ]);
        }
        foreach ([['2026-12-09', 25], ['2026-12-11', 35]] as [$date, $amount]) {
            Expense::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'category_id' => $category->id,
                'description' => 'Compra no cartão', 'amount' => $amount, 'spent_at' => $date,
                'metadata' => ['payment_source' => 'meal_card'],
            ]);
        }
        $otherUser = User::factory()->create(['current_workspace_id' => $workspace->id]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $otherUser->id, 'payment_month' => 12, 'payment_year' => 2026,
            'net_received' => 1000, 'status' => 'paid', 'meal_allowance_destination' => 'meal_card',
            'meal_allowance' => 999, 'paid_at' => '2026-12-01',
        ]);
        DB::table('expenses')->insert([
            'workspace_id' => $workspace->id, 'user_id' => $otherUser->id, 'category_id' => $category->id,
            'description' => 'Outra pessoa', 'amount' => 200, 'spent_at' => '2026-12-09',
            'metadata' => json_encode(['payment_source' => 'meal_card']),
        ]);

        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->assertSee('Saldo bancário')
            ->assertSee('365,00 EUR')
            ->assertSee('42,00 USD')
            ->assertSee('Cartão-refeição')
            ->assertSee('130,00 €')
            ->assertSee('não é consultado junto do emissor do cartão');
        $summary = $component->viewData('summary');
        $this->assertSame(365.0, $summary['bank_totals']['EUR']);
        $this->assertSame(42.0, $summary['bank_totals']['USD']);
        $this->assertSame(130.0, $summary['meal_card_balance']);
        $paymentCount = SalaryPayment::count();
        $accountBalance = $account->fresh()->balance;
        $component->call('openDetails', 'meal_history')->assertSee('Histórico do cartão-refeição');
        $mealRows = $component->viewData('detailsData')['records'];
        $this->assertCount(4, $mealRows);
        $this->assertSame(3, $mealRows->where('type', 'salary_payment')->count());
        $this->assertSame(1, $mealRows->where('type', 'expense')->count());
        $this->assertTrue($mealRows->where('type', 'salary_payment')->every(fn ($row) => ! $row['editable']));
        $component->call('openReadOnlyRecord', 'salary_payment', $mealRows->firstWhere('type', 'salary_payment')['id'])
            ->assertSee('Detalhes do registo')->assertSee('Alimentação:')->call('closeReadOnlyRecord');
        $component->call('openDetails', 'bank_history')->assertSee('Histórico bancário');
        $bankRows = $component->viewData('detailsData')['records'];
        $this->assertCount(2, $bankRows);
        $this->assertEqualsCanonicalizing(['Receita', 'Despesa bancária'], $bankRows->pluck('label')->all());
        $this->assertSame($paymentCount, SalaryPayment::count());
        $this->assertSame($accountBalance, $account->fresh()->balance);
    }

    public function test_mobile_summary_cards_open_related_lists(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Categoria pessoal');
        CalendarVacation::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id,
            'start_date' => '2026-12-24', 'end_date' => '2026-12-24', 'notes' => 'Dia de folga',
        ]);
        FitnessActivity::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id,
            'type' => 'corrida', 'activity_date' => '2026-12-01', 'duration_minutes' => 30,
        ]);
        RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id,
            'description' => 'Contrato ativo', 'amount' => 800, 'day_of_month' => 5,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
        ]);

        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary');
        foreach (['bank_history', 'meal_history', 'income', 'expense', 'recurring', 'investment', 'goal', 'debt_owe', 'debt_owed', 'subscription_personal', 'subscription_company', 'reminder', 'category', 'vacation', 'activity'] as $type) {
            $component->assertSee("wire:click=\"openDetails('{$type}')\"", false);
        }
        $component->call('openDetails', 'category');
        $this->assertTrue($component->viewData('detailsData')['records']->contains('id', $category->id));
        $component->call('openReadOnlyRecord', 'category', $category->id)
            ->assertSee('Detalhes do registo')->assertSee('Apenas consulta')
            ->call('closeReadOnlyRecord')->assertSee('Categorias');
        $component->call('openDetails', 'vacation')->assertSee('Dia de folga');
        $component->call('openReadOnlyRecord', 'vacation', $component->viewData('detailsData')['records']->first()['id'])
            ->assertSee('24/12/2026')->call('closeReadOnlyRecord');
        $component->call('openDetails', 'activity')->assertSee('Corrida')->assertSee('30 min');
        $component->call('openReadOnlyRecord', 'activity', $component->viewData('detailsData')['records']->first()['id'])
            ->assertSee('Duração: 30 min')->call('closeReadOnlyRecord');
        $component->call('openDetails', 'recurring');
        $this->assertSame('contract', $component->viewData('detailsData')['records']->first()['type']);
        $this->assertTrue($component->viewData('detailsData')['records']->first()['editable']);
    }

    public function test_mobile_bank_history_only_shows_completed_movements_for_included_accounts(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        $included = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Incluída',
            'type' => 'corrente', 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        $excluded = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Excluída',
            'type' => 'corrente', 'currency' => 'EUR', 'include_in_total' => false,
        ]);
        foreach ([
            ['Transferência válida', 'completed', '2026-12-09'],
            ['Transferência futura', 'completed', '2026-12-11'],
            ['Transferência pendente', 'pending', '2026-12-09'],
        ] as [$description, $status, $date]) {
            BankTransfer::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'from_account_id' => $included->id,
                'to_account_id' => $excluded->id, 'amount' => 15, 'description' => $description,
                'status' => $status, 'transferred_at' => $date,
            ]);
        }
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $included->id,
            'payment_month' => 12, 'payment_year' => 2026, 'net_received' => 800,
            'status' => 'paid', 'paid_at' => '2026-12-09',
        ]);
        $other = User::factory()->create(['current_workspace_id' => $workspace->id]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $other->id, 'bank_account_id' => $included->id,
            'contract_description' => 'Contrato de outra pessoa',
            'payment_month' => 12, 'payment_year' => 2026, 'net_received' => 999,
            'status' => 'paid', 'paid_at' => '2026-12-09',
        ]);
        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary')->call('openDetails', 'bank_history');
        $rows = $component->viewData('detailsData')['records'];
        $this->assertCount(2, $rows);
        $this->assertSame(1, $rows->where('type', 'transfer')->count());
        $this->assertStringContainsString('Lançamento no saldo não confirmado', $rows->firstWhere('type', 'salary_payment')['detail']);
        $this->assertFalse($rows->firstWhere('type', 'salary_payment')['editable']);
        $component->assertDontSee('Transferência futura')->assertDontSee('Transferência pendente')->assertDontSee('Contrato de outra pessoa');
    }

    public function test_mobile_bank_history_paginates_combined_movements(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        \Illuminate\Support\Facades\Queue::fake();
        [$user, $workspace] = $this->signInWithWorkspace();
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta',
            'type' => 'corrente', 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        for ($i = 1; $i <= 22; $i++) {
            Income::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
                'description' => 'Receita '.$i, 'amount' => 1, 'received_at' => '2026-12-08',
            ]);
        }
        Expense::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Despesa recente', 'amount' => 1, 'spent_at' => '2026-12-09',
        ]);
        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary')->call('openDetails', 'bank_history');
        $firstPage = $component->viewData('detailsData');
        $this->assertCount(20, $firstPage['records']);
        $this->assertTrue($firstPage['has_more']);
        $this->assertSame('Despesa recente', $firstPage['records']->first()['label']);
        $component->call('changeDetailsPage', 1);
        $secondPage = $component->viewData('detailsData');
        $this->assertCount(3, $secondPage['records']);
        $this->assertFalse($secondPage['has_more']);
        $keys = fn ($records) => $records->map(fn ($row) => $row['type'].'-'.$row['id']);
        $this->assertEmpty($keys($firstPage['records'])->intersect($keys($secondPage['records'])));
    }

    public function test_mobile_summary_opens_and_updates_bank_account_and_contract(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $user->unsetRelation('currentWorkspace');
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta resumo',
            'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        $contract = RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'description' => 'Empresa resumo',
            'amount' => 800, 'day_of_month' => 5, 'is_active' => true, 'source' => 'emprego',
            'frequency' => 'mensal', 'metadata' => ['salary_gross' => 1000, 'start_date' => '2026-01-01'],
        ]);

        $summary = Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->assertSee('Editar conta Conta resumo')
            ->assertSee('Editar contrato Empresa resumo');
        $document = new \DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$summary->html());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//button[@aria-label="Editar conta Conta resumo"]/p')->count());
        $this->assertGreaterThan(0, $xpath->query('//button[@aria-label="Editar contrato Empresa resumo"]/p')->count());
        Livewire::test(MobileQuickActions::class)->call('openRecord', 'bank_account', $account->id)
            ->assertDispatched('mobile-open-recent-bank_account');
        Livewire::test(BancoHub::class, ['mobileMode' => true])
            ->call('openMobileAccount', $account->id)
            ->assertSet('showModal', true)
            ->set('acc_name', 'Conta atualizada')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Conta atualizada', $account->fresh()->name);
        $this->assertSame(100.0, $account->fresh()->balance);

        Livewire::test(MobileQuickActions::class)->call('openRecord', 'contract', $contract->id)
            ->assertDispatched('mobile-open-recent-contract');
        Livewire::test(IncomeHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->call('openMobileSummaryContract', $contract->id)
            ->assertSet('editingFixedId', $contract->id)
            ->assertDispatched('modal-show-emprego')
            ->set('recPosition', 'Analista')
            ->call('saveEmployment')
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-record-created');
        $this->assertSame('Analista', $contract->fresh()->metadata['position']);
    }

    public function test_mobile_summary_lists_own_records_and_paginates(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        \Illuminate\Support\Facades\Queue::fake();
        $other = User::factory()->create(['current_workspace_id' => $workspace->id]);
        $income = Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id,
            'description' => 'Receita própria', 'amount' => 50, 'received_at' => today(),
        ]);
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $other->id,
            'description' => 'Receita de outra pessoa', 'amount' => 60, 'received_at' => today(),
        ]);
        for ($i = 1; $i <= 21; $i++) {
            Goal::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id,
                'name' => sprintf('Meta %02d', $i), 'current_amount' => 0, 'target_amount' => 100,
            ]);
        }

        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->call('openDetails', 'income')
            ->assertSee('Receita própria')
            ->assertDontSee('Receita de outra pessoa');
        $record = $component->viewData('detailsData')['records']->first();
        $this->assertSame($income->id, $record['id']);
        $this->assertTrue($record['editable']);
        $component->call('openDetails', 'goal')
            ->assertSee('Meta 01')->assertDontSee('Meta 21')
            ->call('changeDetailsPage', 1)
            ->assertSee('Meta 21')->assertDontSee('Meta 01')
            ->call('changeDetailsPage', -1)
            ->assertSee('Meta 01');
        $component->call('openDetails', 'unsupported')->assertNotFound();
    }

    public function test_mobile_summary_lists_protected_records_as_read_only(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Empresa');
        Expense::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'category_id' => $category->id,
            'description' => 'Despesa empresarial', 'amount' => 12, 'spent_at' => today(), 'is_company' => true,
        ]);
        $component = Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->call('openDetails', 'expense')
            ->assertSee('Despesa empresarial')
            ->assertSee('Apenas consulta');
        $this->assertFalse($component->viewData('detailsData')['records']->first()['editable']);

        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->call('openDetails', 'expense')
            ->assertSee('Apenas consulta');
    }

    public function test_mobile_summary_opens_and_edits_only_own_pending_debts(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta',
            'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
        ]);
        $debt = Debt::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'type' => 'owe', 'person_name' => 'Credor', 'amount' => 40, 'is_paid' => false,
        ]);
        $paid = Debt::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'type' => 'owe', 'person_name' => 'Liquidada', 'amount' => 20, 'is_paid' => true,
        ]);
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')->call('openDetails', 'debt_owe')
            ->assertSee('Credor')->assertDontSee('Liquidada');
        Livewire::test(MobileQuickActions::class)->call('openRecord', 'debt', $debt->id)
            ->assertDispatched('mobile-open-recent-debt');
        Livewire::test(DebtHub::class, ['mobileMode' => true])->call('openMobileDebt', $debt->id)
            ->assertDispatched('open-debt-modal')
            ->set('amount', 55)
            ->call('save')->assertHasNoErrors()->assertDispatched('dashboard-record-created');
        $this->assertSame('55.00', $debt->fresh()->amount);
        Livewire::test(DebtHub::class, ['mobileMode' => true])->call('openMobileDebt', $paid->id)->assertNotFound();
        Livewire::test(DebtHub::class, ['mobileMode' => true])->call('openSettleModal', $debt->id)->assertForbidden();
        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        Livewire::test(DebtHub::class, ['mobileMode' => true])->call('openMobileDebt', $debt->id)->assertForbidden();
    }

    public function test_mobile_summary_subscription_lists_match_their_totals(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Assinaturas');
        foreach ([
            ['name' => 'Pessoal ativa', 'paid_by_company' => false, 'status' => 'active'],
            ['name' => 'Empresa ativa', 'paid_by_company' => true, 'status' => 'active'],
            ['name' => 'Pessoal pausada', 'paid_by_company' => false, 'status' => 'paused'],
        ] as $subscription) {
            Subscription::create($subscription + [
                'workspace_id' => $workspace->id, 'user_id' => $user->id,
                'category_id' => $category->id, 'amount' => 10, 'billing_day' => 1, 'cycle' => 'monthly',
            ]);
        }
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->call('openDetails', 'subscription_personal')->assertSee('Pessoal ativa')
            ->assertDontSee('Empresa ativa')->assertDontSee('Pessoal pausada')
            ->call('openDetails', 'subscription_company')->assertSee('Empresa ativa')
            ->assertDontSee('Pessoal ativa')->assertDontSee('Pessoal pausada');
    }

    public function test_mobile_summary_editors_reject_foreign_records_and_viewers(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $other = User::factory()->create();
        $foreignAccount = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $other->id, 'name' => 'Outra conta',
            'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        $ownAccount = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Minha conta',
            'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR', 'include_in_total' => true,
        ]);
        Livewire::test(BancoHub::class, ['mobileMode' => true])
            ->call('openMobileAccount', $foreignAccount->id)->assertNotFound();
        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        Livewire::test(BancoHub::class, ['mobileMode' => true])
            ->call('openMobileAccount', $ownAccount->id)->assertForbidden();
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->assertSee('Consultar conta Minha conta')
            ->call('openReadOnlyRecord', 'bank_account', $ownAccount->id)
            ->assertSee('Saldo registado: 100,00 EUR')
            ->assertSee('Apenas consulta')
            ->call('closeReadOnlyRecord')->assertSet('details', null);
        Livewire::test(MobileAccountSummary::class)->call('loadSummary')
            ->call('openReadOnlyRecord', 'bank_account', $foreignAccount->id)->assertNotFound();
    }

    public function test_mobile_mode_accepts_a_real_livewire_update(): void
    {
        $this->signInWithWorkspace();
        $initial = Livewire::test(MobileQuickActions::class);
        preg_match('/wire:snapshot="([^"]+)"/', $initial->html(), $matches);
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->postJson(route('default-livewire.update'), ['components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'loadAction', 'params' => ['expense']]],
            ]]], ['X-Livewire' => 'true'])
            ->assertOk()
            ->assertJsonPath('components.0.effects.dispatches.0.name', 'open-mobile-expense-picker');

        $this->get(route('dashboard'))->assertRedirect(route('mobile.home'));
        $this->get(route('expenses.pending-scan.preview'))->assertNotFound();
    }

    public function test_mobile_fitness_shortcut_respects_plan_access_and_opens_pricing(): void
    {
        [$user] = $this->signInWithWorkspace();
        $user->forceFill(['plan' => 'free'])->save();

        $this->withSession(['mobile_access_mode' => 'mobile'])
            ->get(route('hub.fitness'))
            ->assertRedirect(route('hub.pricing'));

        $this->get(route('hub.pricing'))->assertOk();

        $user->forceFill(['plan' => 'pro'])->save();
        $this->get(route('hub.fitness'))->assertOk();
    }

    public function test_mobile_shortcut_preferences_apply_after_saving_and_cancel_discards_changes(): void
    {
        [$user] = $this->signInWithWorkspace();

        Livewire::test(MobileShortcutSettings::class)
            ->call('openSettings')
            ->set('shortcuts.expense.label', 'Despesa rápida')
            ->call('move', 'expense', 1)
            ->set('shortcuts.goal.enabled', false)
            ->set('dividerEnabled', false)
            ->call('save')
            ->assertRedirect(route('mobile.home'));

        $saved = $user->fresh()->mobile_shortcuts;
        $this->assertSame('Despesa rápida', $saved['expense']['label']);
        $this->assertGreaterThan($saved['income']['order'], $saved['expense']['order']);
        $this->assertFalse($saved['goal']['enabled']);
        $this->assertFalse($saved['_divider']['enabled']);

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSeeInOrder(['Nova receita', 'Despesa rápida'])
            ->assertDontSee('Novo objetivo');

        Livewire::test(MobileShortcutSettings::class)
            ->call('openSettings')
            ->set('shortcuts.expense.label', 'Descartar')
            ->call('closeSettings')
            ->assertSet('open', false);

        $this->assertSame($saved, $user->fresh()->mobile_shortcuts);
    }

    public function test_mobile_page_can_be_opened_and_selected_on_desktop_for_testing(): void
    {
        $this->signInWithWorkspace();

        $headers = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'];

        $this->withHeaders($headers)
            ->get(route('mobile.home'))
            ->assertOk();

        $this->withHeaders($headers)
            ->post(route('app.launch.choose'), ['mode' => 'mobile'])
            ->assertRedirect(route('mobile.home'));

        $this->withHeaders($headers)
            ->post(route('device.mode'), ['mode' => 'mobile'])
            ->assertRedirect(route('mobile.home'));
    }

    public function test_daily_push_controls_are_inside_the_mobile_account_menu(): void
    {
        $this->signInWithWorkspace();

        $html = $this->get(route('mobile.home'))->assertOk()->getContent();
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($document);

        $this->assertSame(1, $xpath->query('//*[@data-daily-push]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="mobile-account"]//*[@data-daily-push]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="mobile-account"]//*[@data-daily-push-send]')->length);
    }

    public function test_mobile_initial_page_preloads_enabled_quick_actions(): void
    {
        [, $workspace] = $this->signInWithWorkspace();
        $categoryCount = Category::where('workspace_id', $workspace->id)->count();

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('wire:name="mobile-quick-actions"', false)
            ->assertSee('wire:name="expenses"', false)
            ->assertSee('wire:name="expense-form"', false)
            ->assertSee('wire:name="income-hub"', false)
            ->assertDontSee('wire:name="investments-hub"', false)
            ->assertSee('wire:name="goals-hub"', false)
            ->assertSee('wire:name="hub.reminders-hub"', false)
            ->assertDontSee('wire:name="subscription-hub"', false)
            ->assertSee('wire:name="statement-import-hub"', false);

        $this->assertSame($categoryCount, Category::where('workspace_id', $workspace->id)->count());
    }

    public function test_mobile_does_not_preload_disabled_shortcuts_or_for_viewers(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $user->forceFill(['mobile_shortcuts' => [
            'expense' => ['enabled' => false],
            'income' => ['enabled' => false],
            'movements' => ['enabled' => false],
            'goal' => ['enabled' => false],
            'reminder' => ['enabled' => false],
        ]])->save();

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertDontSee('wire:name="expenses"', false)
            ->assertDontSee('wire:name="income-hub"', false)
            ->assertDontSee('wire:name="statement-import-hub"', false)
            ->assertDontSee('wire:name="goals-hub"', false)
            ->assertDontSee('wire:name="hub.reminders-hub"', false);

        $viewer = User::factory()->create(['current_workspace_id' => $workspace->id]);
        $workspace->users()->attach($viewer->id, ['role' => 'viewer']);
        $this->actingAs($viewer)
            ->get(route('mobile.home'))
            ->assertOk()
            ->assertDontSee('wire:name="expenses"', false)
            ->assertDontSee('wire:name="income-hub"', false)
            ->assertDontSee('wire:name="statement-import-hub"', false)
            ->assertDontSee('wire:name="goals-hub"', false)
            ->assertDontSee('wire:name="hub.reminders-hub"', false);
    }

    public function test_mobile_quick_actions_load_only_requested_forms_and_dispatch_their_open_events(): void
    {
        [$user] = $this->signInWithWorkspace();
        $user->forceFill(['mobile_shortcuts' => ['income' => ['enabled' => false]]])->save();

        $actions = Livewire::test(MobileQuickActions::class)
            ->assertSet('loaded.expense', true)
            ->dispatch('mobile-load-action', action: 'expense')
            ->assertSet('loaded.expense', true)
            ->assertSee('wire:name="expenses"', false)
            ->assertSee('wire:name="expense-form"', false)
            ->assertDontSee('wire:name="income-hub"', false)
            ->assertDispatched('open-mobile-expense-picker')
            ->dispatch('mobile-load-action', action: 'income', rect: ['left' => 16, 'top' => 20, 'bottom' => 120])
            ->assertSet('loaded.income', true)
            ->assertSee('wire:name="income-hub"', false)
            ->assertDispatched('open-mobile-income-menu', rect: ['left' => 16, 'top' => 20, 'bottom' => 120]);

        foreach ([
            'bank' => ['open-mobile-bank-shortcut', 'banco-hub'],
            'statement' => ['open-mobile-statement-import', 'statement-import-hub'],
            'investment-upload' => ['open-mobile-investment-upload', 'investments-hub'],
            'goal' => ['open-mobile-goal-create', 'goals-hub'],
            'reminder' => ['open-mobile-reminder-create', 'hub.reminders-hub'],
            'subscription' => ['open-mobile-subscription-create', 'subscription-hub'],
        ] as $action => [$event, $component]) {
            $actions->dispatch('mobile-load-action', action: $action)
                ->assertSee('wire:name="'.$component.'"', false)
                ->assertDispatched($event);
        }

        $actions->dispatch('mobile-load-action', action: 'investment-create')
            ->assertDispatched('open-mobile-investment-create');

        $actions->assertSet('loaded.investment', true)
            ->assertSet('loaded.statement', true)
            ->assertSet('loaded.goal', true)
            ->assertSet('loaded.reminder', true)
            ->assertSet('loaded.subscription', true);
    }

    public function test_dashboard_quick_create_saves_extra_income_and_offers_its_page(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();

        Livewire::test(IncomeHub::class, ['dashboardMode' => true])
            ->dispatch('dashboard-income-create')
            ->assertSet('showExtraModal', true)
            ->assertSee('Receita Extra')
            ->assertSee('Associar ao contrato')
            ->assertSee('Onde entra este valor?')
            ->set('description', 'Trabalho extra')
            ->set('amount', '120')
            ->set('received_at', '2026-11-12')
            ->set('tax_estimate', '15')
            ->set('notes', 'Cliente de teste')
            ->call('saveExtra')
            ->assertSet('showExtraModal', false)
            ->assertDispatched('dashboard-record-created')
            ->assertDispatched('toast')
            ->assertDispatched('dashboard-quick-create-saved');

        $income = Income::where('workspace_id', $workspace->id)->firstOrFail();
        $this->assertSame('Trabalho extra', $income->description);
        $this->assertSame('Extra', $income->type);
        $this->assertSame(15.0, (float) $income->tax_estimate);
        $this->assertNull($income->bank_account_id);
    }

    public function test_mobile_extra_income_tabs_open_existing_bonus_and_service_flows(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $salary = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Empresa', 'amount' => 1000, 'day_of_month' => 25,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1500, 'service_unit_price' => 25],
        ]);
        $hub = Livewire::test(IncomeHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('dashboard-income-create')
            ->assertSee('Prémios')->assertSee('Serviços extra')->assertSee('Subsídios')
            ->call('selectExtraTab', 'service')
            ->assertSee('Contrato do serviço extra')
            ->call('saveExtra')->assertHasErrors(['extraSalaryId' => 'required'])
            ->set('extraSalaryId', $salary->id)
            ->assertSet('serviceUnitAmount', 25)
            ->set('description', 'Turnos extra')
            ->set('serviceQuantity', 2)
            ->call('saveExtra')->assertHasNoErrors();
        $this->assertDatabaseHas('incomes', [
            'salary_recurring_income_id' => $salary->id, 'salary_income_type' => 'service',
            'description' => 'Turnos extra', 'amount' => 50, 'added_to_salary' => true,
        ]);

        $hub->dispatch('dashboard-income-create')
            ->call('selectExtraTab', 'bonus')
            ->assertSet('showExtraModal', false)
            ->assertDispatched('modal-close-receita-extra')
            ->assertSet('showCalendarBonusContractPicker', true)
            ->call('openCalendarBonusForContract', $salary->id)
            ->assertSet('showSalaryBonusModal', true);
    }

    public function test_mobile_manual_allowance_is_recorded_once_and_prevents_automatic_duplicate(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-26 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $account = BankAccount::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Conta', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Empresa', 'amount' => 1000, 'day_of_month' => 25,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1500, 'annual_payments' => 14, 'christmas_allowance_payment_month_day' => '12-25',
                'annual_allowance_deleted' => ['2026' => ['christmas_allowance' => true]]],
        ]);
        $hub = Livewire::test(IncomeHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('dashboard-income-create')
            ->call('selectExtraTab', 'allowance')
            ->assertSee('Tipo de subsídio')
            ->set('manualAllowanceSalaryId', $salary->id)
            ->set('manualAllowanceType', 'christmas_allowance')
            ->set('manualAllowanceAmount', '250.50')
            ->set('manualAllowanceDate', '2026-12-20')
            ->set('manualAllowanceDestination', 'bank:'.$account->id)
            ->call('saveManualAllowance')
            ->assertHasNoErrors()
            ->assertSet('showExtraModal', false)
            ->assertDispatched('dashboard-record-created');
        $income = Income::where('salary_recurring_income_id', $salary->id)->firstOrFail();
        $this->assertSame('christmas_allowance', $income->salary_income_type);
        $this->assertFalse($income->bank_balance_posted);
        $this->assertSame(350.5, (float) $account->fresh()->current_balance);
        $this->assertSame($income->id, $salary->fresh()->metadata['annual_allowance_records']['2026']['christmas_allowance']);
        $this->assertArrayNotHasKey('christmas_allowance', $salary->fresh()->metadata['annual_allowance_deleted']['2026']);
        $this->assertSame(0, app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary));

        $hub->dispatch('dashboard-income-create')
            ->call('selectExtraTab', 'allowance')
            ->set('manualAllowanceSalaryId', $salary->id)
            ->set('manualAllowanceType', 'christmas_allowance')
            ->set('manualAllowanceAmount', '250.50')
            ->set('manualAllowanceDate', '2026-12-21')
            ->call('saveManualAllowance')
            ->assertHasErrors(['manualAllowanceType'])
            ->assertSee('Já existe um subsídio deste tipo');
        $this->assertSame(1, Income::where('salary_recurring_income_id', $salary->id)->count());
        $this->assertSame(350.5, (float) $account->fresh()->current_balance);

        $metadata = $salary->fresh()->metadata;
        unset($metadata['annual_allowance_records']['2026']['christmas_allowance']);
        $salary->update(['metadata' => $metadata]);
        $hub->call('saveManualAllowance')->assertHasErrors(['manualAllowanceType']);
        $this->assertSame(1, Income::where('salary_recurring_income_id', $salary->id)->count());

        $hub->call('openSalaryIncomeHistory', $salary->id, 'allowances')
            ->call('editAnnualAllowance', $income->id)
            ->set('annualAllowanceAmount', '300')
            ->call('saveAnnualAllowance')->assertHasNoErrors();
        $this->assertSame(400.0, (float) $account->fresh()->current_balance);
        $hub->call('deleteAnnualAllowance', $income->id);
        $this->assertSame(100.0, (float) $account->fresh()->current_balance);
        $this->assertSame(0, app(SalaryPaymentAutomationService::class)->processAnnualAllowances($salary));
    }

    public function test_mobile_extra_tabs_require_contract_and_reject_invalid_allowances(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $hub = Livewire::test(IncomeHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('dashboard-income-create')
            ->call('selectExtraTab', 'bonus')
            ->assertSet('showExtraModal', true)
            ->assertDispatched('toast')
            ->call('selectExtraTab', 'allowance')
            ->assertSee('Regista primeiro um contrato de emprego.')
            ->set('manualAllowanceAmount', '10')
            ->set('manualAllowanceDate', now()->addDay()->toDateString())
            ->call('saveManualAllowance')
            ->assertHasErrors(['manualAllowanceSalaryId', 'manualAllowanceDate']);
        $user->workspaces()->syncWithoutDetaching([$workspace->id => ['role' => 'viewer']]);
        $hub->call('saveManualAllowance')->assertForbidden();
    }

    public function test_mobile_manual_allowance_respects_statement_balance_and_account_ownership(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-26 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $account = BankAccount::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Conta', 'type' => 'corrente', 'balance' => 100, 'currency' => 'EUR',
            'statement_available_balance' => 500, 'statement_base_balance' => 100,
            'statement_balance_date' => '2026-12-20', 'statement_balance_recorded_at' => '2026-12-20 12:00:00',
            'statement_income_watermark' => 0, 'statement_expense_watermark' => 0,
        ]);
        $otherAccount = BankAccount::create([
            'user_id' => User::factory()->create()->id, 'workspace_id' => $workspace->id,
            'name' => 'Outra conta', 'type' => 'corrente', 'balance' => 0, 'currency' => 'EUR',
        ]);
        $salary = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'description' => 'Empresa', 'amount' => 1000, 'day_of_month' => 25,
            'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['salary_gross' => 1500],
        ]);
        $hub = Livewire::test(IncomeHub::class, ['dashboardMode' => true, 'mobileMode' => true])
            ->dispatch('dashboard-income-create')->call('selectExtraTab', 'allowance')
            ->set('manualAllowanceSalaryId', $salary->id)
            ->set('manualAllowanceAmount', '250')
            ->set('manualAllowanceDate', '2026-12-15')
            ->set('manualAllowanceDestination', 'bank:'.$otherAccount->id)
            ->call('saveManualAllowance')->assertHasErrors(['manualAllowanceDestination'])
            ->set('manualAllowanceDestination', 'bank:'.$account->id)
            ->call('saveManualAllowance')->assertHasNoErrors();
        $this->assertSame(500.0, (float) $account->fresh()->current_balance);

        $hub->dispatch('dashboard-income-create')->call('selectExtraTab', 'allowance')
            ->set('manualAllowanceSalaryId', $salary->id)
            ->set('manualAllowanceType', 'christmas_allowance')
            ->set('manualAllowanceAmount', '125')
            ->set('manualAllowanceDate', '2026-12-21')
            ->set('manualAllowanceDestination', 'bank:'.$account->id)
            ->call('saveManualAllowance')->assertHasNoErrors();
        $this->assertSame(625.0, (float) $account->fresh()->current_balance);
    }

    public function test_dashboard_expense_modal_stays_on_dashboard_and_offers_category_page(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Alimentação');

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openDashboardCreate')
            ->set('category_id', $category->id)
            ->set('amount', '18,50')
            ->set('description', 'Almoço')
            ->set('spent_at', '2026-11-12')
            ->call('save')
            ->assertSet('modalOpen', false)
            ->assertDispatched('dashboard-record-created')
            ->assertDispatched('toast');

        $expense = Expense::where('workspace_id', $workspace->id)->firstOrFail();
        $this->assertSame('Almoço', $expense->description);
        $this->assertSame(18.5, (float) $expense->amount);
        $this->assertSame($category->id, $expense->category_id);
    }

    public function test_dashboard_expense_picker_shows_scanner_and_opens_manual_form_without_navigation(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Alimentação');

        Livewire::test(Expenses::class, ['dashboardMode' => true])
            ->assertSee('Scanner de fatura')
            ->assertSee('Escolher categoria')
            ->assertSee($category->name)
            ->assertDontSee('Todas as Despesas')
            ->call('selectCategory', $category->id)
            ->assertDispatched('dashboard-expense-category-selected');

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->dispatch('dashboard-expense-category-selected', categoryId: $category->id)
            ->assertSet('category_id', $category->id)
            ->assertSet('modalOpen', true)
            ->assertDispatched('dashboard-expense-category-form-opened');
    }

    public function test_direct_category_open_preserves_fields_date_and_authorization(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Transportes');
        $category->fields()->create([
            'label' => 'Matrícula',
            'key' => 'matricula',
            'type' => 'text',
            'required' => true,
            'order' => 1,
        ]);
        $hidden = $this->createCategory($user, $workspace, 'Categoria escondida');
        $hidden->update(['hidden_from_sidebar' => true]);

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openDashboardCategoryCreate', $category->id, '2026-11-13')
            ->assertSet('category_id', $category->id)
            ->assertSet('spent_at', '2026-11-13')
            ->assertSee('Matrícula')
            ->assertDispatched('dashboard-expense-category-form-opened')
            ->set('amount', '25')
            ->set('fieldValues.matricula', 'AA-00-AA')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('AA-00-AA', Expense::where('category_id', $category->id)->firstOrFail()->metadata['matricula']);

        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openDashboardCategoryCreate', $hidden->id)
            ->assertNotFound();

        $viewer = User::factory()->create(['current_workspace_id' => $workspace->id]);
        $workspace->users()->attach($viewer->id, ['role' => 'viewer']);
        $this->actingAs($viewer);
        Livewire::test(ExpenseForm::class, ['dashboardMode' => true])
            ->call('openDashboardCategoryCreate', $category->id)
            ->assertForbidden();
    }

    public function test_expense_scanner_shows_remaining_time_while_analysis_is_queued(): void
    {
        $this->signInWithWorkspace();

        Livewire::test(Expenses::class, ['dashboardMode' => true])
            ->set('isScanningInvoice', true)
            ->set('invoiceScanId', (string) \Illuminate\Support\Str::uuid())
            ->set('invoiceScanStartedAt', now()->timestamp)
            ->assertSee('Tempo máximo de espera:')
            ->assertSee('formatScanTime(scanTimeoutRemaining)')
            ->assertDontSee('A análise foi submetida e está a aguardar a resposta.');
    }

    public function test_dashboard_expense_category_picker_matches_sidebar_visibility(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $this->createCategory($user, $workspace, 'Categoria visível');
        $hiddenCategory = $this->createCategory($user, $workspace, 'Categoria escondida');
        $hiddenCategory->update(['hidden_from_sidebar' => true]);
        $otherCategory = $this->createCategory($user, $workspace, 'Outros');
        $otherCategory->update(['hidden_from_sidebar' => true]);

        Livewire::test(Expenses::class, ['dashboardMode' => true])
            ->assertSeeInOrder(['Categoria visível', 'Outros'])
            ->assertDontSee('Categoria escondida');
    }

    public function test_dashboard_meal_card_summary_deducts_and_lists_meal_card_expenses(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(10));
        [$user, $workspace] = $this->signInWithWorkspace();
        $category = $this->createCategory($user, $workspace, 'Alimentação');
        $cardValueEnteredAt = now()->startOfMonth()->addDays(3);

        $contract = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Contrato de trabalho',
            'amount' => 1900,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'contract_status' => 'active',
                'start_date' => now()->startOfMonth()->toDateString(),
                'meal_allowance_destination' => 'meal_card',
                'calculated_sa' => 230.12,
                'meal_allowance' => 10.46,
                'working_days' => 22,
            ],
        ]);

        $mealCardAllowance = RecurringIncome::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'description' => 'Subsídio de alimentação (cartão)',
            'amount' => 230.12,
            'day_of_month' => 25,
            'is_active' => true,
            'source' => 'emprego',
            'frequency' => 'mensal',
            'metadata' => [
                'income_type' => 'meal_card_allowance',
                'linked_salary_id' => $contract->id,
            ],
        ]);
        $mealCardAllowance->forceFill([
            'created_at' => $cardValueEnteredAt,
            'updated_at' => $cardValueEnteredAt,
        ])->saveQuietly();
        $contract->metadata = array_merge($contract->metadata, ['meal_card_income_id' => $mealCardAllowance->id]);
        $contract->save();

        SalaryPayment::create([
            'recurring_income_id' => $contract->id,
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'payment_month' => now()->month,
            'payment_year' => now()->year,
            'meal_allowance' => 230.12,
            'paid_at' => now()->subDay()->toDateString(),
            'status' => 'paid',
        ]);

        DailyMealAllowance::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'recurring_income_id' => $contract->id,
            'allowance_date' => now()->toDateString(),
            'expected_amount' => 10.46,
            'received_amount' => 0,
            'notes' => 'Não recebido',
        ]);

        $olderMealCardExpense = Expense::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'amount' => 99,
            'description' => 'Despesa anterior ao cartão',
            'spent_at' => $cardValueEnteredAt->toDateString(),
            'metadata' => ['payment_source' => 'meal_card'],
        ]);

        $expense = Expense::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'amount' => 12.50,
            'description' => 'Compra no cartão',
            'spent_at' => now()->toDateString(),
            'metadata' => ['payment_source' => 'meal_card'],
        ]);

        $bankAccount = BankAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Conta corrente',
            'bank_name' => 'Banco de teste',
            'type' => 'corrente',
            'balance' => 500,
            'currency' => 'EUR',
            'include_in_total' => true,
        ]);
        $bankAccount->forceFill([
            'created_at' => $cardValueEnteredAt,
            'updated_at' => $cardValueEnteredAt,
        ])->saveQuietly();
        Expense::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'bank_account_id' => $bankAccount->id,
            'amount' => 20,
            'description' => 'Despesa bancária anterior',
            'spent_at' => $cardValueEnteredAt->toDateString(),
        ]);
        $bankExpense = Expense::create([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
            'category_id' => $category->id,
            'bank_account_id' => $bankAccount->id,
            'amount' => 30,
            'description' => 'Despesa bancária posterior',
            'spent_at' => now()->toDateString(),
        ]);

        Livewire::test(Dashboard::class)
            ->assertSee('Saldo estimado')
            ->assertSee('Saldo estimado no cartão')
            ->assertSee('207,16 €')
            ->assertSee('450,00 €')
            ->assertSee('Histórico do subsídio de alimentação')
            ->assertDontSee('Histórico de pagamentos salariais')
            ->assertDontSee('Despesas pagas com o cartão')
            ->assertSee('Compra no cartão')
            ->assertDontSee(route('hub.category', ['slug' => 'alimentacao', 'open_expense' => $olderMealCardExpense->id]))
            ->assertSee('Pago')
            ->assertSee('+ 230,12 €')
            ->assertSee('12,50 €')
            ->assertSee(route('hub.category', ['slug' => 'alimentacao', 'open_expense' => $expense->id]))
            ->assertSee(route('hub.category', ['slug' => 'alimentacao', 'open_expense' => $bankExpense->id]));
    }

    public function test_dashboard_bank_card_uses_recorded_movements_without_salary_forecasts_or_duplicate_credits(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $category = $this->createCategory($user, $workspace, 'Despesas');
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta corrente',
            'bank_name' => 'Santander', 'type' => 'corrente', 'balance' => 500,
            'currency' => 'EUR', 'include_in_total' => true,
        ]);
        $contract = RecurringIncome::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Salário', 'amount' => 800, 'day_of_month' => 26, 'is_active' => true,
            'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['start_date' => '2026-11-01'],
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
            'bank_account_id' => $account->id, 'payment_month' => 12, 'payment_year' => 2026,
            'net_received' => 800, 'status' => 'pending',
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
            'bank_account_id' => $account->id, 'payment_month' => 11, 'payment_year' => 2026,
            'net_received' => 100, 'bank_balance_amount' => 100, 'paid_at' => '2026-11-26', 'status' => 'paid',
            'meal_allowance_destination' => 'bank', 'meal_allowance_bank_account_id' => $account->id,
            'meal_allowance_bank_balance_amount' => 25,
        ]);
        $posted = Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'salary_recurring_income_id' => $contract->id, 'salary_income_type' => 'christmas_allowance',
            'description' => 'Subsídio já lançado', 'amount' => 125, 'received_at' => '2026-12-02',
        ]);
        $posted->forceFill(['bank_balance_posted' => true])->save();
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Receita registada', 'amount' => 20, 'received_at' => '2026-12-10',
        ]);
        Expense::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'category_id' => $category->id, 'description' => 'Despesa registada', 'amount' => 30, 'spent_at' => '2026-12-10',
        ]);
        $this->assertSame(490.0, $account->fresh()->current_balance);

        $contract->update(['day_of_month' => 5]);
        $otherAccount = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Outra conta',
            'bank_name' => 'Outro banco', 'type' => 'corrente', 'balance' => 9999,
            'currency' => 'EUR', 'include_in_total' => true,
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
            'bank_account_id' => $otherAccount->id, 'payment_month' => 10, 'payment_year' => 2026,
            'net_received' => 200, 'bank_balance_amount' => 200, 'paid_at' => '2026-10-26', 'status' => 'paid',
            'meal_allowance_destination' => 'bank', 'meal_allowance_bank_account_id' => $account->id,
            'meal_allowance_bank_balance_amount' => 5,
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
            'bank_account_id' => $account->id, 'payment_month' => 9, 'payment_year' => 2026,
            'net_received' => 55, 'meal_allowance' => 10, 'paid_at' => '2026-09-26', 'status' => 'paid',
        ]);
        SalaryPayment::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'recurring_income_id' => $contract->id,
            'bank_account_id' => $account->id, 'payment_month' => 1, 'payment_year' => 2027,
            'net_received' => 999, 'bank_balance_amount' => 999, 'paid_at' => '2027-01-26', 'status' => 'paid',
        ]);
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $otherAccount->id,
            'description' => 'Outra receita', 'amount' => 100, 'received_at' => '2026-12-10',
        ]);
        foreach ([
            ['from_account_id' => $otherAccount->id, 'to_account_id' => $account->id, 'description' => 'Transferência recebida', 'status' => 'completed', 'transferred_at' => '2026-12-04'],
            ['from_account_id' => $account->id, 'to_account_id' => $otherAccount->id, 'description' => 'Transferência enviada', 'status' => 'completed', 'transferred_at' => '2026-12-05'],
            ['from_account_id' => $account->id, 'to_account_id' => $otherAccount->id, 'description' => 'Transferência pendente', 'status' => 'pending', 'transferred_at' => '2026-12-06'],
            ['from_account_id' => $account->id, 'to_account_id' => $otherAccount->id, 'description' => 'Transferência futura', 'status' => 'completed', 'transferred_at' => '2026-12-11'],
        ] as $transfer) {
            BankTransfer::create(array_merge([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'amount' => 12,
            ], $transfer));
        }
        Income::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'description' => 'Receita futura', 'amount' => 70, 'received_at' => '2026-12-11',
        ]);
        Expense::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
            'category_id' => $category->id, 'description' => 'Despesa futura', 'amount' => 40, 'spent_at' => '2026-12-11',
        ]);

        $dashboard = Livewire::test(Dashboard::class);
        $this->assertSame(490.0, $dashboard->viewData('dashboardBankCardBalance'));
        $this->assertSame(20.0, $dashboard->viewData('dashboardBankCardIncome'));
        $this->assertSame(30.0, $dashboard->viewData('dashboardBankCardExpense'));
        $movements = $dashboard->viewData('dashboardBankCardMovements');
        $this->assertSame(9, $movements->count());
        $this->assertSame(100.0, $movements->firstWhere('title', 'Salário — Salário')['amount']);
        $this->assertSame(25.0, $movements->firstWhere('title', 'Subsídio de alimentação — Salário')['amount']);
        $this->assertTrue($movements->contains(fn ($movement) => $movement['title'] === 'Subsídio de alimentação — Salário' && $movement['amount'] === 5.0));
        $this->assertTrue($movements->contains(fn ($movement) => $movement['title'] === 'Salário — Salário' && $movement['amount'] === 55.0 && str_contains($movement['detail'], 'lançamento no saldo não confirmado')));
        $this->assertFalse($movements->contains(fn ($movement) => $movement['title'] === 'Salário — Salário' && in_array($movement['amount'], [200.0, 999.0], true)));
        $this->assertSame('in', $movements->firstWhere('title', 'Transferência recebida')['direction']);
        $this->assertSame('out', $movements->firstWhere('title', 'Transferência enviada')['direction']);
        $this->assertSame('2026-12-10', $movements->first()['date']->toDateString());
        $this->assertFalse($movements->contains('title', 'Receita futura'));
        $this->assertFalse($movements->contains('title', 'Despesa futura'));
        $this->assertFalse($movements->contains('title', 'Transferência pendente'));
        $this->assertFalse($movements->contains('title', 'Transferência futura'));
        $this->assertFalse($movements->contains('title', 'Outra receita'));
        $dashboard->assertSee('Já incluída no saldo da conta')
            ->assertDontSee('Salário líquido incluído')
            ->set('dashboardSelectedMonth', '2026-11');
        $this->assertSame(490.0, $dashboard->viewData('dashboardBankCardBalance'));
        $this->assertSame(9, $dashboard->viewData('dashboardBankCardMovements')->count());
    }

    public function test_dashboard_bank_history_does_not_limit_the_number_of_movements(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-10 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $account = BankAccount::create([
            'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Conta corrente',
            'bank_name' => 'Santander', 'type' => 'corrente', 'balance' => 500,
            'currency' => 'EUR', 'include_in_total' => true,
        ]);
        for ($i = 1; $i <= 31; $i++) {
            Income::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'bank_account_id' => $account->id,
                'description' => 'Receita '.$i, 'amount' => 1, 'received_at' => '2026-11-01',
            ]);
        }

        $dashboard = Livewire::test(Dashboard::class);
        $this->assertCount(31, $dashboard->viewData('dashboardBankCardMovements'));
        $dashboard->assertSee('Receita 1');
    }

    public function test_dashboard_meal_card_matches_income_page_confirmed_loads_and_projection(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace();
        $workspace->update(['type' => 'personal']);
        $contract = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Contrato ativo',
            'amount' => 1000, 'day_of_month' => 26, 'is_active' => true, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['meal_allowance_destination' => 'meal_card', 'calculated_sa' => 230.12, 'start_date' => '2026-11-16'],
        ]);
        $ended = RecurringIncome::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Contrato terminado',
            'amount' => 900, 'day_of_month' => 26, 'is_active' => false, 'source' => 'emprego', 'frequency' => 'mensal',
            'metadata' => ['contract_status' => 'ended', 'meal_allowance_destination' => 'bank', 'calculated_sa' => 100],
        ]);
        $payment = SalaryPayment::create([
            'recurring_income_id' => $contract->id, 'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'payment_year' => 2026, 'payment_month' => 11, 'meal_allowance' => 120,
            'meal_allowance_destination' => 'meal_card', 'paid_at' => '2026-11-26', 'status' => 'paid',
        ]);
        SalaryPayment::create([
            'recurring_income_id' => $ended->id, 'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'payment_year' => 2026, 'payment_month' => 10, 'meal_allowance' => 80,
            'meal_allowance_destination' => 'meal_card', 'paid_at' => '2026-10-26', 'status' => 'paid',
        ]);
        SalaryPayment::create([
            'recurring_income_id' => $contract->id, 'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'payment_year' => 2026, 'payment_month' => 12, 'meal_allowance' => 209.20,
            'meal_allowance_destination' => 'meal_card', 'status' => 'pending',
        ]);
        SalaryPayment::create([
            'recurring_income_id' => $contract->id, 'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'payment_year' => 2026, 'payment_month' => 9, 'meal_allowance' => 50,
            'meal_allowance_destination' => 'bank', 'paid_at' => '2026-09-26', 'status' => 'paid',
        ]);

        $income = Livewire::test(IncomeHub::class);
        $dashboard = Livewire::test(Dashboard::class);
        $this->assertSame(200.0, (float) $income->viewData('receivedMealAllowanceTotal'));
        $this->assertSame((float) $income->viewData('receivedMealAllowanceTotal'), (float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'));
        $this->assertSame((float) $income->viewData('projectedMealAllowanceTotal'), (float) $dashboard->viewData('dashboardConfiguredMealAllowance'));
        $dashboard->assertSee('Carregado até à data')->assertSee('200,00')->assertSee('2 531,32 €');
        $this->assertCount(2, $dashboard->viewData('dashboardReceivedMealCardPayments'));
        $this->assertEmpty($dashboard->viewData('dashboardMealCardHistory')->where('type', 'payment'));

        $dashboard->set('dashboardPeriodType', 'year')->set('dashboardSelectedYear', '2025');
        $this->assertSame(200.0, (float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'));

        $payment->update(['meal_allowance' => 150]);
        $income->call('$refresh');
        $dashboard->call('$refresh');
        $this->assertSame(230.0, (float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'));
        $this->assertSame((float) $income->viewData('receivedMealAllowanceTotal'), (float) $dashboard->viewData('dashboardReceivedMealAllowanceTotal'));
    }

    public function test_investment_summary_refreshes_available_prices_and_reports_partial_updates(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $workspace->update(['type' => 'personal']);
        Http::fake(['api.coingecko.com/*' => Http::response(['bitcoin' => ['eur' => 150]]), '*' => Http::response([])]);

        $bitcoin = Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Bitcoin',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 2, 'average_price' => 80, 'current_price' => 100,
        ]);
        Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Manual',
            'type' => 'Outro', 'quantity' => 1, 'average_price' => 10, 'current_price' => 10,
        ]);
        $otherUser = User::factory()->create();
        $otherInvestment = Investment::withoutEvents(fn () => Investment::create([
            'user_id' => $otherUser->id, 'workspace_id' => $workspace->id, 'name' => 'Outro utilizador',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 70, 'current_price' => 90,
        ]));

        $dashboard = Livewire::test(Dashboard::class);
        preg_match('/<section[^>]*id="dashboard-investimentos".*?<\/section>/s', $dashboard->html(), $section);
        $this->assertNotEmpty($section);
        $this->assertStringContainsString('wire:click="refreshInvestmentPrices"', $section[0]);
        $this->assertStringContainsString('Atualizar preços', $section[0]);

        $dashboard->call('refreshInvestmentPrices')
            ->assertSee('1 ativo atualizado.')
            ->assertSee('1 ativo não pôde ser atualizado.')
            ->assertSee('310,00')
            ->assertDispatched('dashboard-investments-updated');
        $this->assertSame(150.0, $bitcoin->fresh()->current_price);
        $this->assertSame(90.0, Investment::withoutGlobalScopes()->findOrFail($otherInvestment->id)->current_price);
    }

    public function test_investment_summary_reports_when_no_quotes_are_available(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $workspace->update(['type' => 'personal']);
        Http::fake(['*' => Http::response([], 503)]);
        $bitcoin = Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Bitcoin',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 80, 'current_price' => 100,
        ]);

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('Nenhuma cotação foi atualizada.')
            ->assertSet('investmentRefreshFailed', true);
        $this->assertSame(100.0, $bitcoin->fresh()->current_price);
    }

    public function test_investment_summary_updates_cached_values_even_if_refresh_fails(): void
    {
        [$user, $workspace] = $this->signInWithWorkspace();
        $investment = Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Ativo',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 80, 'current_price' => 100,
        ]);
        $this->mock(InvestmentsHub::class)->shouldReceive('refreshPrices')->once()->with(true)->andReturnUsing(function () use ($investment) {
            $investment->update(['current_price' => 150]);

            return false;
        });

        Livewire::test(Dashboard::class)
            ->assertSee('100,00')
            ->call('refreshInvestmentPrices')
            ->assertSee('Não foi possível concluir a atualização.')
            ->assertSee('150,00')
            ->assertDispatched('dashboard-investments-updated');
    }

    public function test_investment_summary_updates_due_certificates_and_keeps_current_certificates_unchanged(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        $otherUser = User::factory()->create();
        $otherWorkspace = Workspace::factory()->create(['owner_id' => $otherUser->id]);
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $workspace->update(['type' => 'personal']);
        Http::fake([
            'igcp-aforro.primor.me/*' => Http::response([
                'generatedAt' => now()->toIso8601String(),
                'series' => ['E' => ['monthlyBaseRates' => [['month' => '2026-08', 'basePct' => 2]]]],
            ]),
            'api.coingecko.com/*' => Http::response(['bitcoin' => ['eur' => 150]]),
            '*' => Http::response([]),
        ]);
        Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Bitcoin',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 80, 'current_price' => 100,
        ]);
        $due = $this->createAforroCertificate($user, $workspace, ['valuation_date' => '2026-10-01', 'capitalization_date' => '2026-11-01']);
        $current = $this->createAforroCertificate($user, $workspace, ['valuation_date' => '2026-10-01', 'capitalization_date' => '2027-01-01']);
        $otherPersonal = Investment::withoutEvents(fn () => $this->createAforroCertificate($otherUser, $workspace, ['capitalization_date' => '2026-11-01']));
        $otherWorkspaceAsset = Investment::withoutEvents(fn () => $this->createAforroCertificate($otherUser, $otherWorkspace, ['capitalization_date' => '2026-11-01']));

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('2 ativos atualizados.')
            ->assertSee('1 ativo sem alterações pendentes.')
            ->assertSet('investmentRefreshFailed', false);

        $this->assertSame(1.0036, $due->fresh()->current_price);
        $this->assertSame('2027-02-01', $due->fresh()->capitalization_date->toDateString());
        $this->assertSame(1.0, $current->fresh()->current_price);
        $this->assertSame(1.0, Investment::withoutGlobalScopes()->findOrFail($otherPersonal->id)->current_price);
        $this->assertSame(1.0, Investment::withoutGlobalScopes()->findOrFail($otherWorkspaceAsset->id)->current_price);
        $this->assertSame(1, InvestmentIncome::count());
    }

    public function test_investment_summary_updates_overdue_certificates_only_as_far_as_available_rates_allow(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $certificate = $this->createAforroCertificate($user, $workspace, ['capitalization_date' => '2026-05-01']);
        $rates = [
            ['month' => '2026-02', 'basePct' => 2],
            ['month' => '2026-05', 'basePct' => 2],
        ];
        Http::fake(function () use (&$rates) {
            return Http::response(['generatedAt' => now()->toIso8601String(), 'series' => ['E' => ['monthlyBaseRates' => $rates]]]);
        });

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('1 ativo atualizado parcialmente por falta de dados.')
            ->assertSet('investmentRefreshFailed', true);
        $this->assertSame(2, InvestmentIncome::where('investment_id', $certificate->id)->count());
        $this->assertSame('2026-11-01', $certificate->fresh()->capitalization_date->toDateString());

        $rates[] = ['month' => '2026-08', 'basePct' => 2];
        $dashboard = Livewire::test(Dashboard::class)->call('refreshInvestmentPrices');
        $dashboard->assertSee('1 ativo atualizado.')->assertSet('investmentRefreshFailed', false);
        $dashboard->call('refreshInvestmentPrices')->assertSee('1 ativo sem alterações pendentes.');
        $this->assertSame(3, InvestmentIncome::where('investment_id', $certificate->id)->count());
        $this->assertSame('2027-02-01', $certificate->fresh()->capitalization_date->toDateString());
    }

    public function test_investment_summary_reports_stale_rates_without_blocking_other_assets(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $certificate = $this->createAforroCertificate($user, $workspace, ['capitalization_date' => '2026-11-01']);
        $this->createAforroCertificate($user, $workspace, ['capitalization_date' => null]);
        Http::fake([
            'igcp-aforro.primor.me/*' => Http::response([
                'generatedAt' => now()->subDays(61)->toIso8601String(),
                'series' => ['E' => ['monthlyBaseRates' => [['month' => '2026-08', 'basePct' => 2]]]],
            ]),
            'api.coingecko.com/*' => Http::response(['bitcoin' => ['eur' => 150]]),
            '*' => Http::response([]),
        ]);
        Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Bitcoin',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 80, 'current_price' => 100,
        ]);

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('1 ativo atualizado.')
            ->assertSee('2 ativos não puderam ser atualizados.')
            ->assertSet('investmentRefreshFailed', true);
        $this->assertSame(1.0, $certificate->fresh()->current_price);
        $this->assertSame(0, InvestmentIncome::count());
    }

    public function test_investment_summary_refuses_invalid_rates_and_never_uses_the_generic_calculator_for_series_e(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $imported = $this->createAforroCertificate($user, $workspace, ['capitalization_date' => '2026-11-01', 'interest_rate' => 3]);
        $manual = $this->createAforroCertificate($user, $workspace, ['broker' => 'Outro', 'capitalization_date' => '2026-11-01', 'interest_rate' => 3]);
        Http::fake(['*' => Http::response([
            'generatedAt' => now()->toIso8601String(),
            'series' => ['E' => ['monthlyBaseRates' => [['month' => '2026-08', 'basePct' => 'inválido']]]],
        ])]);

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('Nenhuma cotação foi atualizada.')
            ->assertSet('investmentRefreshFailed', true);
        $this->assertSame(1.0, $imported->fresh()->current_price);
        $this->assertSame(1.0, $manual->fresh()->current_price);
        $this->assertSame(0, InvestmentIncome::count());
    }

    public function test_investment_summary_reports_unavailable_rate_provider_without_blocking_market_quotes(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $certificate = $this->createAforroCertificate($user, $workspace, ['capitalization_date' => '2026-11-01']);
        Investment::create([
            'user_id' => $user->id, 'workspace_id' => $workspace->id, 'name' => 'Bitcoin',
            'symbol' => 'BTC', 'type' => 'Cripto', 'quantity' => 1, 'average_price' => 80, 'current_price' => 100,
        ]);
        Http::fake([
            'igcp-aforro.primor.me/*' => Http::response([], 503),
            'api.coingecko.com/*' => Http::response(['bitcoin' => ['eur' => 150]]),
            '*' => Http::response([]),
        ]);

        Livewire::test(Dashboard::class)
            ->call('refreshInvestmentPrices')
            ->assertSee('1 ativo atualizado.')
            ->assertSee('1 ativo não pôde ser atualizado.')
            ->assertSet('investmentRefreshFailed', true);
        $this->assertSame(1.0, $certificate->fresh()->current_price);
        $this->assertSame(0, InvestmentIncome::count());
    }

    public function test_certificates_without_due_capitalization_do_not_request_rates_and_inconsistent_dates_are_rejected(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-13 12:00:00'));
        [$user, $workspace] = $this->signInWithWorkspace(false);
        $this->createAforroCertificate($user, $workspace, [
            'valuation_date' => '2026-10-01', 'capitalization_date' => '2027-01-01',
        ]);
        $inconsistent = $this->createAforroCertificate($user, $workspace, [
            'valuation_date' => '2026-11-02', 'capitalization_date' => '2026-11-01',
        ]);
        Http::fake();

        $result = app(AforroNetSeriesEUpdater::class)->runForWorkspace($workspace, $user);

        $this->assertSame(['updated' => 0, 'current' => 1, 'partial' => 0, 'unavailable' => 1], $result);
        $this->assertSame(1.0, $inconsistent->fresh()->current_price);
        $this->assertSame(0, InvestmentIncome::count());
        Http::assertNothingSent();
    }

    private function createAforroCertificate(User $user, Workspace $workspace, array $overrides = []): Investment
    {
        return Investment::create(array_merge([
            'user_id' => $user->id, 'workspace_id' => $workspace->id,
            'name' => 'Certificado de teste', 'symbol' => 'CAF-E', 'type' => 'Divida',
            'broker' => 'AforroNet', 'series' => 'E', 'product_type' => 'CA',
            'subscription_number' => '12345678', 'operation_date' => '2026-02-01',
            'valuation_date' => '2026-04-01', 'capitalization_date' => '2026-05-01',
            'quantity' => 1000, 'average_price' => 1, 'current_price' => 1,
        ], $overrides));
    }

    private function signInWithWorkspace(bool $fakeHttp = true): array
    {
        if ($fakeHttp) {
            Http::fake(['*' => Http::response([], 200)]);
        }
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $this->actingAs($user);

        return [$user, $workspace];
    }

    private function createCategory(User $user, Workspace $workspace, string $name): Category
    {
        return Category::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => $name,
            'slug' => str($name)->slug(),
        ]);
    }
}
