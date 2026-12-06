<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Income;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\DailyBalancePushNotification;
use App\Services\DailyBalancePushService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\ReportHandlerInterface;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessageInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

class DailyBalancePushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webpush.vapid.public_key' => 'public-test-key', 'webpush.vapid.private_key' => 'private-test-key']);
    }

    public function test_daily_subscription_is_opt_in_per_device_and_can_be_disabled_in_mobile_mode(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['mobile_access_mode' => 'mobile']);
        $payload = $this->subscriptionPayload('https://fcm.googleapis.com/fcm/send/device-one');

        $this->postJson(route('push-subscriptions.store'), $payload)->assertOk();
        $this->postJson(route('push-subscriptions.daily-status'), ['endpoint' => $payload['endpoint']])
            ->assertOk()->assertJsonPath('enabled', false);
        $this->postJson(route('push-subscriptions.store'), $payload + ['daily_balance' => true])->assertOk();
        $this->postJson(route('push-subscriptions.daily-status'), ['endpoint' => $payload['endpoint']])
            ->assertOk()->assertJsonPath('enabled', true);

        $this->postJson(route('push-subscriptions.disable-daily'), ['endpoint' => $payload['endpoint']])
            ->assertOk()->assertJsonPath('enabled', false);
        $this->assertDatabaseHas('push_subscriptions', ['endpoint' => $payload['endpoint'], 'daily_balance_enabled' => false]);
    }

    public function test_other_users_cannot_inspect_or_disable_a_device_and_untrusted_endpoints_are_rejected(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $endpoint = 'https://fcm.googleapis.com/fcm/send/private-device';
        $subscription = $owner->updatePushSubscription($endpoint, 'key', 'token', 'aes128gcm');
        $subscription->daily_balance_enabled = true;
        $subscription->save();

        $this->actingAs($other)
            ->postJson(route('push-subscriptions.daily-status'), ['endpoint' => $endpoint])
            ->assertOk()->assertJsonPath('enabled', false);
        $this->postJson(route('push-subscriptions.disable-daily'), ['endpoint' => $endpoint])->assertOk();
        $this->assertTrue((bool) $subscription->fresh()->daily_balance_enabled);

        foreach (['http://fcm.googleapis.com/device', 'https://fcm.googleapis.com.attacker.test/device', 'https://127.0.0.1/device', 'https://fcm.googleapis.com:444/device'] as $unsafe) {
            $this->postJson(route('push-subscriptions.store'), $this->subscriptionPayload($unsafe) + ['daily_balance' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        }

        config(['webpush.vapid.private_key' => null]);
        $this->postJson(route('push-subscriptions.store'), $this->subscriptionPayload('https://fcm.googleapis.com/new') + ['daily_balance' => true])
            ->assertStatus(503);
    }

    public function test_logging_out_disables_daily_balance_for_this_session_device_only(): void
    {
        $user = User::factory()->create();
        $first = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/first', 'key', 'token', 'aes128gcm');
        $second = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/second', 'key', 'token', 'aes128gcm');
        $first->daily_balance_enabled = true;
        $first->save();
        $second->daily_balance_enabled = true;
        $second->save();

        $this->actingAs($user)->withSession(['mobile_access_mode' => 'mobile'])
            ->postJson(route('push-subscriptions.daily-status'), ['endpoint' => $first->endpoint])->assertOk();
        $this->post(route('logout'))->assertRedirect('/');
        $this->assertFalse((bool) $first->fresh()->daily_balance_enabled);
        $this->assertTrue((bool) $second->fresh()->daily_balance_enabled);
    }

    public function test_manual_send_rejects_other_users_and_devices_without_daily_balance(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $active = $owner->updatePushSubscription('https://fcm.googleapis.com/fcm/send/owner', 'key', 'token', 'aes128gcm');
        $active->daily_balance_enabled = true;
        $active->save();
        $inactive = $other->updatePushSubscription('https://fcm.googleapis.com/fcm/send/inactive', 'key', 'token', 'aes128gcm');

        $this->actingAs($other)->withSession(['mobile_access_mode' => 'mobile']);
        $this->postJson(route('push-subscriptions.send-daily'), ['endpoint' => $active->endpoint])->assertNotFound();
        $this->postJson(route('push-subscriptions.send-daily'), ['endpoint' => $inactive->endpoint])->assertNotFound();
        $this->assertTrue((bool) $active->fresh()->daily_balance_enabled);
    }

    public function test_manual_send_targets_current_device_and_reports_push_service_failure(): void
    {
        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);
        $browserKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($browserKey);
        $details = openssl_pkey_get_details($browserKey);
        $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        $client = new class implements ClientInterface
        {
            public array $requests = [];

            public int $status = 201;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                return new Response($this->status);
            }
        };
        $webPush = new WebPush(['VAPID' => [
            'subject' => 'https://example.test',
            'publicKey' => $keys['publicKey'],
            'privateKey' => $keys['privateKey'],
        ]], [], $client, new HttpFactory, new HttpFactory);
        $this->app->when(WebPushChannel::class)->needs(WebPush::class)->give(fn () => $webPush);

        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal', 'currency' => 'EUR']);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $publicKey = $encode("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT));
        $auth = $encode(str_repeat('a', 16));
        $first = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/manual-first', $publicKey, $auth, 'aes128gcm');
        $second = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/manual-second', $publicKey, $auth, 'aes128gcm');
        $first->daily_balance_enabled = true;
        $first->save();
        $second->daily_balance_enabled = true;
        $second->save();

        $this->actingAs($user)->withSession(['mobile_access_mode' => 'mobile'])
            ->postJson(route('push-subscriptions.send-daily'), ['endpoint' => $first->endpoint])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertCount(1, $client->requests);
        $this->assertSame($first->endpoint, (string) $client->requests[0]->getUri());
        $this->assertTrue((bool) $second->fresh()->daily_balance_enabled);

        $client->status = 410;
        $this->postJson(route('push-subscriptions.send-daily'), ['endpoint' => $first->endpoint])->assertStatus(502);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $first->id]);
        $this->assertTrue((bool) $second->fresh()->daily_balance_enabled);
    }

    public function test_daily_balance_contains_only_own_records_and_enabled_devices(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal', 'currency' => 'EUR']);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $other = User::factory()->create();
        $otherWorkspace = Workspace::factory()->create(['owner_id' => $other->id, 'type' => 'personal']);
        $otherWorkspace->users()->attach($other->id, ['role' => 'admin']);
        $other->forceFill(['current_workspace_id' => $otherWorkspace->id])->save();

        Income::create(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Receita', 'amount' => 100, 'received_at' => '2026-07-01']);
        Expense::create(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Despesa', 'amount' => 35.25, 'spent_at' => '2026-07-01']);
        Expense::create(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Outro dia', 'amount' => 9, 'spent_at' => '2026-06-30']);
        Income::create(['user_id' => $other->id, 'workspace_id' => $otherWorkspace->id, 'description' => 'Outra pessoa', 'amount' => 900, 'received_at' => '2026-07-01']);
        $enabled = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/enabled', 'key', 'token', 'aes128gcm');
        $enabled->daily_balance_enabled = true;
        $enabled->save();
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/disabled', 'key', 'token', 'aes128gcm');
        $other->updatePushSubscription('https://fcm.googleapis.com/fcm/send/other', 'key', 'token', 'aes128gcm');

        $this->actingAs($other);
        app(DailyBalancePushService::class)->sendForDate(CarbonImmutable::parse('2026-07-01 18:00', 'Europe/Lisbon'));

        Notification::assertSentTo($user, DailyBalancePushNotification::class, function ($notification, $channels, $notifiable) use ($enabled) {
            $message = $notification->toWebPush($notifiable, $notification)->toArray();

            return $notification->earned === 100.0
                && $notification->spent === 35.25
                && $notification->balance === 64.75
                && $notification->currency === 'EUR'
                && $notification->date === '01/07/2026'
                && $notifiable->routeNotificationForWebPush()->pluck('id')->all() === [$enabled->id]
                && str_contains($message['body'], 'Balanço: 64,75 EUR')
                && $message['data']['url'] === '/mobile';
        });
        Notification::assertNotSentTo($other, DailyBalancePushNotification::class);
    }

    public function test_daily_balance_uses_converted_amounts_and_skips_missing_conversions(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal', 'currency' => 'EUR']);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $income = Income::create(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Receita', 'amount' => 100, 'received_at' => '2026-07-01']);
        DB::table('incomes')->where('id', $income->id)->update(['currency' => 'USD', 'amount_converted' => 90]);
        $subscription = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/currency', 'key', 'token', 'aes128gcm');
        $subscription->daily_balance_enabled = true;
        $subscription->save();
        $date = CarbonImmutable::parse('2026-07-01 18:00', 'Europe/Lisbon');

        app(DailyBalancePushService::class)->sendForDate($date);
        Notification::assertSentTo($user, DailyBalancePushNotification::class, fn ($notification) => $notification->earned === 90.0);

        Notification::fake();
        DB::table('incomes')->where('id', $income->id)->update(['amount_converted' => null]);
        app(DailyBalancePushService::class)->sendForDate($date);
        Notification::assertNotSentTo($user, DailyBalancePushNotification::class);
    }

    public function test_balance_is_sent_even_on_a_day_without_transactions(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal', 'currency' => 'EUR']);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        $subscription = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/empty', 'key', 'token', 'aes128gcm');
        $subscription->daily_balance_enabled = true;
        $subscription->save();

        app(DailyBalancePushService::class)->sendForDate(CarbonImmutable::parse('2026-07-01 18:00', 'Europe/Lisbon'));
        Notification::assertSentTo($user, DailyBalancePushNotification::class, fn ($notification) => $notification->earned === 0.0 && $notification->spent === 0.0 && $notification->balance === 0.0
        );
    }

    public function test_schedule_is_due_at_six_pm_in_lisbon_in_winter_and_summer(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($item) => $item->description === 'daily-balance-push');
        $this->assertNotNull($event);
        foreach (['2026-01-15 18:00:00', '2026-07-15 18:00:00'] as $time) {
            $this->travelTo(CarbonImmutable::parse($time, 'Europe/Lisbon'));
            $this->assertTrue($event->isDue($this->app));
            $this->travelTo(CarbonImmutable::parse($time, 'Europe/Lisbon')->subMinute());
            $this->assertFalse($event->isDue($this->app));
        }
    }

    public function test_push_channel_encrypts_and_sends_only_to_the_enabled_device(): void
    {
        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);
        $browserKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($browserKey);
        $details = openssl_pkey_get_details($browserKey);
        $this->assertIsArray($details);
        $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $publicKey = $encode("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT));
        $auth = $encode(str_repeat('a', 16));

        $client = new class implements ClientInterface
        {
            public array $requests = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                return new Response(201);
            }
        };
        $handler = new class implements ReportHandlerInterface
        {
            public array $reports = [];

            public function handleReport(MessageSentReport $report, PushSubscription $subscription, WebPushMessageInterface $message): void
            {
                $this->reports[] = $report;
            }
        };
        $webPush = new WebPush(['VAPID' => [
            'subject' => 'https://example.test',
            'publicKey' => $keys['publicKey'],
            'privateKey' => $keys['privateKey'],
        ]], [], $client, new HttpFactory, new HttpFactory);
        $this->app->instance(WebPushChannel::class, new WebPushChannel($webPush, $handler));

        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_id' => $user->id, 'type' => 'personal', 'currency' => 'EUR']);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        Income::create(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'description' => 'Receita', 'amount' => 100, 'received_at' => '2026-07-01']);
        $subscription = $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/consented', $publicKey, $auth, 'aes128gcm');
        $subscription->daily_balance_enabled = true;
        $subscription->save();
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/not-consented', $publicKey, $auth, 'aes128gcm');

        app(DailyBalancePushService::class)->sendForDate(CarbonImmutable::parse('2026-07-01 18:00', 'Europe/Lisbon'));
        $this->assertCount(1, $client->requests);
        $this->assertSame('https://fcm.googleapis.com/fcm/send/consented', (string) $client->requests[0]->getUri());
        $this->assertSame('aes128gcm', $client->requests[0]->getHeaderLine('Content-Encoding'));
        $this->assertStringNotContainsString('100,00', (string) $client->requests[0]->getBody());
        $this->assertCount(1, $handler->reports);
        $this->assertTrue($handler->reports[0]->isSuccess());
    }

    private function subscriptionPayload(string $endpoint): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'test-key', 'auth' => 'test-token'],
            'content_encoding' => 'aes128gcm',
        ];
    }
}
