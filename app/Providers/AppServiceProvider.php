<?php

namespace App\Providers;

use App\Listeners\StripeWebhookListener;
use App\Listeners\UpdateLastLogin;
use App\Livewire\Business\BusinessReconciliationHub;
use App\Livewire\Business\BusinessRolesHub;
use App\Livewire\Business\BusinessSettlementHub;
use App\Livewire\Business\CostCenterHub;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Events\WebhookReceived;
use NotificationChannels\WebPush\Events\NotificationFailed;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerViewNamespaces();
        Event::listen(Login::class, UpdateLastLogin::class);
        Event::listen(WebhookReceived::class, StripeWebhookListener::class);
        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            \Illuminate\Support\Facades\Log::warning('Web push delivery failed.', [
                'subscription_id' => $event->subscription->getKey(),
                'expired' => $event->report->isSubscriptionExpired(),
                'status' => $event->report->getResponse()?->getStatusCode(),
            ]);
        });
        App::setLocale('pt');
        Carbon::setLocale('pt');
        if (str_contains(request()->getHost(), 'ngrok-free.app') || str_contains(request()->getHost(), 'ngrok-free.dev')) {
            URL::forceScheme('https');
        } Route::middleware(['web', 'auth', 'verified', 'plan:business'])->group(function () {
            Route::get('/empresa/equipa/permissoes', BusinessRolesHub::class)->name('hub.business.roles');
            Route::get('/empresa/pagamentos', BusinessSettlementHub::class)->name('hub.business.settlements');
            Route::get('/empresa/reconciliacao', BusinessReconciliationHub::class)->name('hub.business.reconciliation');
            Route::get('/empresa/centros-custo', CostCenterHub::class)->name('hub.business.cost-centers');
        });
    }

    protected function registerViewNamespaces(): void
    {
        View::addNamespace('pages', resource_path('views/pages'));
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');
        Blade::anonymousComponentPath(resource_path('views/pages'), 'pages');
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands(app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(app()->isLocal() || app()->runningUnitTests());
        Model::preventLazyLoading(app()->isLocal() || app()->runningUnitTests());
        Password::defaults(fn (): ?Password => app()->isProduction() ? Password::min(12)->mixedCase()->letters()->numbers()->symbols()->uncompromised() : null);
    }
}
