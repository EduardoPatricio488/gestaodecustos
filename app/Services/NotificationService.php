<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\SalaryPayment;
use App\Models\User;
use Carbon\Carbon;

class NotificationService
{
    public static function checkAll(User $user)
    {
        self::checkSubscriptions($user);
        self::checkLowStock($user);
        self::checkOverdueInvoices($user);
        self::checkSalaryPayments($user);
        SmartAlertService::checkAll($user);
    }

    public static function checkSalaryPayments(User $user): void
    {
        $now = now();

        $payments = SalaryPayment::query()
            ->with('recurringIncome')
            ->where('user_id', $user->id)
            ->where('payment_year', $now->year)
            ->where('payment_month', $now->month)
            ->where('status', 'paid')
            ->get();

        foreach ($payments as $payment) {
            $salaryName = $payment->recurringIncome?->description ?: 'Salário';
            $monthLabel = Carbon::create($payment->payment_year, $payment->payment_month, 1)->locale('pt_PT')->translatedFormat('F Y');
            $title = "Salário recebido: {$salaryName} — {$monthLabel}";

            // O centro de notificações só permite navegação para caminhos relativos.
            // Usar route() sem absolute evita que o URL completo seja rejeitado.
            $link = route('hub.incomes', ['salary_history' => $payment->recurring_income_id], false);

            $notification = AppNotification::where('user_id', $user->id)
                ->where('title', $title)
                ->first();

            if ($notification) {
                // Corrige também notificações já existentes que tenham sido guardadas com URL absoluto.
                if ($notification->link !== $link) {
                    $notification->update(['link' => $link]);
                }

                continue;
            }

            $message = 'O pagamento do teu salário foi registado como recebido. '
                .'Valor líquido: '.number_format((float) $payment->net_received, 2, ',', ' ').' €. '
                .'Subsídio de alimentação: '.number_format((float) $payment->meal_allowance, 2, ',', ' ').' €.';

            AppNotification::create([
                'user_id' => $user->id,
                'workspace_id' => $payment->workspace_id,
                'title' => $title,
                'message' => $message,
                'type' => 'success',
                'link' => $link,
            ]);
        }
    }

    private static function checkSubscriptions(User $user)
    {
        $today = now()->day;
        $subs = $user->subscriptions()->where('billing_day', $today)->where('is_active', true)->get();

        foreach ($subs as $sub) {
            $title = "Pagamento Hoje: {$sub->name}";
            // Evita criar duplicados para o mesmo dia
            if (! self::alreadyNotified($user, $title)) {
                AppNotification::create([
                    'user_id' => $user->id,
                    'title' => $title,
                    'message' => "A tua assinatura de {$sub->amount}€ vence hoje.",
                    'type' => 'warning',
                    'link' => route('hub.subscriptions'),
                ]);
            }
        }
    }

    private static function checkLowStock(User $user)
    {
        $workspace = $user->currentWorkspace;
        if (! $workspace) {
            return;
        }

        $lowStockProducts = $workspace->products()->get()->filter(fn ($p) => $p->isLowStock());

        foreach ($lowStockProducts as $product) {
            $title = "Stock Baixo: {$product->name}";
            if (! self::alreadyNotified($user, $title)) {
                AppNotification::create([
                    'user_id' => $user->id,
                    'workspace_id' => $workspace->id,
                    'title' => $title,
                    'message' => "Resta(m) apenas {$product->stock_quantity} unidade(s) em armazém.",
                    'type' => 'danger',
                    'link' => route('hub.business.inventory'),
                ]);
            }
        }
    }

    private static function checkOverdueInvoices(User $user)
    {
        $workspace = $user->currentWorkspace;
        if (! $workspace) {
            return;
        }

        $overdue = $workspace->invoices()
            ->where('status', 'pendente')
            ->where('due_date', '<', now())
            ->get();

        foreach ($overdue as $inv) {
            $title = "Fatura Atrasada: #{$inv->invoice_number}";
            if (! self::alreadyNotified($user, $title)) {
                AppNotification::create([
                    'user_id' => $user->id,
                    'workspace_id' => $workspace->id,
                    'title' => $title,
                    'message' => "O cliente {$inv->client_name} tem um pagamento pendente desde "
                        .Carbon::parse($inv->due_date)->format('d/m'),
                    'type' => 'danger',
                    'link' => route('hub.business.invoices'),
                ]);
            }
        }
    }

    private static function alreadyNotified($user, $title)
    {
        return AppNotification::where('user_id', $user->id)
            ->where('title', $title)
            ->whereDate('created_at', now()->toDateString())
            ->exists();
    }
}
