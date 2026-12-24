{{-- resources/views/livewire/registrations/searchable-combobox.blade.php --}}
@php
    $hasError = $errorKey !== '' && $errors->has($errorKey);
@endphp

<div
    x-data="{
        open: false,
        query: '',
        selected: @entangle('value'),
        options: @js($options),
        disabled: @js($disabled),
        get filtered() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(item => String(item.label).toLowerCase().includes(q));
        },
        get selectedLabel() {
            if (this.selected === null || this.selected === '') return '';
            const match = this.options.find(item => String(item.id) === String(this.selected));
            return match ? match.label : '';
        },
        toggle() {
            if (this.disabled) return;
            this.open = !this.open;
            if (this.open) {
                this.query = '';
                this.$nextTick(() => this.$refs.searchInput?.focus());
            }
        },
        choose(id) {
            if (this.disabled) return;
            this.selected = id;
            this.open = false;
            this.query = '';
        },
        clearSelection() {
            if (this.disabled) return;
            this.selected = null;
            this.query = '';
            this.open = true;
            this.$nextTick(() => this.$refs.searchInput?.focus());
        }
    }"
    x-on:click.outside="open = false; query = ''"
    x-on:keydown.escape.stop="open = false; query = ''"
    class="relative"
>
    @if($label !== '')
        <div class="flex items-center justify-between gap-2 mb-1">
            <span class="block text-xs font-semibold text-content-heading">
                {{ $label }}
                @if($required)
                    <span class="text-brand-secondary">*</span>
                @endif
            </span>
            <span class="text-[10px] font-medium text-content-muted" x-text="options.length + ' total'"></span>
        </div>
    @endif

    <div class="relative flex items-center">
        <button
            type="button"
            :disabled="disabled"
            aria-expanded="false"
            aria-haspopup="listbox"
            x-bind:aria-expanded="open ? 'true' : 'false'"
            x-on:click="toggle()"
            :class="disabled
                ? 'bg-surface-canvas/70 text-content-muted border-surface-border cursor-not-allowed opacity-70'
                : 'bg-surface-canvas text-content-heading cursor-pointer focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 {{ $hasError ? 'border-brand-secondary bg-brand-secondary/5' : 'border-surface-border' }}'"
            class="w-full px-3 py-2 pr-14 border rounded-xl text-xs flex items-center justify-between gap-2 text-left focus-visible:outline-none transition"
        >
            <span
                x-text="selectedLabel || @js($placeholder)"
                :class="selectedLabel
                    ? 'text-content-heading font-semibold truncate {{ $uppercase ? 'uppercase' : '' }}'
                    : 'text-content-muted truncate'"
            ></span>
            <x-heroicon-o-chevron-down class="w-4 h-4 shrink-0 transition-transform" ::class="open ? 'rotate-180 text-brand-primary' : 'text-content-muted'" aria-hidden="true" />
        </button>

        <button
            type="button"
            x-show="!disabled && selected !== null && selected !== ''"
            x-cloak
            x-on:click.stop="clearSelection()"
            aria-label="Clear {{ strtolower($label ?: 'selection') }}"
            class="absolute right-8 text-content-muted hover:text-content-heading px-1 cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
        >&times;</button>
    </div>

    <div
        x-show="open && !disabled"
        x-cloak
        role="listbox"
        class="absolute z-40 mt-1.5 w-full bg-surface-card rounded-xl border border-surface-border shadow-lg p-2.5 space-y-2"
    >
        <div class="flex items-center justify-between gap-2">
            <input
                x-ref="searchInput"
                type="text"
                x-model="query"
                placeholder="{{ $searchPlaceholder }}"
                class="w-full px-3 py-2 text-xs text-content-heading placeholder:text-content-muted bg-surface-canvas border border-brand-primary rounded-lg focus:bg-surface-card focus:outline-none"
            >
            <button
                type="button"
                x-show="query.length > 0"
                x-on:click="query = ''"
                class="text-[11px] font-semibold text-brand-primary hover:underline shrink-0 cursor-pointer"
            >Reset</button>
        </div>

        <div class="max-h-48 overflow-y-auto overscroll-contain divide-y divide-surface-border/60">
            <template x-for="opt in filtered" :key="opt.id">
                <button
                    type="button"
                    role="option"
                    x-bind:aria-selected="(String(selected) === String(opt.id)).toString()"
                    x-on:click="choose(opt.id)"
                    :class="String(selected) === String(opt.id)
                        ? 'bg-brand-tint-light text-brand-primary font-semibold'
                        : 'text-content-body hover:bg-surface-canvas hover:text-content-heading'"
                    class="w-full text-left px-3 py-2 text-xs rounded-lg cursor-pointer flex items-center justify-between transition-colors {{ $uppercase ? 'uppercase' : '' }}"
                >
                    <span x-text="opt.label"></span>
                    <x-heroicon-o-check x-show="String(selected) === String(opt.id)" class="w-4 h-4 text-brand-primary shrink-0" aria-hidden="true" />
                </button>
            </template>
            <div x-show="filtered.length === 0" class="py-3 px-3 text-center text-xs italic text-content-muted">
                {{ $emptyText }}
            </div>
        </div>
    </div>

    @if($hasError)
        <span class="text-brand-secondary text-[11px] mt-1 block font-medium">
            {{ $errors->first($errorKey) }}
        </span>
    @endif
</div>
