<?php

use App\Jobs\RunAiObserver;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AI\AiReviewService;
use App\Services\DailyReportService;
use App\Services\DailyBalancePushService;
use App\Services\MonthlyReportService;
use App\Services\NotificationService;
use App\Services\Investments\AforroNetSeriesEUpdater;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    $service = app(MonthlyReportService::class);
    $lastMonth = now()->subMonth();
    $todayDay = (int) now()->day;

    $users = User::query()
        ->whereNotNull('email_verified_at')
        ->where('monthly_report_enabled', true)
        ->where('monthly_report_day', $todayDay)
        ->get();

    foreach ($users as $user) {
        $service->sendMonthlyReport($user, $lastMonth);
    }
})->dailyAt('08:00');

Schedule::call(function () {
    $service = app(DailyReportService::class);
    $reportDate = now()->subDay();

    User::query()
        ->whereNotNull('email_verified_at')
        ->where('daily_report_enabled', true)
        ->each(fn (User $user) => $service->sendDailyReport($user, $reportDate));
})->dailyAt('00:00');

Schedule::call(function () {
    app(DailyBalancePushService::class)->sendForDate(now('Europe/Lisbon'));
})->name('daily-balance-push')->dailyAt('18:00')->timezone('Europe/Lisbon')->onOneServer()->withoutOverlapping(60);

Schedule::call(function () {
    User::query()
        ->whereNotNull('email_verified_at')
        ->each(function (User $user) {
            NotificationService::checkAll($user);
        });
})->dailyAt('08:30');

// AI Observer: deterministic analysis runs asynchronously and is deduplicated by AiInsight.
Schedule::call(function () {
    Workspace::query()
        ->select('id')
        ->orderBy('id')
        ->chunkById(100, function ($workspaces) {
            foreach ($workspaces as $workspace) {
                RunAiObserver::dispatch($workspace->id);
            }
        });
})->hourly();

// AI reviews are deterministic backend summaries; they do not spend model tokens.
Schedule::call(function () {
    $service = app(AiReviewService::class);
    Workspace::query()->select('id')->chunkById(100, function ($workspaces) use ($service) {
        foreach ($workspaces as $workspace) {
            $service->weekly($workspace);
        }
    });
})->weeklyOn(1, '08:15');

Schedule::call(function () {
    $service = app(AiReviewService::class);
    Workspace::query()->select('id')->chunkById(100, function ($workspaces) use ($service) {
        foreach ($workspaces as $workspace) {
            $service->monthly($workspace);
        }
    });
})->monthlyOn(1, '08:20');

Schedule::command('backup:database')
    ->dailyAt('02:30')
    ->withoutOverlapping(120)
    ->onOneServer();

Schedule::command('incomes:apply-annual-raises')
    ->dailyAt('00:15')
    ->withoutOverlapping(60)
    ->onOneServer();

Schedule::command('salary:process-monthly-payments')
    ->dailyAt('08:45')
    ->withoutOverlapping(60)
    ->onOneServer();

// Notifica os salários que ficaram registados como recebidos após o processamento diário.
Schedule::call(function () {
    User::query()
        ->whereNotNull('email_verified_at')
        ->each(fn (User $user) => NotificationService::checkSalaryPayments($user));
})->dailyAt('08:55')->name('salary-payment-notifications')->withoutOverlapping(30);

Schedule::command('subscriptions:process-company-payments')
    ->dailyAt('00:05')
    ->withoutOverlapping(60)
    ->onOneServer();

// Atualiza diariamente as capitalizações trimestrais dos Certificados de Aforro Série E.
Schedule::call(function () {
    try {
        app(AforroNetSeriesEUpdater::class)->run();
    } catch (\Throwable $exception) {
        \Illuminate\Support\Facades\Log::warning('AforroNet automatic update skipped', ['message' => $exception->getMessage()]);
    }
})->name('aforronet-series-e-capitalization')->dailyAt('09:10')->withoutOverlapping(30);
