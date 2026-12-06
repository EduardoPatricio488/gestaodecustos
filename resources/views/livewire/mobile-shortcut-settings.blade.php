<div>
    <button type="button" wire:click="openSettings" wire:loading.attr="disabled" wire:target="openSettings" aria-haspopup="dialog" class="inline-flex min-h-11 items-center gap-2 rounded-2xl border border-emerald-200 bg-white px-3 text-sm font-bold text-emerald-800 shadow-sm transition hover:border-emerald-400 hover:bg-emerald-50 active:scale-[.98] disabled:opacity-60 dark:border-emerald-900 dark:bg-zinc-900 dark:text-emerald-300 dark:hover:bg-emerald-950">
        <flux:icon name="adjustments-horizontal" class="size-4" />
        <span wire:loading.remove wire:target="openSettings">Personalizar</span>
        <span wire:loading wire:target="openSettings">A abrir…</span>
    </button>

    @if($open)
        <dialog
            wire:key="mobile-shortcut-settings-dialog"
            wire:ignore.self
            x-data
            x-init="$el.showModal()"
            x-on:cancel.prevent="$wire.closeSettings()"
            aria-labelledby="mobile-settings-title"
            class="m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-lg overflow-hidden rounded-3xl bg-white p-0 text-zinc-900 shadow-2xl dark:bg-zinc-900 dark:text-white"
        >
            <form wire:submit="save" class="flex max-h-[inherit] flex-col">
                <div class="flex items-center justify-between gap-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-800">
                    <h2 id="mobile-settings-title" class="text-lg font-bold">Personalizar atalhos</h2>
                    <button type="button" wire:click="closeSettings" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800" aria-label="Fechar"><flux:icon name="x-mark" class="size-5" /></button>
                </div>

                <div class="min-h-0 space-y-3 overflow-y-auto overscroll-contain px-4 py-3">
                    @foreach(collect($shortcuts)->sortBy('order') as $key => $shortcut)
                        <div wire:key="mobile-shortcut-setting-{{ $key }}" class="grid grid-cols-[1fr_auto] items-end gap-1.5 rounded-2xl border border-zinc-200 p-2 dark:border-zinc-700 sm:gap-2 sm:p-3">
                            <div class="min-w-0">
                                <label for="mobile-label-{{ $key }}" class="block break-words text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ $shortcut['label'] }}</label>
                                <input id="mobile-label-{{ $key }}" type="text" maxlength="32" wire:model="shortcuts.{{ $key }}.label" class="mt-1 min-h-11 w-full rounded-lg border border-zinc-300 bg-transparent px-2 dark:border-zinc-700">
                            </div>
                            <div class="flex gap-1">
                                <label class="flex size-11 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                    <input type="checkbox" wire:model="shortcuts.{{ $key }}.enabled" class="size-5 accent-emerald-700">
                                    <span class="sr-only">Mostrar {{ $shortcut['label'] }}</span>
                                </label>
                                <button type="button" wire:click="move('{{ $key }}', -1)" @disabled($loop->first) aria-label="Mover {{ $shortcut['label'] }} para cima" class="flex size-11 items-center justify-center rounded-lg bg-zinc-100 disabled:opacity-40 dark:bg-zinc-800"><flux:icon name="arrow-up" class="size-4" /></button>
                                <button type="button" wire:click="move('{{ $key }}', 1)" @disabled($loop->last) aria-label="Mover {{ $shortcut['label'] }} para baixo" class="flex size-11 items-center justify-center rounded-lg bg-zinc-100 disabled:opacity-40 dark:bg-zinc-800"><flux:icon name="arrow-down" class="size-4" /></button>
                            </div>
                        </div>
                    @endforeach

                    <div class="rounded-2xl border border-zinc-200 p-3 dark:border-zinc-700" x-data>
                        <label class="flex min-h-11 items-center gap-3 text-sm font-semibold">
                            <input type="checkbox" wire:model="dividerEnabled" class="size-5 accent-emerald-700">
                            Mostrar divisão entre atalhos
                        </label>
                        <label for="mobile-divider-after" class="mt-2 block text-sm">Colocar divisão depois de</label>
                        <select id="mobile-divider-after" wire:model="dividerAfter" x-bind:disabled="!$wire.dividerEnabled" class="mt-1 min-h-11 w-full rounded-lg border border-zinc-300 bg-zinc-50 px-2 disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-800">
                            @foreach(collect($shortcuts)->sortBy('order') as $key => $shortcut)
                                <option value="{{ $key }}">{{ $shortcut['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex gap-2 border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
                    <button type="button" wire:click="closeSettings" class="min-h-11 flex-1 rounded-xl border border-zinc-200 px-2 text-sm font-semibold dark:border-zinc-700">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="save" class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-2 text-sm font-bold text-white disabled:opacity-60">Guardar alterações</button>
                </div>
            </form>
        </dialog>
    @endif
</div>
