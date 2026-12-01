<?php

namespace App\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class MobileQuickActions extends Component
{
    public const ACTIONS = [
        'expense' => ['expense', 'open-mobile-expense-picker'],
        'income' => ['income', 'open-mobile-income-menu'],
        'statement' => ['statement', 'open-mobile-statement-import'],
        'investment-upload' => ['investment', 'open-mobile-investment-upload'],
        'investment-create' => ['investment', 'open-mobile-investment-create'],
        'goal' => ['goal', 'open-mobile-goal-create'],
        'reminder' => ['reminder', 'open-mobile-reminder-create'],
        'subscription' => ['subscription', 'open-mobile-subscription-create'],
    ];

    #[Locked]
    public array $loaded = [];

    public function mount(): void
    {
        $user = auth()->user();
        $shortcuts = MobileShortcutSettings::preferences($user->mobile_shortcuts);

        if (! $user->isViewer()) {
            foreach (['expense' => 'expense', 'income' => 'income', 'movements' => 'statement', 'goal' => 'goal', 'reminder' => 'reminder'] as $shortcut => $key) {
                if ($shortcuts[$shortcut]['enabled']) {
                    $this->loaded[$key] = true;
                }
            }
        }

        $scanId = request()->query('scan_id');
        $slug = request()->query('slug');

        if (
            request()->boolean('open_scan_review')
            && is_string($scanId)
            && \Illuminate\Support\Str::isUuid($scanId)
            && is_string($slug)
            && $slug !== ''
        ) {
            $this->loaded['scan-review'] = true;
        }
    }

    #[On('mobile-load-action')]
    public function loadAction(string $action, ?array $rect = null): void
    {
        abort_unless(isset(self::ACTIONS[$action]), 404);
        abort_if(auth()->user()->isViewer(), 403);

        [$key, $event] = self::ACTIONS[$action];
        $this->loaded[$key] = true;

        if ($action === 'income' && $rect !== null) {
            $this->dispatch($event, rect: $rect);

            return;
        }

        $this->dispatch($event);
    }

    public function render()
    {
        return view('livewire.mobile-quick-actions');
    }
}
