<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\DailyBalancePushNotification;
use App\Support\PushEndpoint;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\ReportHandler;
use NotificationChannels\WebPush\ReportHandlerInterface;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessageInterface;
use RuntimeException;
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
                        $notification = $this->notificationFor($user, $date);
                        $user->setRelation('pushSubscriptions', $subscriptions);
                        $user->notify($notification);
                    } catch (Throwable $exception) {
                        Log::error('Daily balance notification failed.', [
                            'user_id' => $user->id,
                            'exception' => get_class($exception),
                        ]);
                    }
                }
            });
    }

    public function sendToDevice(User $user, PushSubscription $subscription, CarbonInterface $date): bool
    {
        $notification = $this->notificationFor($user, $date);
        $user->setRelation('pushSubscriptions', $user->pushSubscriptions()->whereKey($subscription->getKey())->get());

        $handler = new class(app(ReportHandler::class)) implements ReportHandlerInterface
        {
            public ?bool $accepted = null;

            public function __construct(private ReportHandler $delegate)
            {
            }

            public function handleReport(MessageSentReport $report, PushSubscription $subscription, WebPushMessageInterface $message): void
            {
                $this->delegate->handleReport($report, $subscription, $message);
                $this->accepted = $report->isSuccess();
            }
        };
        $channel = app()->makeWith(WebPushChannel::class, ['reportHandler' => $handler]);
        $channel->send($user, $notification);

        if ($handler->accepted === null) {
            Log::warning('Daily balance push returned no delivery report.', ['user_id' => $user->id]);
        }

        return $handler->accepted === true;
    }

    private function notificationFor(User $user, CarbonInterface $date): DailyBalancePushNotification
    {
        if (! $user->current_workspace_id || ! $user->workspaces()->where('workspaces.id', $user->current_workspace_id)->exists()) {
            throw new RuntimeException('Current workspace is inaccessible.');
        }

        $currency = strtoupper((string) $user->currentWorkspace->currency);
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new RuntimeException('Invalid workspace currency.');
        }

        $data = $this->reports->buildDailyBalance($user, $date, $currency);

        return new DailyBalancePushNotification(
            $date->format('d/m/Y'),
            $data['earned'],
            $data['spent'],
            $data['balance'],
            $currency,
        );
    }
}
