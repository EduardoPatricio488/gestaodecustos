<?php

namespace App\Livewire;

use App\Models\AppNotification;
use App\Services\NotificationService;
use Livewire\Component;

class NotificationCenter extends Component
{
    /**
     * Marcar uma notificação como lida e navegar para o link
     */
    public function readAndNavigate($id)
    {
        $notification = AppNotification::where('user_id', auth()->id())->findOrFail($id);

        $notification->markAsRead();

        if ($notification->link) {
            $parsed = parse_url($notification->link);
            $path = $parsed['path'] ?? null;
            $query = $parsed['query'] ?? null;
            $scheme = $parsed['scheme'] ?? null;
            $host = $parsed['host'] ?? null;

            // As notificações só podem navegar para caminhos relativos da própria aplicação.
            if (
                $scheme === null
                && $host === null
                && is_string($path)
                && str_starts_with($path, '/')
                && ! str_starts_with($path, '//')
                && ! str_contains($path, '\\')
            ) {
                return $this->redirect($path.($query ? '?'.$query : ''), navigate: true);
            }
        }
    }

    /**
     * Marcar todas como lidas de uma vez
     */
    public function markAllAsRead()
    {
        auth()->user()->appNotifications()->unread()->update(['read_at' => now()]);
        $this->dispatch('toast', text: 'Todas as notificações foram lidas.');
    }

    /**
     * Limpar histórico (apagar lidas)
     */
    public function clearHistory()
    {
        auth()->user()->appNotifications()->whereNotNull('read_at')->delete();
        $this->dispatch('toast', text: 'Histórico de alertas limpo.');
    }

    public function render()
    {
        $user = auth()->user();
        NotificationService::checkSalaryPayments($user);

        // Vamos buscar as últimas 10 notificações (lidas e não lidas)
        // Mas priorizamos as não lidas no topo
        $notifications = $user->appNotifications()
            ->orderByRaw('read_at IS NULL DESC')
            ->latest()
            ->take(10)
            ->get();

        $unreadCount = $user->appNotifications()->unread()->count();

        return view('livewire.notification-center', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }
}
