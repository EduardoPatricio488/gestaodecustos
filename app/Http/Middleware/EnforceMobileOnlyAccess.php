<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceMobileOnlyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->user()
            && $request->session()->get('mobile_access_mode') === 'mobile'
            && ! $request->routeIs(
                'mobile.home',
                'mobile.calendar',
                'mobile.updates',
                'push-subscriptions.store',
                'push-subscriptions.daily-status',
                'push-subscriptions.disable-daily',
                'push-subscriptions.send-daily',
                'logout',
                'device.mode',
                'device.access',
                'app.launch',
                'app.launch.choose',
                'expenses.edit',
                'expenses.pending-scan.preview',
                'hub.category',
                'hub.incomes',
                'hub.investments',
                'hub.goals',
                'hub.reminders',
                'hub.subscriptions',
                'hub.banco',
                'hub.fitness',
                'hub.pricing',
                'fitness.activity.photo',
                'hub.calendar',
                'social.hub',
                '*livewire.update',
                'livewire.upload-file',
                'livewire.preview-file',
            )
            && ! $request->is('api/*')
        ) {
            return redirect()->route('mobile.home');
        }

        return $next($request);
    }
}
