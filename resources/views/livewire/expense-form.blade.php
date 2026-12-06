<div
    x-data="{ categoryModal: @js($modalOpen && ! $category), formModal: @js($modalOpen && (bool) $category) }"
    x-on:dashboard-expense-create.window="categoryModal = true; formModal = false"
    x-on:dashboard-expense-category-form-opened.window="categoryModal = false; formModal = true"
    x-on:dashboard-expense-modal-opened.window="categoryModal = true; formModal = false"
    x-on:dashboard-expense-modal-closed.window="categoryModal = false; formModal = false"
    class="{{ $dashboardMode ? '' : 'min-h-[calc(100vh-8rem)]' }}"
>
    {{-- Página deliberadamente vazia: o registo acontece através dos modais, como nas páginas de categorias. --}}

    {{-- MODAL 1: ESCOLHA DA CATEGORIA --}}
    <div x-show="categoryModal" x-cloak x-trap.inert.noscroll="categoryModal" x-on:keydown.escape.window="if (categoryModal) { categoryModal = false; $wire.cancel() }" aria-label="Escolhe uma categoria" class="fixed inset-0 z-[70]" role="dialog" aria-modal="true" data-no-global-close>
        <div x-show="categoryModal" x-transition.opacity class="absolute inset-0 bg-black/70 backdrop-blur-md" x-on:click="categoryModal = false; $wire.cancel()"></div>
        <div x-show="categoryModal" x-transition class="absolute inset-0 flex items-center justify-center p-4 lg:left-64">
        <div class="relative flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-[2rem] border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-2xl">
            <div class="flex shrink-0 items-center justify-between gap-4 px-6 py-5 border-b border-zinc-100 dark:border-zinc-800">
                <div>
                    <p class="text-[9px] font-black uppercase tracking-[0.25em] text-brand-500">Nova despesa</p>
                    <h1 class="mt-1 text-xl sm:text-2xl font-black uppercase italic tracking-tighter text-zinc-900 dark:text-white">Escolhe uma categoria</h1>
                    <p class="mt-1 text-xs text-zinc-500">Os campos do próximo passo serão definidos pela categoria.</p>
                </div>
                <button type="button" x-on:click="categoryModal = false; $wire.cancel()" aria-label="Fechar modal" title="Fechar" class="shrink-0 p-2.5 rounded-xl text-zinc-400 hover:text-zinc-900 hover:bg-zinc-100 dark:hover:text-white dark:hover:bg-zinc-800 transition"><flux:icon name="x-mark" class="size-5" /></button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-6">
                @if($categories->isNotEmpty())
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        @foreach($categories as $item)
                            <button type="button" wire:click="setCategory({{ $item->id }})" x-on:click="categoryModal = false; formModal = true" wire:loading.attr="disabled" class="group min-h-32 sm:min-h-36 flex flex-col items-center justify-center gap-3 rounded-2xl sm:rounded-[1.5rem] border border-zinc-200 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-950/40 p-4 hover:-translate-y-0.5 hover:border-brand-500/50 hover:bg-brand-500/5 hover:shadow-xl transition-all focus:outline-none focus:ring-2 focus:ring-brand-500/30">
                                <span class="flex size-14 items-center justify-center rounded-2xl text-white shadow-lg group-hover:scale-110 transition-transform" style="background: {{ $item->color ?? '#71717a' }}"><flux:icon name="{{ $item->icon ?? 'tag' }}" class="size-6" /></span>
                                <span class="text-[10px] sm:text-xs font-black uppercase tracking-tight text-zinc-800 dark:text-zinc-100 text-center">{{ $item->name }}</span>
                                @if($item->fields->isNotEmpty())<span class="text-[8px] font-bold uppercase tracking-widest text-zinc-400">{{ $item->fields->count() }} campos</span>@endif
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="py-16 text-center"><flux:icon name="tag" class="size-10 text-zinc-300 mx-auto mb-4" /><p class="text-xs font-black uppercase tracking-widest text-zinc-500">Não existem categorias disponíveis.</p></div>
                @endif
            </div>
        </div>
        </div>
    </div>

    {{-- MODAL 2: FORMULÁRIO DINÂMICO DA CATEGORIA --}}
    @if($category)
        <div x-show="formModal" x-cloak x-trap.inert.noscroll="formModal" x-on:keydown.escape.window="if (formModal) { formModal = false; $wire.cancel() }" aria-label="Dados da despesa" class="fixed inset-0 z-[71]" role="dialog" aria-modal="true" data-no-global-close>
            <div x-show="formModal" x-transition.opacity class="absolute inset-0 bg-black/70 backdrop-blur-md" x-on:click="formModal = false; $wire.cancel()"></div>
            <div x-show="formModal" x-transition class="absolute inset-0 flex items-center justify-center p-4 lg:left-64">
            <div class="relative flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-900">
                <div class="relative shrink-0 overflow-hidden bg-zinc-950 px-4 py-4 sm:px-6 sm:py-5">
                    <div class="absolute -right-16 -top-20 size-52 rounded-full blur-3xl opacity-20" style="background: {{ $category->color ?? '#6366f1' }}"></div>
                    <div class="relative flex items-start justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl sm:size-12" style="background: {{ $category->color ?? '#6366f1' }}; color: white"><flux:icon name="{{ $category->icon ?? 'tag' }}" class="size-5 sm:size-6" /></div>
                            <div class="min-w-0">
                                <p class="break-words text-xs font-semibold text-brand-400">{{ $isEditing ? 'Editar despesa' : 'Nova despesa' }} · {{ $category->name }}</p>
                                <h2 class="mt-1 text-lg font-bold leading-tight text-white sm:text-xl">Dados da despesa</h2>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center">
                            @if(!$isEditing)<button type="button" x-on:click="formModal = false; categoryModal = true" class="flex size-11 items-center justify-center rounded-xl text-zinc-300 transition hover:bg-white/10 hover:text-white" title="Alterar categoria" aria-label="Alterar categoria"><flux:icon name="arrow-path" class="size-5" /></button>@endif
                            <button type="button" x-on:click="formModal = false; $wire.cancel()" aria-label="Fechar modal" title="Fechar" class="flex size-11 items-center justify-center rounded-xl text-zinc-300 transition hover:bg-white/10 hover:text-white"><flux:icon name="x-mark" class="size-5" /></button>
                        </div>
                    </div>
                </div>

                <form wire:submit="save" class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain p-4 sm:p-6">
                    @if($dashboardMode && $expenseId)
                        @include('partials.mobile-record-site-link', ['type' => 'expense', 'id' => $expenseId])
                    @endif
                    {{-- CAMPOS BASE --}}
                    <section>
                        <div class="mb-4 flex items-center gap-3"><div class="rounded-lg bg-brand-500/10 p-2 text-brand-600"><flux:icon name="banknotes" class="size-4" /></div><h3 class="text-sm font-bold text-zinc-700 dark:text-zinc-300">Informação principal</h3></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-2"><flux:label class="text-[9px] font-black uppercase tracking-widest text-zinc-400 ml-1">Valor (€) *</flux:label><flux:input wire:model="amount" type="text" inputmode="decimal" aria-label="Valor em euros" required placeholder="0,00" icon="currency-euro" class="h-13 rounded-2xl font-black text-lg !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />@error('amount')<p class="text-[9px] font-bold uppercase text-red-500 px-2">{{ $message }}</p>@enderror</div>
                            <div class="space-y-2"><flux:label class="text-[9px] font-black uppercase tracking-widest text-zinc-400 ml-1">Data *</flux:label><flux:input wire:model="spent_at" type="date" aria-label="Data" required class="h-13 rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />@error('spent_at')<p class="text-[9px] font-bold uppercase text-red-500 px-2">{{ $message }}</p>@enderror</div>
                            <div class="sm:col-span-2 space-y-2"><flux:label class="text-[9px] font-black uppercase tracking-widest text-zinc-400 ml-1">Descrição</flux:label><flux:input wire:model="description" aria-label="Descrição" placeholder="Ex.: supermercado, combustível, jantar..." class="h-13 rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />@error('description')<p class="text-[9px] font-bold uppercase text-red-500 px-2">{{ $message }}</p>@enderror</div>
                        </div>
                    </section>

                    {{-- CAMPOS ESPECÍFICOS --}}
                    @if($category->fields->isNotEmpty())
                        <section class="border-t border-zinc-100 dark:border-zinc-800 pt-7">
                            <div class="flex items-center justify-between gap-3 mb-4"><div class="flex items-center gap-3"><div class="p-2 rounded-lg bg-indigo-500/10 text-indigo-500"><flux:icon name="adjustments-horizontal" class="size-4" /></div><div><h3 class="text-[10px] font-black uppercase tracking-[0.2em] italic text-zinc-700 dark:text-zinc-300">Campos de {{ $category->name }}</h3><p class="text-[8px] text-zinc-400 uppercase tracking-widest mt-1">Configurados nesta categoria</p></div></div><span class="text-[8px] font-black uppercase text-zinc-400 bg-zinc-50 dark:bg-zinc-950 px-2.5 py-1 rounded-full border border-zinc-100 dark:border-zinc-800">{{ $category->fields->count() }} campos</span></div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach($category->fields as $field)
                                    <div class="space-y-2 {{ $field->type === 'text' ? 'sm:col-span-2' : '' }}">
                                        <flux:label class="text-[9px] font-black uppercase tracking-widest text-zinc-400 ml-1">{{ $field->label }} @if($field->required)<span class="text-red-500">*</span>@endif</flux:label>
                                        @switch($field->type)
                                            @case('select')<flux:select wire:model="fieldValues.{{ $field->key }}" class="h-13 !rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner"><option value="">Selecionar...</option>@foreach($field->options ?? [] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</flux:select>@break
                                            @case('number')<flux:input wire:model="fieldValues.{{ $field->key }}" type="number" step="any" placeholder="{{ $field->placeholder ?? '' }}" class="h-13 rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />@break
                                            @case('date')<flux:input wire:model="fieldValues.{{ $field->key }}" type="date" class="h-13 rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />@break
                                            @case('checkbox')<label class="flex h-13 items-center justify-between px-5 rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-950 cursor-pointer"><span class="text-[10px] font-black uppercase text-zinc-600 dark:text-zinc-300">{{ $field->placeholder ?: 'Confirmar' }}</span><input type="checkbox" wire:model="fieldValues.{{ $field->key }}" class="size-5 rounded accent-brand-600"></label>@break
                                            @default<flux:input wire:model="fieldValues.{{ $field->key }}" type="text" placeholder="{{ $field->placeholder ?? 'Introduzir informação...' }}" class="h-13 rounded-2xl font-bold !bg-zinc-50 dark:!bg-zinc-950 border-none shadow-inner" />
                                        @endswitch
                                        @error('fieldValues.'.$field->key)<p class="text-[9px] font-bold uppercase text-red-500 px-2">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    <div class="flex flex-col-reverse gap-3 border-t border-zinc-100 pt-4 dark:border-zinc-800 sm:flex-row">
                        <button type="button" x-on:click="formModal = false; $wire.cancel()" class="min-h-12 flex-1 rounded-xl border border-zinc-200 px-4 py-3 text-sm font-bold text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-xl bg-brand-600 px-4 py-3 text-sm font-bold text-white hover:bg-brand-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="save">{{ $isEditing ? 'Guardar alterações' : 'Registar despesa' }}</span>
                            <span wire:loading wire:target="save">A processar...</span>
                        </button>
                    </div>
                </form>
            </div>
            </div>
        </div>
    @endif
</div>