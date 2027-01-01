{{-- resources/views/livewire/academic-info.blade.php --}}
@php
    use Illuminate\Support\Str;

    $tabConfig = [
        'grade_levels' => ['label' => 'Grade Levels', 'singular' => 'Grade Level', 'placeholder' => 'Search grade level or code...'],
        'sections'     => ['label' => 'Sections',     'singular' => 'Section',     'placeholder' => 'Search section name...'],
        'departments'  => ['label' => 'Departments',  'singular' => 'Department',  'placeholder' => 'Search department or code...'],
        'strands'      => ['label' => 'Strands',      'singular' => 'Strand',      'placeholder' => 'Search strand or code...'],
        'advisers'     => ['label' => 'Advisers',     'singular' => 'Adviser',     'placeholder' => 'Search adviser name, email, dept...'],
    ];
    $currentTab = $tabConfig[$activeTab] ?? $tabConfig['grade_levels'];
    $modalSingular = $tabConfig[$modalType]['singular'] ?? 'Record';
@endphp

<div class="space-y-6">

    {{-- Header & Quick Actions --}}
    <section aria-label="Academic information header" class="bg-surface-card border border-surface-border rounded-2xl shadow-2xs px-4 sm:px-6 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-content-heading tracking-tight">Academic Information</h1>
            <p class="text-xs text-content-body mt-0.5">Manage grade levels, sections, academic departments, senior high strands, and faculty advisers.</p>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full md:w-auto">
            <div class="relative w-full sm:w-72">
                <label for="academic-search" class="sr-only">Search academic records</label>
                <input
                    wire:model.live.debounce.300ms="search"
                    type="text"
                    id="academic-search"
                    placeholder="{{ $currentTab['placeholder'] }}"
                    class="w-full pl-9 pr-9 py-2 text-xs bg-surface-canvas text-content-heading placeholder:text-content-muted border border-surface-border rounded-xl focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition"
                >
                <x-heroicon-o-magnifying-glass
                    wire:loading.remove
                    wire:target="search"
                    class="w-4 h-4 text-content-muted absolute left-3 top-2.5 pointer-events-none"
                    aria-hidden="true"
                />
                <svg
                    wire:loading
                    wire:target="search"
                    class="animate-spin w-4 h-4 text-brand-primary absolute left-3 top-2.5 pointer-events-none"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                @if(!empty($search))
                    <button
                        wire:click="$set('search', '')"
                        type="button"
                        class="absolute right-2.5 top-2 text-content-muted hover:text-content-heading text-xs cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                        aria-label="Clear search"
                    >
                        &times;
                    </button>
                @endif
            </div>

            <button
                wire:click="openCreate('{{ $activeTab }}')"
                wire:loading.attr="disabled"
                wire:target="openCreate"
                type="button"
                class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-white bg-brand-primary hover:bg-brand-primary-hover rounded-xl transition cursor-pointer flex items-center justify-center gap-1.5 shadow-2xs shrink-0 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand-primary/20"
            >
                <x-heroicon-o-plus class="w-4 h-4" aria-hidden="true" />
                <span>Add {{ $currentTab['singular'] }}</span>
            </button>
        </div>
    </section>

    {{-- Tabs & Searchable Hybrid Contextual Filter --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b border-surface-border pb-3">
        <div role="tablist" aria-label="Academic information categories" class="flex items-center gap-1.5 overflow-x-auto no-scrollbar py-0.5">
            @foreach ($tabConfig as $key => $meta)
                <button
                    wire:click="$set('activeTab', '{{ $key }}')"
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}"
                    class="px-3.5 py-2 text-xs font-semibold rounded-xl transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary {{ $activeTab === $key
                        ? 'bg-brand-primary text-white shadow-2xs'
                        : 'bg-surface-card text-content-body border border-surface-border hover:bg-surface-canvas hover:text-content-heading' }}"
                >
                    {{ $meta['label'] }}
                </button>
            @endforeach
        </div>

        @if ($activeTab === 'sections')
            @php
                $gradeFilterOptions = $allGradeLevels->map(fn ($gl) => [
                    'id'    => (string) $gl->id,
                    'label' => Str::title($gl->name),
                ])->values()->all();
            @endphp
            <div
                x-data="{
                    open: false,
                    query: '',
                    options: @js($gradeFilterOptions),
                    selectedId: @entangle('sectionGradeFilter').live,
                    get selectedLabel() {
                        const found = this.options.find(o => String(o.id) === String(this.selectedId));
                        return found ? found.label : '';
                    },
                    get filteredOptions() {
                        const q = this.query.trim().toLowerCase();
                        if (!q) return this.options;
                        return this.options.filter(o => o.label.toLowerCase().includes(q));
                    },
                    selectOption(opt) {
                        this.selectedId = String(opt.id);
                        this.query = opt.label;
                        this.open = false;
                    },
                    clearSelection() {
                        this.selectedId = '';
                        this.query = '';
                        this.open = false;
                    },
                    init() {
                        this.query = this.selectedLabel;
                        this.$watch('selectedId', () => {
                            if (!this.open) this.query = this.selectedLabel;
                        });
                    }
                }"
                @click.outside="open = false; query = selectedLabel"
                @keydown.escape.window="open = false; query = selectedLabel"
                class="relative w-full sm:w-72"
            >
                <label for="section-grade-filter-input" class="sr-only">Filter sections by grade level</label>
                <div class="relative flex items-center">
                    <input
                        id="section-grade-filter-input"
                        type="text"
                        x-model="query"
                        @focus="open = true; query = ''"
                        @input="open = true"
                        placeholder="All Grade Levels (type to filter)..."
                        autocomplete="off"
                        :aria-expanded="open.toString()"
                        class="w-full text-xs bg-surface-card text-content-heading placeholder:text-content-muted border border-surface-border rounded-xl pl-3 pr-16 py-2 focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition"
                    >
                    <button
                        type="button"
                        x-show="selectedId !== ''"
                        x-cloak
                        @click="clearSelection()"
                        aria-label="Clear grade level filter"
                        class="text-[11px] font-semibold text-content-muted hover:text-content-heading px-1.5 cursor-pointer"
                    >&times;</button>
                    <button
                        type="button"
                        @click="open = !open; if (open) { query = ''; $nextTick(() => $refs.gradeFilterSearch?.focus()); }"
                        aria-label="Toggle grade level options"
                        class="text-content-muted hover:text-content-heading pr-2.5 pl-1 cursor-pointer"
                    >
                        <x-heroicon-m-chevron-down class="w-4 h-4 transition-transform" ::class="{ 'rotate-180': open }" aria-hidden="true" />
                    </button>
                </div>

                <div
                    x-show="open"
                    x-cloak
                    class="absolute right-0 mt-1 w-full rounded-2xl border border-surface-border bg-surface-card shadow-xl z-30 overflow-hidden text-xs"
                >
                    <div class="p-2 border-b border-surface-border/70 bg-surface-canvas/70 flex items-center justify-between gap-2">
                        <input
                            type="text"
                            x-ref="gradeFilterSearch"
                            x-model="query"
                            @input.stop
                            placeholder="Filter grade levels..."
                            class="w-full text-xs rounded-lg border border-surface-border px-2 py-1 bg-surface-card text-content-heading placeholder:text-content-muted focus:border-brand-primary outline-none"
                        >
                        <span class="text-[10px] text-content-muted shrink-0" x-text="filteredOptions.length + '/' + options.length"></span>
                    </div>
                    <div class="max-h-56 overflow-y-auto overscroll-contain p-1 space-y-0.5">
                        <button
                            type="button"
                            @click="clearSelection()"
                            class="w-full px-3 py-2 text-left rounded-lg text-content-muted hover:bg-surface-canvas transition cursor-pointer"
                        >
                            All Grade Levels
                        </button>
                        <template x-for="opt in filteredOptions" :key="opt.id">
                            <button
                                type="button"
                                @click="selectOption(opt)"
                                :class="String(selectedId) === String(opt.id) ? 'bg-brand-tint-light text-brand-primary font-semibold' : 'text-content-heading hover:bg-surface-canvas'"
                                class="w-full px-3 py-2 text-left rounded-lg flex items-center justify-between gap-2 transition cursor-pointer"
                            >
                                <span class="truncate" x-text="opt.label"></span>
                                <x-heroicon-o-check x-show="String(selectedId) === String(opt.id)" class="w-3.5 h-3.5 text-brand-primary shrink-0" aria-hidden="true" />
                            </button>
                        </template>
                        <div x-show="filteredOptions.length === 0" class="px-3 py-3 text-content-muted text-center italic">No matching grade levels</div>
                    </div>
                </div>
            </div>
        @elseif ($activeTab === 'advisers')
            @php
                $deptFilterOptions = $allDepartments->map(fn ($d) => [
                    'id'    => (string) $d->id,
                    'label' => Str::title($d->name),
                ])->values()->all();
            @endphp
            <div
                x-data="{
                    open: false,
                    query: '',
                    options: @js($deptFilterOptions),
                    selectedId: @entangle('adviserDepartmentFilter').live,
                    get selectedLabel() {
                        const found = this.options.find(o => String(o.id) === String(this.selectedId));
                        return found ? found.label : '';
                    },
                    get filteredOptions() {
                        const q = this.query.trim().toLowerCase();
                        if (!q) return this.options;
                        return this.options.filter(o => o.label.toLowerCase().includes(q));
                    },
                    selectOption(opt) {
                        this.selectedId = String(opt.id);
                        this.query = opt.label;
                        this.open = false;
                    },
                    clearSelection() {
                        this.selectedId = '';
                        this.query = '';
                        this.open = false;
                    },
                    init() {
                        this.query = this.selectedLabel;
                        this.$watch('selectedId', () => {
                            if (!this.open) this.query = this.selectedLabel;
                        });
                    }
                }"
                @click.outside="open = false; query = selectedLabel"
                @keydown.escape.window="open = false; query = selectedLabel"
                class="relative w-full sm:w-72"
            >
                <label for="adviser-dept-filter-input" class="sr-only">Filter advisers by department</label>
                <div class="relative flex items-center">
                    <input
                        id="adviser-dept-filter-input"
                        type="text"
                        x-model="query"
                        @focus="open = true; query = ''"
                        @input="open = true"
                        placeholder="All Departments (type to filter)..."
                        autocomplete="off"
                        :aria-expanded="open.toString()"
                        class="w-full text-xs bg-surface-card text-content-heading placeholder:text-content-muted border border-surface-border rounded-xl pl-3 pr-16 py-2 focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition"
                    >
                    <button
                        type="button"
                        x-show="selectedId !== ''"
                        x-cloak
                        @click="clearSelection()"
                        aria-label="Clear department filter"
                        class="text-[11px] font-semibold text-content-muted hover:text-content-heading px-1.5 cursor-pointer"
                    >&times;</button>
                    <button
                        type="button"
                        @click="open = !open; if (open) { query = ''; $nextTick(() => $refs.deptFilterSearch?.focus()); }"
                        aria-label="Toggle department options"
                        class="text-content-muted hover:text-content-heading pr-2.5 pl-1 cursor-pointer"
                    >
                        <x-heroicon-m-chevron-down class="w-4 h-4 transition-transform" ::class="{ 'rotate-180': open }" aria-hidden="true" />
                    </button>
                </div>

                <div
                    x-show="open"
                    x-cloak
                    class="absolute right-0 mt-1 w-full rounded-2xl border border-surface-border bg-surface-card shadow-xl z-30 overflow-hidden text-xs"
                >
                    <div class="p-2 border-b border-surface-border/70 bg-surface-canvas/70 flex items-center justify-between gap-2">
                        <input
                            type="text"
                            x-ref="deptFilterSearch"
                            x-model="query"
                            @input.stop
                            placeholder="Filter departments..."
                            class="w-full text-xs rounded-lg border border-surface-border px-2 py-1 bg-surface-card text-content-heading placeholder:text-content-muted focus:border-brand-primary outline-none"
                        >
                        <span class="text-[10px] text-content-muted shrink-0" x-text="filteredOptions.length + '/' + options.length"></span>
                    </div>
                    <div class="max-h-56 overflow-y-auto overscroll-contain p-1 space-y-0.5">
                        <button
                            type="button"
                            @click="clearSelection()"
                            class="w-full px-3 py-2 text-left rounded-lg text-content-muted hover:bg-surface-canvas transition cursor-pointer"
                        >
                            All Departments
                        </button>
                        <template x-for="opt in filteredOptions" :key="opt.id">
                            <button
                                type="button"
                                @click="selectOption(opt)"
                                :class="String(selectedId) === String(opt.id) ? 'bg-brand-tint-light text-brand-primary font-semibold' : 'text-content-heading hover:bg-surface-canvas'"
                                class="w-full px-3 py-2 text-left rounded-lg flex items-center justify-between gap-2 transition cursor-pointer"
                            >
                                <span class="truncate" x-text="opt.label"></span>
                                <x-heroicon-o-check x-show="String(selectedId) === String(opt.id)" class="w-3.5 h-3.5 text-brand-primary shrink-0" aria-hidden="true" />
                            </button>
                        </template>
                        <div x-show="filteredOptions.length === 0" class="px-3 py-3 text-content-muted text-center italic">No matching departments</div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- Unified Data Table & Always-Visible Pagination Container --}}
    <div class="bg-surface-card border border-surface-border rounded-2xl shadow-2xs">
        <div
            wire:loading.flex
            wire:target="search,activeTab,sectionGradeFilter,adviserDepartmentFilter,perPage,previousPage,nextPage,gotoPage"
            class="items-center justify-center gap-2 py-2.5 text-xs font-medium text-brand-primary bg-brand-tint-light border-b border-surface-border rounded-t-2xl"
        >
            <span>Updating {{ strtolower($currentTab['label']) }}...</span>
        </div>

        <div class="overflow-x-auto rounded-t-2xl">
            <table class="min-w-full text-left border-collapse text-xs text-content-body">
                <thead>
                    <tr class="bg-surface-canvas border-b border-surface-border text-content-muted font-semibold uppercase text-[11px] tracking-wider">
                        @if (in_array($activeTab, ['grade_levels', 'departments', 'strands'], true))
                            <th scope="col" class="p-3 pl-4 whitespace-nowrap">Code</th>
                            <th scope="col" class="p-3 whitespace-nowrap">{{ $currentTab['singular'] }} Name</th>
                            @if ($activeTab === 'grade_levels')
                                <th scope="col" class="p-3 whitespace-nowrap">Sections</th>
                            @elseif ($activeTab === 'departments')
                                <th scope="col" class="p-3 whitespace-nowrap">Advisers</th>
                            @endif
                        @elseif ($activeTab === 'sections')
                            <th scope="col" class="p-3 pl-4 whitespace-nowrap">Grade Level</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Section Name</th>
                        @elseif ($activeTab === 'advisers')
                            <th scope="col" class="p-3 pl-4 whitespace-nowrap">Adviser Name</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Department</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Contact Number</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Email</th>
                        @endif
                        <th scope="col" class="p-3 pr-4 text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-border/70">
                    @forelse ($rows as $row)
                        <tr wire:key="{{ $activeTab }}-row-{{ $row->id }}" class="hover:bg-surface-canvas/70 transition-colors">
                            @if (in_array($activeTab, ['grade_levels', 'departments', 'strands'], true))
                                <td class="p-3 pl-4 font-mono font-semibold text-content-heading whitespace-nowrap">{{ strtoupper($row->code) }}</td>
                                <td class="p-3 font-bold text-content-heading whitespace-nowrap">{{ Str::title($row->name) }}</td>
                                @if ($activeTab === 'grade_levels')
                                    <td class="p-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-brand-tint-light text-brand-primary">
                                            {{ $row->sections_count }} {{ Str::plural('Section', $row->sections_count) }}
                                        </span>
                                    </td>
                                @elseif ($activeTab === 'departments')
                                    <td class="p-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-brand-tint-light text-brand-primary">
                                            {{ $row->advisers_count }} {{ Str::plural('Adviser', $row->advisers_count) }}
                                        </span>
                                    </td>
                                @endif
                            @elseif ($activeTab === 'sections')
                                <td class="p-3 pl-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-surface-canvas text-content-heading border border-surface-border">
                                        {{ isset($row->gradeLevel->name) ? Str::title($row->gradeLevel->name) : '—' }}
                                    </span>
                                </td>
                                <td class="p-3 font-bold text-content-heading whitespace-nowrap">{{ Str::title($row->name) }}</td>
                            @elseif ($activeTab === 'advisers')
                                <td class="p-3 pl-4 font-bold text-content-heading whitespace-nowrap">{{ Str::title($row->full_name) }}</td>
                                <td class="p-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-surface-canvas text-content-heading border border-surface-border">
                                        {{ isset($row->department->name) ? Str::title($row->department->name) : '—' }}
                                    </span>
                                </td>
                                <td class="p-3 font-mono text-[11px] text-content-body whitespace-nowrap">{{ $row->contact_number ?: 'N/A' }}</td>
                                <td class="p-3 text-content-body whitespace-nowrap">{{ $row->email ? Str::lower($row->email) : 'N/A' }}</td>
                            @endif

                            <td class="p-3 pr-4 text-right whitespace-nowrap space-x-1">
                                @if ($activeTab === 'grade_levels')
                                    <button
                                        wire:click="openCreate('sections', {{ $row->id }})"
                                        type="button"
                                        class="text-brand-primary hover:bg-brand-tint-light font-semibold px-2.5 py-1.5 rounded-lg transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                    >+ Section</button>
                                @elseif ($activeTab === 'departments')
                                    <button
                                        wire:click="openCreate('advisers', {{ $row->id }})"
                                        type="button"
                                        class="text-brand-primary hover:bg-brand-tint-light font-semibold px-2.5 py-1.5 rounded-lg transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                    >+ Adviser</button>
                                @endif
                                <button
                                    wire:click="openEdit('{{ $activeTab }}', {{ $row->id }})"
                                    type="button"
                                    class="text-brand-primary hover:bg-brand-tint-light font-semibold px-2.5 py-1.5 rounded-lg transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                >Edit</button>
                                <button
                                    wire:click="confirmDelete('{{ $activeTab }}', {{ $row->id }})"
                                    type="button"
                                    class="text-brand-secondary hover:bg-brand-secondary/10 font-semibold px-2.5 py-1.5 rounded-lg transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-secondary"
                                >Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-10">
                                <p class="text-xs font-semibold text-content-heading">No {{ strtolower($currentTab['label']) }} found</p>
                                <p class="text-[11px] text-content-muted mt-1">No {{ strtolower($currentTab['label']) }} found matching your criteria.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Always-Visible Pagination Footer --}}
        <div wire:key="academic-pagination-footer-{{ $activeTab }}" class="px-4 py-3 border-t border-surface-border bg-surface-canvas/50 rounded-b-2xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3 text-xs text-content-body">
                <span>
                    Showing
                    <strong class="text-content-heading">{{ $rows->firstItem() ?? 0 }}</strong>
                    to
                    <strong class="text-content-heading">{{ $rows->lastItem() ?? 0 }}</strong>
                    of
                    <strong class="text-content-heading">{{ $rows->total() }}</strong>
                    entries
                </span>

                <div class="flex items-center gap-1">
                    <span class="text-content-muted">Show:</span>
                    @foreach ([10, 25, 50] as $size)
                        <button
                            type="button"
                            wire:click="$set('perPage', {{ $size }})"
                            class="px-2 py-0.5 rounded-md border border-surface-border text-[11px] font-semibold transition cursor-pointer {{ $perPage === $size ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light' }}"
                        >
                            {{ $size }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($rows->lastPage() > 1)
                <nav aria-label="Pagination Navigation" class="flex items-center gap-1.5 overflow-x-auto self-start sm:self-auto">
                    <button
                        type="button"
                        wire:click="previousPage('{{ $pageName }}')"
                        wire:loading.attr="disabled"
                        @if ($rows->onFirstPage()) disabled @endif
                        class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ $rows->onFirstPage() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                    >
                        Prev
                    </button>

                    @for ($page = 1; $page <= $rows->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="{{ $activeTab }}-page-btn-{{ $page }}"
                            wire:click="gotoPage({{ $page }}, '{{ $pageName }}')"
                            wire:loading.attr="disabled"
                            aria-current="{{ $rows->currentPage() === $page ? 'page' : 'false' }}"
                            class="min-w-7 px-2 py-1 rounded-lg border text-xs font-semibold transition cursor-pointer {{ $rows->currentPage() === $page ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading border-surface-border hover:bg-brand-tint-light' }}"
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage('{{ $pageName }}')"
                        wire:loading.attr="disabled"
                        @if (! $rows->hasMorePages()) disabled @endif
                        class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ ! $rows->hasMorePages() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                    >
                        Next
                    </button>
                </nav>
            @endif
        </div>
    </div>

    {{-- Unified Create / Edit Modal --}}
    @if ($showModal)
        <div
            x-data
            @keydown.escape.window="$wire.closeModal()"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
            aria-labelledby="academic-modal-title"
        >
            <div wire:click="closeModal" class="fixed inset-0 bg-content-heading/55 backdrop-blur-2xs transition-opacity"></div>

            <div class="relative bg-surface-card rounded-2xl shadow-xl w-full {{ $modalType === 'advisers' ? 'max-w-lg' : 'max-w-md' }} z-10 max-h-[90dvh] flex flex-col overflow-visible border border-surface-border">
                <div class="bg-surface-canvas px-6 py-4 border-b border-surface-border flex justify-between items-center shrink-0 rounded-t-2xl">
                    <h3 id="academic-modal-title" class="text-sm font-bold text-content-heading">
                        {{ $editingId ? "Edit {$modalSingular}" : "Add {$modalSingular}" }}
                    </h3>
                    <button
                        wire:click="closeModal"
                        type="button"
                        aria-label="Close modal"
                        class="text-content-muted hover:text-content-heading text-lg font-bold cursor-pointer p-1 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                    >&times;</button>
                </div>

                <form wire:submit="save" class="p-6 space-y-4 overflow-y-auto">
                    @if (in_array($modalType, ['grade_levels', 'departments', 'strands'], true))
                        <div>
                            <label for="entity-code" class="block text-xs font-semibold text-content-heading mb-1">
                                Code <span class="text-brand-secondary">*</span>
                            </label>
                            <input
                                id="entity-code"
                                type="text"
                                wire:model="code"
                                maxlength="30"
                                placeholder="{{ match($modalType) {
                                    'grade_levels' => 'e.g. G7, G11',
                                    'departments'  => 'e.g. JHS, SHS',
                                    'strands'      => 'e.g. STEM, ABM',
                                    default        => 'Enter code...',
                                } }}"
                                class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 font-mono uppercase focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('code') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                            >
                            @error('code') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label for="entity-name" class="block text-xs font-semibold text-content-heading mb-1">
                                {{ $modalSingular }} Name <span class="text-brand-secondary">*</span>
                            </label>
                            <input
                                id="entity-name"
                                type="text"
                                wire:model="name"
                                maxlength="120"
                                placeholder="{{ match($modalType) {
                                    'grade_levels' => 'e.g. Grade 7, Grade 11',
                                    'departments'  => 'e.g. Senior High School',
                                    'strands'      => 'e.g. Science, Technology, Engineering, and Mathematics',
                                    default        => 'Enter name...',
                                } }}"
                                class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('name') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                            >
                            @error('name') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>
                    @elseif ($modalType === 'sections')
                        @php $comboboxItems = $allGradeLevels; $comboboxLabel = 'Grade Level'; @endphp
                        @include('livewire.partials.academic-parent-combobox')

                        <div>
                            <label for="section-name" class="block text-xs font-semibold text-content-heading mb-1">
                                Section Name <span class="text-brand-secondary">*</span>
                            </label>
                            <input
                                id="section-name"
                                type="text"
                                wire:model="name"
                                maxlength="100"
                                placeholder="e.g. St. Matthew, Einstein"
                                class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('name') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                            >
                            @error('name') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                        </div>
                    @elseif ($modalType === 'advisers')
                        @php $comboboxItems = $allDepartments; $comboboxLabel = 'Department'; @endphp
                        @include('livewire.partials.academic-parent-combobox')

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="adv-first" class="block text-xs font-semibold text-content-heading mb-1">
                                    First Name <span class="text-brand-secondary">*</span>
                                </label>
                                <input
                                    id="adv-first"
                                    type="text"
                                    wire:model="first_name"
                                    maxlength="100"
                                    class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('first_name') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                                >
                                @error('first_name') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="adv-middle" class="block text-xs font-semibold text-content-heading mb-1">Middle Name</label>
                                <input
                                    id="adv-middle"
                                    type="text"
                                    wire:model="middle_name"
                                    maxlength="100"
                                    class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('middle_name') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                                >
                                @error('middle_name') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="adv-last" class="block text-xs font-semibold text-content-heading mb-1">
                                    Last Name <span class="text-brand-secondary">*</span>
                                </label>
                                <input
                                    id="adv-last"
                                    type="text"
                                    wire:model="last_name"
                                    maxlength="100"
                                    class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('last_name') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                                >
                                @error('last_name') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                            <div>
                                <label for="adv-phone" class="block text-xs font-semibold text-content-heading mb-1">
                                    Contact Number <span class="text-brand-secondary">*</span>
                                </label>
                                <input
                                    id="adv-phone"
                                    type="text"
                                    wire:model="contact_number"
                                    maxlength="20"
                                    placeholder="e.g. 09171234567"
                                    class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 font-mono focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('contact_number') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                                >
                                @error('contact_number') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="adv-email" class="block text-xs font-semibold text-content-heading mb-1">
                                    Email Address <span class="text-brand-secondary">*</span>
                                </label>
                                <input
                                    id="adv-email"
                                    type="email"
                                    wire:model="email"
                                    maxlength="100"
                                    required
                                    placeholder="adviser@school.edu.ph"
                                    class="w-full text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border p-2.5 focus:bg-surface-card focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition @error('email') border-brand-secondary bg-brand-secondary/5 @else border-surface-border @enderror"
                                >
                                @error('email') <span class="text-[11px] text-brand-secondary mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    @endif

                    <div class="mt-6 flex flex-col-reverse sm:flex-row justify-end gap-2 sm:gap-3 pt-3 border-t border-surface-border/70">
                        <button
                            wire:click="closeModal"
                            type="button"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-content-body bg-surface-canvas border border-surface-border hover:text-content-heading rounded-xl cursor-pointer transition-colors"
                        >
                            Cancel
                        </button>

                        @if (! $editingId)
                            <button
                                wire:click="save(true)"
                                wire:loading.attr="disabled"
                                wire:target="save"
                                type="button"
                                class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-brand-primary bg-brand-tint-light border border-brand-primary/25 rounded-xl hover:bg-brand-primary/15 cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50 transition-colors"
                            >
                                <span wire:loading wire:target="save" class="animate-spin rounded-full h-3.5 w-3.5 border-b-2 border-brand-primary"></span>
                                <span>Create &amp; Add More</span>
                            </button>
                        @endif

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-white bg-brand-primary rounded-xl hover:bg-brand-primary-hover cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50 transition-colors shadow-2xs"
                        >
                            <span wire:loading wire:target="save" class="animate-spin rounded-full h-3.5 w-3.5 border-b-2 border-white"></span>
                            <span>{{ $editingId ? 'Save Changes' : "Create {$modalSingular}" }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($showDeleteModal)
        <div
            x-data
            @keydown.escape.window="$wire.closeDeleteModal()"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-modal-title"
        >
            <div wire:click="closeDeleteModal" class="fixed inset-0 bg-content-heading/55 backdrop-blur-2xs transition-opacity"></div>

            <div class="relative bg-surface-card rounded-2xl shadow-xl w-full max-w-sm z-10 p-6 text-center space-y-4 border border-surface-border">
                <div class="w-12 h-12 rounded-full bg-brand-secondary/15 text-brand-secondary flex items-center justify-center mx-auto shrink-0">
                    <x-heroicon-o-exclamation-triangle class="w-6 h-6" aria-hidden="true" />
                </div>

                <div>
                    <h3 id="delete-modal-title" class="text-base font-bold text-content-heading">
                        Delete {{ str($deleteType)->singular()->replace('_', ' ')->title() }}
                    </h3>
                    <p class="text-xs text-content-body mt-1">Are you sure you want to delete this record? This action cannot be undone.</p>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-center gap-2 sm:gap-3 pt-2">
                    <button
                        wire:click="closeDeleteModal"
                        type="button"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-content-body bg-surface-canvas border border-surface-border hover:text-content-heading rounded-xl cursor-pointer transition-colors"
                    >
                        Cancel
                    </button>
                    <button
                        wire:click="deleteItem"
                        wire:loading.attr="disabled"
                        wire:target="deleteItem"
                        type="button"
                        class="w-full sm:w-auto px-4 py-2 text-xs font-semibold text-white bg-brand-secondary rounded-xl hover:opacity-90 cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50 transition-opacity shadow-2xs"
                    >
                        <span wire:loading wire:target="deleteItem" class="animate-spin rounded-full h-3.5 w-3.5 border-b-2 border-white"></span>
                        <span>Delete</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
