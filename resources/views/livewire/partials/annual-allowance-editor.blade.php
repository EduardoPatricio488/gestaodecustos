<form wire:submit="saveAnnualAllowance" class="space-y-2 border-b border-zinc-100 px-5 py-4 dark:border-zinc-800 sm:px-7">
    <label for="annual-allowance-amount-{{ $extra->id }}" class="block text-xs font-bold text-zinc-700 dark:text-zinc-300">Valor líquido recebido ({{ $extra->currency }})</label>
    <div class="flex flex-wrap gap-2">
        <input id="annual-allowance-amount-{{ $extra->id }}" type="number" step="0.01" min="0.01" wire:model="annualAllowanceAmount" class="h-10 rounded-xl border border-zinc-200 bg-white px-3 text-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
        <button type="submit" class="rounded-xl bg-indigo-600 px-4 text-xs font-bold text-white">Guardar</button>
        <button type="button" wire:click="$set('editingAnnualAllowanceId', null)" class="rounded-xl bg-zinc-100 px-4 text-xs font-bold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">Cancelar</button>
    </div>
    <p class="text-xs text-zinc-500">O saldo da conta é recalculado; um saldo de extrato já registado continua a ser a referência.</p>
    @error('annualAllowanceAmount')<p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
</form>
