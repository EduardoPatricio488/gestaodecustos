<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\DailyBalancePushNotification;
use App\Support\PushEndpoint;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

class DailyBalancePushService
{
    public function __construct(private DailyReportService $reports)
    {
    }

    public function sendForDate(CarbonInterface $date): void
    {
        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            Log::error('Daily balance notifications cannot be sent: VAPID keys are not configured.');

            return;
        }

        User::query()
            ->whereNotNull('email_verified_at')
            ->whereNotNull('current_workspace_id')
            ->whereHas('pushSubscriptions', fn ($query) => $query->where('daily_balance_enabled', true))
            ->with(['currentWorkspace', 'pushSubscriptions' => fn ($query) => $query->where('daily_balance_enabled', true)])
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($date) {
                /** @var User $user */
                foreach ($users as $user) {
                    try {
                        $subscriptions = $user->pushSubscriptions->filter(fn ($subscription) => PushEndpoint::isSupported($subscription->endpoint));
                        if ($subscriptions->count() !== $user->pushSubscriptions->count()) {
                            Log::warning('Daily balance notification skipped unsupported devices.', ['user_id' => $user->id]);
                        }
                        if ($subscriptions->isEmpty()) {
                            Log::warning('Daily balance notification has no supported device.', ['user_id' => $user->id]);

                            continue;
                        }
                        if (! $user->workspaces()->where('workspaces.id', $user->current_workspace_id)->exists()) {
                            Log::warning('Daily balance notification skipped: current workspace is inaccessible.', ['user_id' => $user->id]);

                            continue;
                        }

                        $currency = strtoupper((string) $user->currentWorkspace->currency);
                        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                            Log::warning('Daily balance notification skipped: invalid workspace currency.', ['user_id' => $user->id]);

                            continue;
                        }
                        $data = $this->reports->buildDailyBalance($user, $date, $currency);
                        $user->setRelation('pushSubscriptions', $subscriptions);
                        $user->notify(new DailyBalancePushNotification(
                            $date->format('d/m/Y'),
                            $data['earned'],
                            $data['spent'],
                            $data['balance'],
                            $currency,
                        ));
                    } catch (Throwable $exception) {
                        Log::error('Daily balance notification failed.', [
                            'user_id' => $user->id,
                            'exception' => get_class($exception),
                        ]);
                    }
                }
            });
    }
}
