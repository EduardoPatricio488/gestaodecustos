<?php

namespace App\Livewire\Hub;

use App\Models\Reminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Terminal de Lembretes - Finance Connect')]
class RemindersHub extends Component
{
    use WithPagination;

    public bool $dashboardMode = false;

    // --- ESTADO DO FORMULÁRIO (CAMPOS DO MODELO) ---
    public $title = '';

    public $remind_at = '';

    public $priority = 'medium';

    public $frequency = 'once';

    public $category = 'finance';

    public $notes = '';

    // --- FILTROS & NAVEGAÇÃO (PROPRIEDADES EM FALTA QUE DAVAM ERRO) ---
    #[Url(as: 'q')]
    public $search = '';

    #[Url(as: 'tab')]
    public $activeTab = 'pending'; // Controla as abas: pending, history, all

    #[Url(as: 'prioridade')]
    public $filterPriority = 'all'; // Controla o seletor de prioridade

    // --- UI CONTROLS ---
    public $openModal = false; // Sincronizado com x-data no Blade

    public $editingReminderId = null;

    public function mount(bool $dashboardMode = false): void
    {
        $this->dashboardMode = $dashboardMode;
        if (! $dashboardMode && ($id = request()->integer('edit_record')) > 0) {
            $this->openRecentReminder($id);
        }
    }

    #[On('mobile-open-recent-reminder')]
    public function openRecentReminder(int $id): void
    {
        \App\Support\MobileRecord::find('reminder', $id);
        $this->openReminderModal($id);
    }

    /**
     * ESTATÍSTICAS PARA OS CARDS DO TOPO (STATS)
     */
    #[Computed]
    public function stats()
    {
        $base = Reminder::where('workspace_id', Auth::user()->current_workspace_id)->where('user_id', Auth::id());

        return [
            'total_active' => (clone $base)->where('is_completed', false)->count(),
            'high_priority' => (clone $base)->where('is_completed', false)->where('priority', 'high')->count(),
            'completed_today' => (clone $base)->where('is_completed', true)->whereDate('completed_at', now())->count(),
            'overdue' => (clone $base)->where('is_completed', false)->where('remind_at', '<', now())->count(),
        ];
    }

    /**
     * MOTOR DE BUSCA E LISTAGEM DE LEMBRETES
     */
    #[Computed]
    public function reminders()
    {
        $query = Reminder::where('workspace_id', Auth::user()->current_workspace_id)
            ->where('user_id', Auth::id())
            ->when($this->search, fn ($q) => $q->where('title', 'like', '%'.$this->search.'%'))
            ->when($this->filterPriority !== 'all', fn ($q) => $q->where('priority', $this->filterPriority));

        // Lógica de Abas
        if ($this->activeTab === 'pending') {
            $query->where('is_completed', false)->orderBy('remind_at', 'asc');
        } elseif ($this->activeTab === 'history') {
            $query->where('is_completed', true)->orderBy('completed_at', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->get();
    }

    /**
     * SALVAR OU ATUALIZAR
     */
    public function saveReminder()
    {
        abort_if(auth()->user()->isViewer(), 403);

        $data = $this->validate([
            'title' => 'required|string|min:3|max:100',
            'remind_at' => 'required|date',
            'priority' => 'required|in:low,medium,high',
            'frequency' => 'required|in:once,daily,weekly,monthly',
            'category' => 'required|in:finance,personal,work,health',
            'notes' => 'nullable|string',
        ]);

        $data['user_id'] = Auth::id();
        $data['workspace_id'] = Auth::user()->current_workspace_id;

        if ($this->editingReminderId) {
            Reminder::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->findOrFail($this->editingReminderId)
                ->update($data);
            $this->dispatch('toast', text: 'Lembrete atualizado! ⚡');
        } else {
            Reminder::create($data);
            $user = Auth::user();
            $user->awardXp(8, 'lembrete criado');
            $this->dispatch('toast', variant: 'success', text: 'Lembrete agendado com sucesso! '.$user->xpToastText(8, 'lembrete criado'));
        }

        $this->closeModal();
        $this->dispatch('dashboard-record-created');
    }

    /**
     * INTERAÇÕES
     */
    public function toggleComplete($id)
    {
        $reminder = Reminder::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->findOrFail($id);
        $reminder->update([
            'is_completed' => ! $reminder->is_completed,
            'completed_at' => ! $reminder->is_completed ? now() : null,
        ]);

        if ($reminder->is_completed) {
            $user = Auth::user();
            $user->awardXp(10, 'lembrete concluído');
            $this->dispatch('toast', variant: 'success', text: 'Tarefa concluída! 🎯 '.$user->xpToastText(10, 'lembrete concluído'));

            return;
        }

        $this->dispatch('toast', text: 'Lembrete reativado.');
    }

    public function deleteReminder($id)
    {
        Reminder::where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id())
            ->findOrFail($id)
            ->delete();
        $this->dispatch('toast', text: 'Lembrete removido.');
    }

    #[On('calendar-reminder-create')]
    public function openReminderModal($id = null, ?string $date = null)
    {
        if ($this->dashboardMode && auth()->user()->isViewer()) {
            $this->dispatch('toast', variant: 'error', text: 'Apenas utilizadores com permissões de edição podem criar lembretes.');

            return;
        }

        $this->resetForm();
        if ($id) {
            $reminder = Reminder::where('workspace_id', auth()->user()->current_workspace_id)
                ->where('user_id', auth()->id())
                ->findOrFail($id);
            $this->editingReminderId = $id;
            $this->title = $reminder->title;
            $this->remind_at = $reminder->remind_at->format('Y-m-d\TH:i');
            $this->priority = $reminder->priority;
            $this->frequency = $reminder->frequency;
            $this->category = $reminder->category;
            $this->notes = $reminder->notes;
        }
        if ($date && ! $id) {
            $this->remind_at = Carbon::parse($date)->setTime(9, 0)->format('Y-m-d\TH:i');
        }
        $this->openModal = true; // Abre o modal no Alpine.js
    }

    public function closeModal()
    {
        $this->openModal = false;
        $this->resetForm();
    }

    private function resetForm()
    {
        $this->resetValidation();
        $this->reset(['title', 'remind_at', 'priority', 'frequency', 'category', 'notes', 'editingReminderId', 'openModal']);
    }

    public function render()
    {
        return view('livewire.hub.reminders');
    }
}
