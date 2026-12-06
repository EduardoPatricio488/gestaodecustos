<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class DailyBalancePushNotification extends Notification
{
    public function __construct(
        public readonly string $date,
        public readonly float $earned,
        public readonly float $spent,
        public readonly float $balance,
        public readonly string $currency,
    ) {
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $money = fn (float $value): string => number_format($value, 2, ',', ' ').' '.$this->currency;

        return (new WebPushMessage)
            ->title('Balanço de '.$this->date)
            ->body('Receitas: '.$money($this->earned).' · Despesas: '.$money($this->spent).' · Balanço: '.$money($this->balance))
            ->icon('/icon-192x192.png')
            ->badge('/icon-192x192.png')
            ->tag('daily-balance-'.$this->date)
            ->data(['url' => '/mobile'])
            ->options(['TTL' => 7200]);
    }
}
