<button type="button"
    x-data x-cloak x-show="document.body.classList.contains('mobile-page')"
    x-on:click="$dispatch('mobile-open-full-record', { type: @js($type), id: @js((int) $id) })"
    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-zinc-300 px-4 py-2 text-sm font-bold text-zinc-700 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-100 dark:hover:bg-zinc-800">
    Abrir registo no site completo ↗
</button>
