{{-- resources/views/livewire/partials/academic-parent-combobox.blade.php --}}
@php
    $comboboxId = 'academic-parent-combobox-' . ($modalType ?? 'default');
    $normalizedItems = collect($comboboxItems ?? [])->map(fn ($item) => [
        'id'   => (int) data_get($item, 'id'),
        'name' => (string) data_get($item, 'name', ''),
    ])->values()->all();
@endphp

<div
    wire:key="parent-combo-{{ $modalType ?? 'default' }}"
    x-data="{
        open: false,
        query: '',
        selected: @entangle('parent_id').live,
        items: @js($normalizedItems),
        formatTitle(val) {
            return String(val || '')
                .trim()
                .replace(/\s+/g, ' ')
                .replace(/\b\w/g, ch => ch.toUpperCase());
        },
        get selectedItem() {
            return this.items.find(i => Number(i.id) === Number(this.selected)) || null;
        },
        get displayValue() {
            return this.selectedItem ? this.formatTitle(this.selectedItem.name) : '';
        },
        get filtered() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter(i => this.formatTitle(i.name).toLowerCase().includes(q));
        },
        openDropdown() {
            this.open = true;
            this.$nextTick(() => this.$refs.filterInput?.focus());
        },
        select(item) {
            this.selected = Number(item.id);
            this.query = '';
            this.open = false;
        },
        clear() {
            this.selected = null;
            this.query = '';
            this.openDropdown();
        }
    }"
    @click.outside="open = false; query = '';"
    @keydown.escape.stop="open = false; query = '';"
    class="relative"
>
    <div class="flex items-center justify-between gap-2">
        <label for="{{ $comboboxId }}" class="block text-xs font-semibold text-content-heading">
            {{ $comboboxLabel }} <span class="text-brand-secondary">*</span>
        </label>
        <span class="text-[10px] font-medium text-content-muted" x-text="items.length + ' total'"></span>
    </div>

    <div class="relative mt-1">
        <input
            id="{{ $comboboxId }}"
            type="text"
            readonly
            :value="displayValue"
            @click="openDropdown()"
            :aria-expanded="open.toString()"
            aria-haspopup="listbox"
            placeholder="Select {{ strtolower($comboboxLabel) }}..."
            class="w-full text-xs rounded-xl border p-2.5 pr-16 bg-surface-canvas text-content-heading placeholder:text-content-muted focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition cursor-pointer @error('parent_id') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
        >
        <div class="absolute inset-y-0 right-0 flex items-center pr-2.5 gap-1">
            <button
                x-show="selected !== null && selected !== ''"
                x-cloak
                @click.stop="clear()"
                type="button"
                aria-label="Clear selection"
                title="Clear selection"
                class="text-content-muted hover:text-content-heading p-0.5 rounded cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
            >
                <x-heroicon-o-x-mark class="w-3.5 h-3.5" aria-hidden="true" />
            </button>
            <button
                @click.stop="open ? (open = false, query = '') : openDropdown()"
                type="button"
                aria-label="Toggle {{ strtolower($comboboxLabel) }} list"
                class="text-content-muted hover:text-content-heading p-0.5 rounded cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
            >
                <x-heroicon-o-chevron-down class="w-4 h-4 transition-transform" ::class="{ 'rotate-180': open }" aria-hidden="true" />
            </button>
        </div>
    </div>

    <div
        x-show="open"
        x-cloak
        role="listbox"
        class="absolute z-40 mt-1 w-full rounded-2xl bg-surface-card text-xs text-content-body shadow-xl border border-surface-border overflow-hidden"
    >
        <div class="p-2 border-b border-surface-border/70 bg-surface-canvas/70 space-y-1.5">
            <input
                type="text"
                x-ref="filterInput"
                x-model="query"
                @input.stop
                placeholder="Type to search all {{ strtolower($comboboxLabel) }}s..."
                autocomplete="off"
                class="w-full text-xs rounded-xl border border-surface-border px-2.5 py-1.5 bg-surface-card text-content-heading placeholder:text-content-muted focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition"
            >
            <div class="flex items-center justify-between px-1 text-[10px] text-content-muted">
                <span x-text="filtered.length + ' matching'"></span>
                <button
                    type="button"
                    x-show="query.length > 0"
                    @click="query = ''"
                    class="text-brand-primary hover:underline font-medium cursor-pointer"
                >
                    Reset filter
                </button>
            </div>
        </div>

        <div class="max-h-56 overflow-y-auto overscroll-contain p-1 space-y-0.5">
            <template x-for="item in filtered" :key="item.id">
                <button
                    type="button"
                    role="option"
                    :aria-selected="(Number(selected) === Number(item.id)).toString()"
                    @click="select(item)"
                    class="w-full text-left px-3 py-2 rounded-lg hover:bg-brand-tint-light hover:text-brand-primary flex items-center justify-between gap-2 cursor-pointer transition-colors"
                    :class="{ 'bg-brand-tint-light font-semibold text-brand-primary': Number(selected) === Number(item.id) }"
                >
                    <span class="truncate" x-text="formatTitle(item.name)"></span>
                    <x-heroicon-o-check x-show="Number(selected) === Number(item.id)" class="w-3.5 h-3.5 text-brand-primary shrink-0" aria-hidden="true" />
                </button>
            </template>
            <div x-show="filtered.length === 0" class="px-3 py-3 text-content-muted text-center italic">
                No matching {{ strtolower($comboboxLabel) }}s found.
            </div>
        </div>
    </div>

    @error('parent_id')
        <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span>
    @enderror
</div>
