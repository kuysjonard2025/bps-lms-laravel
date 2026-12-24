{{-- resources/views/livewire/circulation-policy.blade.php --}}
@php
    use Illuminate\Support\Str;
@endphp

<div class="space-y-6">
    {{-- Page Header --}}
    <section aria-label="Circulation policies header" class="bg-surface-card border border-surface-border rounded-2xl shadow-2xs px-4 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-content-heading tracking-tight">Circulation Policies</h1>
            <p class="text-xs text-content-body mt-0.5">
                Borrowing limits apply to <span class="font-semibold text-content-heading">{{ Str::headline($studentTypeName) }}</span> patrons; damage &amp; lost charges are handled in Circulations.
            </p>
        </div>

        <button
            wire:click="openCreateModal"
            wire:loading.attr="disabled"
            wire:target="openCreateModal,switchTab"
            type="button"
            class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-brand-primary hover:bg-brand-primary-hover rounded-xl shadow-2xs transition cursor-pointer shrink-0 disabled:opacity-50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand-primary/20"
        >
            @if ($activeTab === 'limits')
                <x-heroicon-o-pencil-square class="w-4 h-4" aria-hidden="true" />
                <span>{{ $limit ? 'Update ' . Str::headline($studentTypeName) . ' Limit' : 'Set ' . Str::headline($studentTypeName) . ' Limit' }}</span>
            @else
                <x-heroicon-o-plus class="w-4 h-4" aria-hidden="true" />
                <span>Add Asset Rule</span>
            @endif
        </button>
    </section>

    {{-- Tabs & Search Bar --}}
    <div class="bg-surface-card rounded-2xl border border-surface-border shadow-2xs overflow-hidden">
        <div class="px-4 sm:px-6 pt-4 border-b border-surface-border flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div role="tablist" aria-label="Circulation policy categories" class="flex gap-6 overflow-x-auto">
                <button
                    wire:click="switchTab('circulation')"
                    wire:loading.attr="disabled"
                    wire:target="switchTab"
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeTab === 'circulation' ? 'true' : 'false' }}"
                    class="pb-3.5 text-xs font-semibold border-b-2 transition-colors cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary {{ $activeTab === 'circulation' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-content-muted hover:text-content-heading' }}"
                >
                    Circulation Penalties
                </button>
                <button
                    wire:click="switchTab('limits')"
                    wire:loading.attr="disabled"
                    wire:target="switchTab"
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeTab === 'limits' ? 'true' : 'false' }}"
                    class="pb-3.5 text-xs font-semibold border-b-2 transition-colors cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary {{ $activeTab === 'limits' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-content-muted hover:text-content-heading' }}"
                >
                    Penalty Loan Limit
                </button>
            </div>

            @if ($activeTab === 'circulation')
                <div class="pb-3 md:pb-3.5 w-full md:w-72">
                    <label for="policy-search" class="sr-only">Search asset type</label>
                    <div class="relative">
                        <input
                            id="policy-search"
                            wire:model.live.debounce.300ms="search"
                            type="text"
                            placeholder="Search Asset Type..."
                            class="w-full pl-9 pr-8 py-1.5 text-xs bg-surface-canvas text-content-heading placeholder:text-content-muted rounded-xl border border-surface-border focus:bg-surface-card focus:outline-none focus:ring-4 focus:ring-brand-primary/15 focus:border-brand-primary transition"
                        >
                        <x-heroicon-o-magnifying-glass class="w-4 h-4 text-content-muted absolute left-3 top-2 pointer-events-none" aria-hidden="true" />
                        @if ($search !== '')
                            <button
                                wire:click="$set('search', '')"
                                type="button"
                                aria-label="Clear asset type search"
                                class="absolute right-2.5 top-1.5 text-content-muted hover:text-content-heading text-xs cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                            >&times;</button>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- TAB 1: Circulation Penalties --}}
        @if ($activeTab === 'circulation')
            <div wire:loading.flex wire:target="search,perPage,previousPage,nextPage,gotoPage,switchTab" class="items-center justify-center gap-2 py-2.5 text-xs font-medium text-brand-primary bg-brand-tint-light border-b border-surface-border">
                <span>Updating penalty rules...</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-surface-border text-left">
                    <thead class="bg-surface-canvas text-[11px] font-semibold uppercase tracking-wider text-content-muted">
                        <tr>
                            <th scope="col" class="px-4 sm:px-6 py-3 whitespace-nowrap">ASSET TYPE</th>
                            <th scope="col" class="px-4 sm:px-6 py-3 whitespace-nowrap">DAILY FINE FORMULA</th>
                            <th scope="col" class="px-4 sm:px-6 py-3 whitespace-nowrap">LOST AFTER (OVERDUE)</th>
                            <th scope="col" class="px-4 sm:px-6 py-3 text-right whitespace-nowrap">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-border/70 text-xs text-content-body">
                        @forelse ($policies as $policy)
                            <tr wire:key="policy-row-{{ $policy->id }}" class="hover:bg-surface-canvas/70 transition-colors">
                                <td class="px-4 sm:px-6 py-3.5 font-semibold text-content-heading whitespace-nowrap">
                                    {{ $policy->assetType?->name ? Str::headline($policy->assetType->name) : 'N/A' }}
                                </td>
                                <td class="px-4 sm:px-6 py-3.5 font-medium text-content-heading whitespace-nowrap">
                                    Unit Price &divide; {{ $policy->lost_after_days }} {{ Str::plural('Day', $policy->lost_after_days) }}
                                </td>
                                <td class="px-4 sm:px-6 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-brand-secondary/15 text-brand-secondary">
                                        After {{ $policy->lost_after_days }} {{ Str::plural('Day', $policy->lost_after_days) }} &rarr; Lost
                                    </span>
                                </td>
                                <td class="px-4 sm:px-6 py-3.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            wire:click="editPolicy({{ $policy->id }})"
                                            type="button"
                                            class="px-2.5 py-1 text-xs font-semibold text-brand-primary hover:bg-brand-tint-light rounded-lg transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            wire:click="confirmDeletePolicy({{ $policy->id }})"
                                            type="button"
                                            class="px-2.5 py-1 text-xs font-semibold text-brand-secondary hover:bg-brand-secondary/10 rounded-lg transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-secondary"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center">
                                    <p class="text-xs font-semibold text-content-heading">No Asset Penalty Rules Found</p>
                                    <p class="text-[11px] text-content-muted mt-1">Click <span class="font-semibold text-content-body">Add Asset Rule</span> to create one.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Always-Visible Pagination Footer --}}
            <div wire:key="circulation-policies-pagination-footer" class="px-4 sm:px-6 py-3 border-t border-surface-border bg-surface-canvas/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3 text-xs text-content-body">
                    <span>
                        Showing
                        <strong class="text-content-heading">{{ $policies->firstItem() ?? 0 }}</strong>
                        to
                        <strong class="text-content-heading">{{ $policies->lastItem() ?? 0 }}</strong>
                        of
                        <strong class="text-content-heading">{{ $policies->total() }}</strong>
                        entries
                    </span>

                    <div class="flex items-center gap-1">
                        <span class="text-content-muted">Show:</span>
                        @foreach ([10, 25, 50] as $size)
                            <button
                                type="button"
                                wire:key="cp-perpage-{{ $size }}"
                                wire:click="$set('perPage', {{ $size }})"
                                wire:loading.attr="disabled"
                                class="px-2 py-0.5 rounded-md border border-surface-border text-[11px] font-semibold transition cursor-pointer {{ $perPage === $size ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light' }}"
                            >
                                {{ $size }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($policies->lastPage() > 1)
                    <nav aria-label="Pagination Navigation" class="flex items-center gap-1.5 overflow-x-auto self-start sm:self-auto">
                        <button
                            type="button"
                            wire:click="previousPage('policiesPage')"
                            wire:loading.attr="disabled"
                            @if ($policies->onFirstPage()) disabled @endif
                            class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ $policies->onFirstPage() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Prev
                        </button>

                        @for ($page = 1; $page <= $policies->lastPage(); $page++)
                            <button
                                type="button"
                                wire:key="cp-page-btn-{{ $page }}"
                                wire:click="gotoPage({{ $page }}, 'policiesPage')"
                                wire:loading.attr="disabled"
                                aria-current="{{ $policies->currentPage() === $page ? 'page' : 'false' }}"
                                class="min-w-7 px-2 py-1 rounded-lg border text-xs font-semibold transition cursor-pointer {{ $policies->currentPage() === $page ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading border-surface-border hover:bg-brand-tint-light' }}"
                            >
                                {{ $page }}
                            </button>
                        @endfor

                        <button
                            type="button"
                            wire:click="nextPage('policiesPage')"
                            wire:loading.attr="disabled"
                            @if (! $policies->hasMorePages()) disabled @endif
                            class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ ! $policies->hasMorePages() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Next
                        </button>
                    </nav>
                @endif
            </div>
        @endif

        {{-- TAB 2: Penalty Loan Limit (Student Only) --}}
        @if ($activeTab === 'limits')
            <div class="p-4 sm:p-6 space-y-4">
                @if ($limit)
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-surface-canvas border border-surface-border rounded-2xl p-5">
                        <div>
                            <p class="text-xs font-medium text-content-muted">Applies To</p>
                            <p class="text-base font-bold text-content-heading mt-1">{{ Str::headline($limit->patronType?->name ?? $studentTypeName) }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-content-muted">Maximum Borrow Limit</p>
                            <p class="text-base font-bold text-brand-primary mt-1">{{ $limit->max_borrow_limit }} {{ Str::plural('Item', $limit->max_borrow_limit) }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-content-muted">Loan Duration</p>
                            <p class="text-base font-bold text-content-heading mt-1">{{ $limit->loan_duration_days }} {{ Str::plural('Day', $limit->loan_duration_days) }}</p>
                        </div>
                    </div>
                @else
                    <div class="text-center py-10 border border-dashed border-surface-border rounded-2xl bg-surface-canvas/50">
                        <p class="text-xs sm:text-sm font-semibold text-content-heading">No {{ Str::headline($studentTypeName) }} Loan Limit Configured Yet.</p>
                        <p class="text-xs text-content-muted mt-1">Set the maximum borrow count and loan duration for {{ Str::headline($studentTypeName) }} patrons.</p>
                        <button
                            wire:click="editLimit()"
                            type="button"
                            class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-brand-primary hover:bg-brand-primary-hover rounded-xl cursor-pointer shadow-2xs transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand-primary/20"
                        >
                            Set {{ Str::headline($studentTypeName) }} Loan Limit
                        </button>
                    </div>
                @endif

                <p class="text-xs text-content-muted">
                    Teachers are exempt from due-date loan limits; minor damage, severe damage, and lost items are handled directly in Circulations.
                </p>
            </div>
        @endif
    </div>

    {{-- Penalty Policy Modal --}}
    @if ($showModal)
        @php
            $assetTypeOptions = $assetTypes
                ->map(fn ($type) => ['id' => (int) $type->id, 'label' => Str::headline($type->name)])
                ->values()
                ->all();
        @endphp

        <div
            wire:key="cp-policy-modal-{{ $policy_id ?? 'new' }}"
            x-data
            x-on:keydown.escape.window="$wire.closeModal()"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="policy-modal-title"
        >
            <div wire:click="closeModal" class="fixed inset-0 bg-content-heading/55 backdrop-blur-2xs"></div>

            <div class="relative bg-surface-card rounded-2xl shadow-xl w-full max-w-lg z-10 border border-surface-border max-h-[90dvh] overflow-y-auto">
                <div class="px-6 py-4 bg-surface-canvas border-b border-surface-border flex items-center justify-between rounded-t-2xl">
                    <h2 id="policy-modal-title" class="text-sm font-bold text-content-heading">
                        {{ $isEditing ? 'Edit Asset Rule' : 'Create Asset Rule' }}
                    </h2>
                    <button
                        wire:click="closeModal"
                        type="button"
                        aria-label="Close modal"
                        class="text-content-muted hover:text-content-heading text-xl font-bold leading-none cursor-pointer p-1 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                    >&times;</button>
                </div>

                <form wire:submit="save" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="policy-patron-type" class="block text-xs font-semibold text-content-heading mb-1">Patron Type</label>
                            <input
                                id="policy-patron-type"
                                type="text"
                                value="{{ Str::headline($studentTypeName) }}"
                                disabled
                                class="w-full text-xs rounded-xl border border-surface-border bg-surface-canvas text-content-muted px-3 py-2 cursor-not-allowed"
                            >
                        </div>

                        <div
                            wire:key="cp-asset-type-combo-{{ $policy_id ?? 'new' }}"
                            x-data="{
                                open: false,
                                query: '',
                                selectedId: @entangle('asset_type_id'),
                                options: @js($assetTypeOptions),
                                get filtered() {
                                    const q = this.query.trim().toLowerCase();
                                    if (!q) return this.options;
                                    return this.options.filter(o => String(o.label).toLowerCase().includes(q));
                                },
                                get selectedLabel() {
                                    if (this.selectedId === null || this.selectedId === '') return '';
                                    const found = this.options.find(o => Number(o.id) === Number(this.selectedId));
                                    return found ? found.label : '';
                                },
                                choose(opt) {
                                    this.selectedId = opt.id;
                                    this.query = '';
                                    this.open = false;
                                },
                                clearSelection() {
                                    this.selectedId = null;
                                    this.query = '';
                                }
                            }"
                            x-on:click.outside="open = false; query = ''"
                            x-on:keydown.escape.stop="open = false; query = ''"
                            class="relative"
                        >
                            <label for="policy-asset-type-search" class="block text-xs font-semibold text-content-heading mb-1">
                                Asset Type <span class="text-brand-secondary">*</span>
                            </label>

                            <div class="relative">
                                <input
                                    id="policy-asset-type-search"
                                    type="text"
                                    x-model="query"
                                    x-on:focus="open = true"
                                    x-on:input="open = true"
                                    :placeholder="selectedLabel || 'Search or select asset type...'"
                                    autocomplete="off"
                                    aria-expanded="false"
                                    aria-haspopup="listbox"
                                    x-bind:aria-expanded="open ? 'true' : 'false'"
                                    class="w-full text-xs rounded-xl border pl-3 pr-8 py-2 bg-surface-canvas text-content-heading placeholder:text-content-muted focus:bg-surface-card focus:outline-none focus:ring-4 focus:ring-brand-primary/15 focus:border-brand-primary transition @error('asset_type_id') border-brand-secondary @else border-surface-border @enderror"
                                >
                                <button
                                    type="button"
                                    x-show="selectedId !== null || query.length > 0"
                                    x-cloak
                                    x-on:click="clearSelection()"
                                    aria-label="Clear selected asset type"
                                    class="absolute right-2.5 top-2 text-content-muted hover:text-content-heading text-xs cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                >&times;</button>
                            </div>

                            <p x-show="selectedLabel && !open" x-cloak class="text-[11px] text-brand-primary font-medium mt-1">
                                Selected: <span x-text="selectedLabel"></span>
                            </p>

                            <div
                                x-show="open"
                                x-cloak
                                role="listbox"
                                aria-label="Asset types"
                                class="absolute z-30 mt-1.5 w-full max-h-48 overflow-y-auto rounded-xl border border-surface-border bg-surface-card shadow-lg divide-y divide-surface-border/60"
                            >
                                <template x-for="opt in filtered" :key="opt.id">
                                    <button
                                        type="button"
                                        role="option"
                                        x-bind:aria-selected="(Number(selectedId) === Number(opt.id)).toString()"
                                        x-on:click="choose(opt)"
                                        :class="Number(selectedId) === Number(opt.id) ? 'bg-brand-tint-light text-brand-primary font-semibold' : 'text-content-heading hover:bg-surface-canvas'"
                                        class="w-full text-left px-3 py-2 text-xs transition-colors cursor-pointer flex items-center justify-between"
                                    >
                                        <span x-text="opt.label"></span>
                                    </button>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-3 text-xs text-content-muted text-center">
                                    No matching asset types found.
                                </div>
                            </div>

                            @error('asset_type_id') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="policy-lost-after-days" class="block text-xs font-semibold text-content-heading mb-1">
                            Lost After (Overdue Days) <span class="text-brand-secondary">*</span>
                        </label>
                        <input
                            id="policy-lost-after-days"
                            wire:model="lost_after_days"
                            type="number"
                            min="1"
                            max="365"
                            class="w-full text-xs font-mono rounded-xl border px-3 py-2 bg-surface-canvas text-content-heading focus:bg-surface-card focus:outline-none focus:ring-4 focus:ring-brand-primary/15 focus:border-brand-primary transition @error('lost_after_days') border-brand-secondary @else border-surface-border @enderror"
                        >
                        <p class="text-[11px] text-content-muted mt-1">
                            Daily fine equals <span class="font-medium text-content-heading">Item Unit Price &divide; Lost After Days</span>. Passing this overdue threshold marks the item as <span class="font-medium text-content-heading">Lost</span>.
                        </p>
                        @error('lost_after_days') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-3 border-t border-surface-border/70 flex flex-col-reverse sm:flex-row justify-end gap-2.5">
                        <button
                            wire:click="closeModal"
                            type="button"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-content-body bg-surface-canvas border border-surface-border hover:text-content-heading rounded-xl cursor-pointer transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-white bg-brand-primary hover:bg-brand-primary-hover rounded-xl cursor-pointer disabled:opacity-50 transition-colors shadow-2xs"
                        >
                            <span wire:loading.remove wire:target="save">{{ $isEditing ? 'Update Rule' : 'Save Rule' }}</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Student Loan Limit Modal --}}
    @if ($showLimitModal)
        <div
            wire:key="cp-limit-modal-{{ $limit_id ?? 'new' }}"
            x-data
            x-on:keydown.escape.window="$wire.closeLimitModal()"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="limit-modal-title"
        >
            <div wire:click="closeLimitModal" class="fixed inset-0 bg-content-heading/55 backdrop-blur-2xs"></div>

            <div class="relative bg-surface-card rounded-2xl shadow-xl w-full max-w-md z-10 overflow-hidden border border-surface-border">
                <div class="px-6 py-4 bg-surface-canvas border-b border-surface-border flex items-center justify-between">
                    <h2 id="limit-modal-title" class="text-sm font-bold text-content-heading">
                        {{ $isEditing ? 'Update ' . Str::headline($studentTypeName) . ' Loan Limit' : 'Set ' . Str::headline($studentTypeName) . ' Loan Limit' }}
                    </h2>
                    <button
                        wire:click="closeLimitModal"
                        type="button"
                        aria-label="Close modal"
                        class="text-content-muted hover:text-content-heading text-xl font-bold leading-none cursor-pointer p-1 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                    >&times;</button>
                </div>

                <form wire:submit="save" class="p-6 space-y-4">
                    <div>
                        <label for="limit-patron-type" class="block text-xs font-semibold text-content-heading mb-1">Patron Type</label>
                        <input
                            id="limit-patron-type"
                            type="text"
                            value="{{ Str::headline($studentTypeName) }}"
                            disabled
                            class="w-full text-xs rounded-xl border border-surface-border bg-surface-canvas text-content-muted px-3 py-2 cursor-not-allowed"
                        >
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="limit-max-borrow" class="block text-xs font-semibold text-content-heading mb-1">
                                Max Borrow Limit <span class="text-brand-secondary">*</span>
                            </label>
                            <input
                                id="limit-max-borrow"
                                wire:model="max_borrow_limit"
                                type="number"
                                min="1"
                                max="20"
                                class="w-full text-xs font-mono rounded-xl border px-3 py-2 bg-surface-canvas text-content-heading focus:bg-surface-card focus:outline-none focus:ring-4 focus:ring-brand-primary/15 focus:border-brand-primary transition @error('max_borrow_limit') border-brand-secondary @else border-surface-border @enderror"
                            >
                            @error('max_borrow_limit') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label for="limit-loan-duration" class="block text-xs font-semibold text-content-heading mb-1">
                                Loan Duration (Days) <span class="text-brand-secondary">*</span>
                            </label>
                            <input
                                id="limit-loan-duration"
                                wire:model="loan_duration_days"
                                type="number"
                                min="1"
                                max="60"
                                class="w-full text-xs font-mono rounded-xl border px-3 py-2 bg-surface-canvas text-content-heading focus:bg-surface-card focus:outline-none focus:ring-4 focus:ring-brand-primary/15 focus:border-brand-primary transition @error('loan_duration_days') border-brand-secondary @else border-surface-border @enderror"
                            >
                            @error('loan_duration_days') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="pt-3 border-t border-surface-border/70 flex flex-col-reverse sm:flex-row justify-end gap-2.5">
                        <button
                            wire:click="closeLimitModal"
                            type="button"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-content-body bg-surface-canvas border border-surface-border hover:text-content-heading rounded-xl cursor-pointer transition-colors"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-white bg-brand-primary hover:bg-brand-primary-hover rounded-xl cursor-pointer disabled:opacity-50 transition-colors shadow-2xs"
                        >
                            <span wire:loading.remove wire:target="save">{{ $isEditing ? 'Update ' . Str::headline($studentTypeName) . ' Limit' : 'Save ' . Str::headline($studentTypeName) . ' Limit' }}</span>
                            <span wire:loading wire:target="save">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($showDeleteModal)
        <div
            wire:key="cp-delete-modal-{{ $policyIdBeingDeleted ?? 'none' }}"
            x-data
            x-on:keydown.escape.window="$wire.closeDeleteModal()"
            class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="policy-delete-modal-title"
        >
            <div wire:click="closeDeleteModal" class="fixed inset-0 bg-content-heading/55 backdrop-blur-2xs"></div>

            <div class="relative bg-surface-card rounded-2xl shadow-xl max-w-sm w-full p-6 border border-surface-border space-y-4 z-10 text-center">
                <div class="w-12 h-12 bg-brand-secondary/15 text-brand-secondary rounded-full flex items-center justify-center mx-auto">
                    <x-heroicon-o-exclamation-triangle class="w-6 h-6" aria-hidden="true" />
                </div>

                <div>
                    <h2 id="policy-delete-modal-title" class="text-sm sm:text-base font-bold text-content-heading">Confirm Deletion</h2>
                    <p class="text-xs text-content-body mt-1">Are you sure you want to delete this asset penalty rule? This action cannot be undone.</p>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-center gap-2 sm:gap-3 pt-2">
                    <button
                        type="button"
                        wire:click="closeDeleteModal"
                        class="w-full sm:w-auto px-4 py-2 bg-surface-canvas border border-surface-border rounded-xl text-xs font-semibold text-content-body hover:text-content-heading cursor-pointer transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        wire:click="deletePolicy"
                        wire:loading.attr="disabled"
                        wire:target="deletePolicy"
                        class="w-full sm:w-auto px-4 py-2 bg-brand-secondary rounded-xl text-xs font-semibold text-white hover:opacity-90 flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 transition-opacity"
                    >
                        <span wire:loading wire:target="deletePolicy" class="animate-spin h-3.5 w-3.5 border-2 border-white border-t-transparent rounded-full"></span>
                        <span>Delete</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
