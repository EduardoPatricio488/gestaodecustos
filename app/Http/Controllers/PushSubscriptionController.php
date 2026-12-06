<?php

namespace App\Http\Controllers;

use App\Services\DailyBalancePushService;
use App\Support\PushEndpoint;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PushSubscriptionController extends Controller
{
    /**
     * Regista ou atualiza a assinatura Push do telemóvel na base de dados.
     */
    public function update(Request $request)
    {
        // Validação moderna do Laravel
        $request->validate([
            'endpoint' => ['required', 'string', 'url:http,https', 'max:500'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
            'daily_balance' => ['sometimes', 'boolean'],
        ]);

        $endpoint = $request->endpoint;
        if ($request->boolean('daily_balance') && ! PushEndpoint::isSupported($endpoint)) {
            throw ValidationException::withMessages(['endpoint' => 'O serviço de notificações deste dispositivo não é suportado.']);
        }
        if ($request->boolean('daily_balance') && (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key'))) {
            abort(503, 'As notificações push ainda não estão configuradas no servidor.');
        }
        $key = $request->keys['p256dh'];
        $token = $request->keys['auth'];
        $contentEncoding = $request->content_encoding ?? 'aes128gcm';

        $subscription = $request->user()->updatePushSubscription($endpoint, $key, $token, $contentEncoding);
        if ($request->has('daily_balance')) {
            $subscription->daily_balance_enabled = $request->boolean('daily_balance');
            $subscription->save();
            if ($subscription->daily_balance_enabled) {
                $request->session()->put('daily_push_endpoint', $endpoint);
            } elseif ($request->session()->get('daily_push_endpoint') === $endpoint) {
                $request->session()->forget('daily_push_endpoint');
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo registado com sucesso.',
        ]);
    }

    public function dailyStatus(Request $request)
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $subscription = $request->user()->pushSubscriptions()->where('endpoint', $validated['endpoint'])->first();
        if ($subscription?->daily_balance_enabled) {
            $request->session()->put('daily_push_endpoint', $validated['endpoint']);
        } elseif ($request->session()->get('daily_push_endpoint') === $validated['endpoint']) {
            $request->session()->forget('daily_push_endpoint');
        }

        return response()->json(['enabled' => (bool) ($subscription?->daily_balance_enabled ?? false)]);
    }

    public function disableDaily(Request $request)
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $request->user()->pushSubscriptions()->where('endpoint', $validated['endpoint'])
            ->update(['daily_balance_enabled' => false]);
        if ($request->session()->get('daily_push_endpoint') === $validated['endpoint']) {
            $request->session()->forget('daily_push_endpoint');
        }

        return response()->json(['enabled' => false]);
    }

    public function sendDaily(Request $request, DailyBalancePushService $service)
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $subscription = $request->user()->pushSubscriptions()
            ->where('endpoint', $validated['endpoint'])
            ->where('daily_balance_enabled', true)
            ->firstOrFail();

        if (! PushEndpoint::isSupported($subscription->endpoint)) {
            abort(422, 'O serviço de notificações deste dispositivo não é suportado.');
        }
        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            abort(503, 'As notificações push ainda não estão configuradas no servidor.');
        }

        try {
            $accepted = $service->sendToDevice($request->user(), $subscription, now('Europe/Lisbon'));
        } catch (Throwable $exception) {
            Log::error('Immediate daily balance notification failed.', [
                'user_id' => $request->user()->id,
                'exception' => get_class($exception),
            ]);

            abort(500, 'Não foi possível enviar o balanço. Verifica os dados e tenta novamente.');
        }

        if (! $accepted) {
            abort(502, 'O serviço de notificações não aceitou o envio. Tenta novamente.');
        }

        return response()->json(['success' => true]);
    }
}
