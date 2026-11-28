<?php

namespace App\Livewire;

use Livewire\Component;

class MobileShortcutSettings extends Component
{
    private const DEFAULTS = [
        'expense' => ['label' => 'Nova despesa', 'enabled' => true, 'order' => 1],
        'income' => ['label' => 'Nova receita', 'enabled' => true, 'order' => 2],
        'movements' => ['label' => 'Importar Movimentos', 'enabled' => true, 'order' => 3],
        'investments' => ['label' => 'Novo investimento', 'enabled' => true, 'order' => 4],
        'bank' => ['label' => 'Banco', 'enabled' => true, 'order' => 5],
        'goal' => ['label' => 'Novo objetivo', 'enabled' => true, 'order' => 6],
        'reminder' => ['label' => 'Novo lembrete', 'enabled' => true, 'order' => 7],
        'subscription' => ['label' => 'Nova assinatura', 'enabled' => true, 'order' => 8],
        'fitness' => ['label' => 'Zona de Treino', 'enabled' => true, 'order' => 9],
        'calendar' => ['label' => 'Calendário', 'enabled' => true, 'order' => 10],
        'connect' => ['label' => 'Finance Connect', 'enabled' => true, 'order' => 11],
    ];

    public bool $open = false;

    public array $shortcuts = [];

    public bool $dividerEnabled = true;

    public string $dividerAfter = 'investments';

    public static function preferences(mixed $saved): array
    {
        $saved = is_array($saved) ? $saved : [];
        $shortcuts = [];

        foreach (self::DEFAULTS as $key => $default) {
            $item = $saved[$key] ?? [];
            $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';

            $shortcuts[$key] = [
                'label' => $label !== '' ? mb_substr($label, 0, 32) : $default['label'],
                'enabled' => (bool) ($item['enabled'] ?? true),
                'order' => is_numeric($item['order'] ?? null) ? (int) $item['order'] : $default['order'],
            ];
        }

        $divider = $saved['_divider'] ?? [];
        $after = $divider['after'] ?? 'investments';
        $shortcuts['_divider'] = [
            'enabled' => (bool) ($divider['enabled'] ?? true),
            'after' => is_string($after) && isset($shortcuts[$after]) ? $after : 'investments',
        ];

        if (is_numeric($divider['order'] ?? null)) {
            $shortcuts['_divider']['order'] = (float) $divider['order'];
        }

        return $shortcuts;
    }

    public function openSettings(): void
    {
        $this->shortcuts = self::preferences(auth()->user()->mobile_shortcuts);
        $divider = $this->shortcuts['_divider'];
        unset($this->shortcuts['_divider']);

        $this->dividerEnabled = $divider['enabled'];
        $this->dividerAfter = $divider['after'];
        $this->normalizeOrder();
        $this->open = true;
    }

    public function closeSettings(): void
    {
        $this->open = false;
    }

    public function move(string $key, int $direction): void
    {
        abort_unless($this->open && isset(self::DEFAULTS[$key]), 404);

        $ordered = collect($this->shortcuts)->sortBy('order')->keys()->all();
        $index = array_search($key, $ordered, true);
        $target = $index + $direction;

        if ($index === false || abs($direction) !== 1 || ! isset($ordered[$target])) {
            return;
        }

        [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

        foreach ($ordered as $position => $shortcutKey) {
            $this->shortcuts[$shortcutKey]['order'] = $position + 1;
        }
    }

    public function save(): void
    {
        abort_unless($this->open, 404);

        $preferences = self::preferences(array_replace($this->shortcuts, [
            '_divider' => ['enabled' => $this->dividerEnabled, 'after' => $this->dividerAfter],
        ]));

        auth()->user()->forceFill(['mobile_shortcuts' => $preferences])->save();

        $this->closeSettings();
        $this->redirect(route('mobile.home'), navigate: true);
    }

    private function normalizeOrder(): void
    {
        foreach (collect($this->shortcuts)->sortBy('order')->keys() as $position => $key) {
            $this->shortcuts[$key]['order'] = $position + 1;
        }
    }

    public function render()
    {
        return view('livewire.mobile-shortcut-settings');
    }
}
