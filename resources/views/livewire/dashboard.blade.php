{{-- resources/views/livewire/dashboard.blade.php --}}
@php
    use Illuminate\Support\Str;
@endphp

<div class="space-y-6">

    {{-- Top Page Header --}}
    <section aria-label="Dashboard overview header" class="bg-surface-card rounded-2xl border border-surface-border shadow-2xs px-4 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-lg font-semibold text-content-heading tracking-tight">Library Dashboard</h1>
            <p class="text-xs text-content-body mt-0.5">
                Overview of accessioned holdings, active loans, overdue alerts, and recent transactions
            </p>
        </div>
        <span class="inline-flex items-center gap-2 text-xs font-medium px-3 py-1.5 rounded-xl bg-surface-canvas text-content-body border border-surface-border/80 self-start sm:self-auto">
            <span class="w-2 h-2 rounded-full bg-brand-primary" aria-hidden="true"></span>
            {{ now()->format('M d, Y') }}
        </span>
    </section>

    {{-- Key Stats / Metrics Grid --}}
    <section aria-label="Key library metrics" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- Total Accessioned --}}
        <div class="bg-surface-card p-5 rounded-2xl border border-surface-border hover:border-brand-primary/40 shadow-2xs flex items-start justify-between gap-4 transition-colors">
            <div>
                <p class="text-[11px] font-semibold text-content-muted uppercase tracking-wider">Total Accessioned</p>
                <p class="text-2xl font-bold text-content-heading mt-1.5 tabular-nums">{{ number_format($totalAccessioned) }}</p>
                <p class="text-[11px] font-medium text-brand-secondary mt-1.5 tabular-nums">
                    Unaccessioned: {{ number_format($unaccessionedCount) }}
                </p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-brand-tint-light text-brand-primary font-semibold flex items-center justify-center shrink-0" aria-hidden="true">
                📦
            </div>
        </div>

        {{-- Active Borrows --}}
        <div class="bg-surface-card p-5 rounded-2xl border border-surface-border hover:border-brand-primary/40 shadow-2xs flex items-start justify-between gap-4 transition-colors">
            <div>
                <p class="text-[11px] font-semibold text-content-muted uppercase tracking-wider">Active Borrows</p>
                <p class="text-2xl font-bold text-brand-primary mt-1.5 tabular-nums">{{ number_format($activeBorrows) }}</p>
                <p class="text-[11px] text-content-body mt-1.5">Currently checked out</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-brand-tint text-brand-primary font-semibold flex items-center justify-center shrink-0" aria-hidden="true">
                📖
            </div>
        </div>

        {{-- Overdue Assets --}}
        <div class="bg-surface-card p-5 rounded-2xl border border-surface-border hover:border-brand-secondary/40 shadow-2xs flex items-start justify-between gap-4 transition-colors">
            <div>
                <p class="text-[11px] font-semibold text-content-muted uppercase tracking-wider">Overdue Assets</p>
                <p class="text-2xl font-bold text-brand-secondary mt-1.5 tabular-nums">{{ number_format($overdueBooks) }}</p>
                <p class="text-[11px] text-content-body mt-1.5">Past scheduled due date</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-brand-secondary/15 text-brand-secondary font-semibold flex items-center justify-center shrink-0" aria-hidden="true">
                ⚠️
            </div>
        </div>

        {{-- Total Borrowers --}}
        <div class="bg-surface-card p-5 rounded-2xl border border-surface-border hover:border-brand-primary/40 shadow-2xs flex items-start justify-between gap-4 transition-colors">
            <div>
                <p class="text-[11px] font-semibold text-content-muted uppercase tracking-wider">Total Borrowers</p>
                <p class="text-2xl font-bold text-content-heading mt-1.5 tabular-nums">{{ number_format($totalPatrons) }}</p>
                <p class="text-[11px] text-content-body mt-1.5">Registered patrons</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-brand-tint-light text-brand-primary font-semibold flex items-center justify-center shrink-0" aria-hidden="true">
                👥
            </div>
        </div>
    </section>

    {{-- Graphical Section: Side-by-Side Charts --}}
    <section aria-label="Accession analytics" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <livewire:dashboard.accession-chart lazy />
        <livewire:dashboard.accession-trend-chart lazy />
    </section>

    {{-- Layout Grid: Overdue Alerts (1/3) & Recent Transactions (2/3) --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">

        {{-- Overdue Alerts Section --}}
        <section
            aria-label="Overdue alerts"
            class="bg-surface-card rounded-2xl border border-surface-border shadow-2xs p-4 sm:p-5 flex flex-col space-y-4"
        >
            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-content-heading flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-brand-secondary animate-pulse" aria-hidden="true"></span>
                            Overdue Alerts
                        </h2>
                        <p class="text-xs text-content-body mt-0.5">Priority unreturned loans</p>
                    </div>
                    <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-brand-secondary/15 text-brand-secondary whitespace-nowrap tabular-nums">
                        {{ $overdueAlerts->total() }} Urgent
                    </span>
                </div>

                @if ($overdueAlerts->total() > 0)
                    <button
                        type="button"
                        wire:click="sendAllOverdueEmails"
                        wire:loading.attr="disabled"
                        wire:target="sendAllOverdueEmails"
                        class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold bg-brand-primary hover:bg-brand-primary-hover text-white transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                    >
                        <span wire:loading.remove wire:target="sendAllOverdueEmails">Notify All Overdue Patrons</span>
                        <span wire:loading.inline-flex wire:target="sendAllOverdueEmails" class="items-center gap-1.5">
                            <span class="w-3 h-3 rounded-full border-2 border-white border-t-transparent animate-spin" aria-hidden="true"></span>
                            Sending Notices...
                        </span>
                    </button>
                @endif
            </div>

            {{-- Subtle Loading Bar for Overdue Alerts --}}
            <div wire:loading.flex wire:target="alertPerPage,previousPage,nextPage,gotoPage,search,resetFilters" class="items-center gap-2 text-xs text-brand-secondary font-medium">
                <span class="w-2 h-2 rounded-full bg-brand-secondary animate-ping" aria-hidden="true"></span>
                <span>Updating overdue alerts...</span>
            </div>

            <div class="space-y-3 overflow-y-auto max-h-[420px] pr-1">
                @forelse ($overdueAlerts as $alert)
                    @php
                        $alertBorrower = trim(($alert->patron?->first_name ?? '') . ' ' . ($alert->patron?->last_name ?? ''));
                        $alertTitle = $alert->accession?->catalog?->title ? Str::title($alert->accession->catalog->title) : 'Unknown Title';
                        $patronEmail = trim((string) ($alert->patron?->email ?? ''));
                        $hasValidEmail = $patronEmail !== '' && filter_var($patronEmail, FILTER_VALIDATE_EMAIL);
                    @endphp
                    <article wire:key="overdue-alert-{{ $alert->id }}" class="p-3.5 rounded-xl border border-brand-secondary/20 bg-brand-secondary/5 flex flex-col justify-between gap-2.5 transition-colors hover:border-brand-secondary/40 hover:bg-brand-secondary/10">
                        <div>
                            <p class="text-xs font-semibold text-content-heading">
                                {{ $alertBorrower !== '' ? Str::title($alertBorrower) : 'Borrower' }}
                            </p>
                            <p class="text-xs text-content-body truncate mt-0.5" title="{{ $alertTitle }}">
                                {{ $alertTitle }}
                            </p>
                            @if ($alert->accession?->accession_number)
                                <p class="text-[11px] font-mono text-content-muted mt-0.5">
                                    #{{ Str::upper((string) $alert->accession->accession_number) }}
                                </p>
                            @endif
                        </div>

                        <div class="flex items-center justify-between gap-2 text-[11px] text-brand-secondary font-medium pt-2 border-t border-surface-border/70">
                            <span>Due: {{ $alert->due_at ? $alert->due_at->format('M d, Y') : 'N/A' }}</span>
                            <span>{{ $alert->due_at ? $alert->due_at->diffForHumans() : '' }}</span>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-1">
                            <span class="text-[11px] text-content-muted truncate" title="{{ $hasValidEmail ? $patronEmail : 'No valid email on file' }}">
                                {{ $hasValidEmail ? $patronEmail : 'No email' }}
                            </span>

                            <button
                                type="button"
                                wire:click="sendOverdueEmail({{ $alert->id }})"
                                wire:loading.attr="disabled"
                                wire:target="sendOverdueEmail({{ $alert->id }})"
                                @if (! $hasValidEmail) disabled @endif
                                class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary {{ $hasValidEmail ? 'bg-surface-card text-brand-primary border border-brand-primary/30 hover:bg-brand-tint-light cursor-pointer' : 'bg-surface-canvas text-content-muted border border-surface-border opacity-60 cursor-not-allowed' }}"
                            >
                                <span wire:loading.remove wire:target="sendOverdueEmail({{ $alert->id }})">Send Email</span>
                                <span wire:loading.inline-flex wire:target="sendOverdueEmail({{ $alert->id }})" class="items-center gap-1">
                                    <span class="w-2.5 h-2.5 rounded-full border-2 border-brand-primary border-t-transparent animate-spin" aria-hidden="true"></span>
                                    Sending...
                                </span>
                            </button>
                        </div>
                    </article>
                @empty
                    <div class="text-center py-12 px-4 rounded-xl bg-surface-canvas border border-dashed border-surface-border">
                        <p class="text-xs font-semibold text-content-heading">No overdue assets right now</p>
                        <p class="text-[11px] text-content-muted mt-1">All active loans are within their scheduled return window.</p>
                    </div>
                @endforelse
            </div>

            {{-- Always-Visible Overdue Alerts Pagination Footer --}}
            <div wire:key="overdue-alerts-pagination-footer" class="px-3 py-2.5 border border-surface-border rounded-xl bg-surface-canvas/50 flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-content-body">
                    <span>
                        Showing
                        <strong class="text-content-heading">{{ $overdueAlerts->firstItem() ?? 0 }}</strong>
                        to
                        <strong class="text-content-heading">{{ $overdueAlerts->lastItem() ?? 0 }}</strong>
                        of
                        <strong class="text-content-heading">{{ $overdueAlerts->total() }}</strong>
                        entries
                    </span>

                    <div class="flex items-center gap-1">
                        <span class="text-content-muted">Show:</span>
                        @foreach ([5, 10, 25] as $size)
                            <button
                                type="button"
                                wire:click="$set('alertPerPage', {{ $size }})"
                                wire:loading.attr="disabled"
                                class="px-2 py-0.5 rounded-md border border-surface-border text-[11px] font-semibold transition cursor-pointer {{ $alertPerPage === $size ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light' }}"
                            >
                                {{ $size }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($overdueAlerts->lastPage() > 1)
                    <nav aria-label="Overdue Alerts Pagination" class="flex items-center gap-1 overflow-x-auto pt-1 border-t border-surface-border/70">
                        <button
                            type="button"
                            wire:click="previousPage('overdueAlertsPage')"
                            wire:loading.attr="disabled"
                            @if ($overdueAlerts->onFirstPage()) disabled @endif
                            class="px-2 py-1 rounded-lg border border-surface-border text-[11px] font-semibold transition {{ $overdueAlerts->onFirstPage() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Prev
                        </button>

                        @for ($page = 1; $page <= $overdueAlerts->lastPage(); $page++)
                            <button
                                type="button"
                                wire:key="alert-page-btn-{{ $page }}"
                                wire:click="gotoPage({{ $page }}, 'overdueAlertsPage')"
                                wire:loading.attr="disabled"
                                aria-current="{{ $overdueAlerts->currentPage() === $page ? 'page' : 'false' }}"
                                class="min-w-6 px-1.5 py-1 rounded-lg border text-[11px] font-semibold transition cursor-pointer {{ $overdueAlerts->currentPage() === $page ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading border-surface-border hover:bg-brand-tint-light' }}"
                            >
                                {{ $page }}
                            </button>
                        @endfor

                        <button
                            type="button"
                            wire:click="nextPage('overdueAlertsPage')"
                            wire:loading.attr="disabled"
                            @if (! $overdueAlerts->hasMorePages()) disabled @endif
                            class="px-2 py-1 rounded-lg border border-surface-border text-[11px] font-semibold transition {{ ! $overdueAlerts->hasMorePages() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Next
                        </button>
                    </nav>
                @endif
            </div>
        </section>

        {{-- Recent Activity / Transactions Section --}}
        <section
            aria-label="Recent transactions"
            x-data="{
                statusOptions: [
                    { value: 'all', label: 'All' },
                    { value: 'borrowed', label: 'Borrowed' },
                    { value: 'overdue', label: 'Overdue' },
                    { value: 'returned', label: 'Returned' },
                ]
            }"
            class="xl:col-span-2 bg-surface-card rounded-2xl border border-surface-border shadow-2xs p-4 sm:p-5 space-y-4"
        >
            <div class="flex flex-col gap-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-content-heading">Recent Transactions</h2>
                        <p class="text-xs text-content-body">Filter by status or search accession number, title, author, borrower, or ID</p>
                    </div>

                    {{-- Status Filter Pills --}}
                    <div role="group" aria-label="Filter transactions by status" class="inline-flex items-center flex-wrap rounded-xl bg-surface-canvas p-1 border border-surface-border/80 self-start sm:self-auto shrink-0">
                        <template x-for="opt in statusOptions" :key="opt.value">
                            <button
                                type="button"
                                @click="$wire.set('statusFilter', opt.value)"
                                :class="$wire.statusFilter === opt.value
                                    ? 'bg-brand-primary text-white shadow-2xs'
                                    : 'text-content-body hover:text-content-heading'"
                                class="px-3 py-1 rounded-lg text-[11px] font-semibold whitespace-nowrap transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary"
                                x-text="opt.label"
                            ></button>
                        </template>
                    </div>
                </div>

                {{-- Search Bar --}}
                <div class="relative w-full">
                    <label for="dashboard-transaction-search" class="sr-only">Search transactions</label>
                    <input
                        id="dashboard-transaction-search"
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        wire:keydown.escape="$set('search', '')"
                        placeholder="Search accession #, title, author, borrower name, or ID..."
                        class="w-full pl-9 pr-9 py-2 text-xs rounded-xl bg-surface-canvas text-content-heading placeholder:text-content-muted border border-surface-border focus:border-brand-primary focus:ring-4 focus:ring-brand-primary/15 outline-none transition"
                    />
                    <span class="absolute left-3 top-2.5 text-content-muted text-xs pointer-events-none" aria-hidden="true">🔍</span>

                    @if ($search !== '' || $statusFilter !== 'all')
                        <button
                            type="button"
                            wire:click="resetFilters"
                            wire:loading.attr="disabled"
                            aria-label="Clear search and status filters"
                            class="absolute right-2.5 top-2 text-xs font-semibold text-content-muted hover:text-content-heading cursor-pointer"
                        >
                            ✕
                        </button>
                    @endif
                </div>
            </div>

            {{-- Subtle Loading Bar --}}
            <div wire:loading.flex wire:target="search,statusFilter,perPage,resetFilters,previousPage,nextPage,gotoPage" class="items-center gap-2 text-xs text-brand-primary font-medium">
                <span class="w-2 h-2 rounded-full bg-brand-primary animate-ping" aria-hidden="true"></span>
                <span>Updating transactions...</span>
            </div>

            {{-- Transactions Table --}}
            <div class="overflow-x-auto border border-surface-border rounded-xl">
                <table class="w-full text-left border-collapse text-xs text-content-body">
                    <thead>
                        <tr class="bg-surface-canvas border-b border-surface-border text-content-muted font-semibold uppercase text-[11px] tracking-wider">
                            <th scope="col" class="p-3 pl-4 whitespace-nowrap">Accession #</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Title</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Author</th>
                            <th scope="col" class="p-3 whitespace-nowrap">ID #</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Borrower Name</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Type</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Borrowed</th>
                            <th scope="col" class="p-3 whitespace-nowrap">Due Date</th>
                            <th scope="col" class="p-3 pr-4 whitespace-nowrap">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-border/70">
                        @forelse ($recentTransactions as $transaction)
                            @php
                                $patronTypeName = Str::lower(trim((string) ($transaction->patron?->patronType?->name ?? '')));
                                $displayTitle = $transaction->accession?->catalog?->title
                                    ? Str::title($transaction->accession->catalog->title)
                                    : 'Unknown Title';
                                $displayAuthor = $transaction->accession?->catalog?->author?->name
                                    ? Str::title($transaction->accession->catalog->author->name)
                                    : 'N/A';
                                $fullBorrowerName = trim(($transaction->patron?->first_name ?? '') . ' ' . ($transaction->patron?->last_name ?? ''));
                                $displayBorrower = $fullBorrowerName !== '' ? Str::title($fullBorrowerName) : 'N/A';
                                $displayPatronType = $transaction->patron?->patronType?->name
                                    ? Str::title($transaction->patron->patronType->name)
                                    : 'N/A';
                            @endphp
                            <tr wire:key="dashboard-tx-{{ $transaction->id }}" class="hover:bg-surface-canvas/70 transition-colors">
                                <td class="p-3 pl-4 uppercase whitespace-nowrap font-mono font-medium text-content-heading">
                                    {{ $transaction->accession?->accession_number ? Str::upper((string) $transaction->accession->accession_number) : 'N/A' }}
                                </td>
                                <td class="p-3 text-content-heading max-w-52 truncate font-medium" title="{{ $displayTitle }}">
                                    {{ $displayTitle }}
                                </td>
                                <td class="p-3 text-content-body max-w-44 truncate" title="{{ $displayAuthor }}">
                                    {{ $displayAuthor }}
                                </td>
                                <td class="p-3 whitespace-nowrap font-mono text-content-muted">
                                    {{ $transaction->patron?->school_id ? Str::upper((string) $transaction->patron->school_id) : 'N/A' }}
                                </td>
                                <td class="p-3 font-medium text-content-heading whitespace-nowrap">
                                    {{ $displayBorrower }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-medium bg-surface-canvas text-content-heading border border-surface-border/80">
                                        {{ $displayPatronType }}
                                    </span>
                                </td>
                                <td class="p-3 whitespace-nowrap text-content-body tabular-nums">
                                    {{ $transaction->borrowed_at ? $transaction->borrowed_at->format('M d, Y') : 'N/A' }}
                                </td>
                                <td class="p-3 whitespace-nowrap text-content-body tabular-nums">
                                    @if ($patronTypeName === 'student')
                                        {{ $transaction->due_at ? $transaction->due_at->format('M d, Y') : 'N/A' }}
                                    @else
                                        N/A
                                    @endif
                                </td>
                                <td class="p-3 pr-4 whitespace-nowrap">
                                    @if ($transaction->returned_at)
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-brand-tint-light text-brand-primary">
                                            Returned
                                        </span>
                                    @elseif ($transaction->due_at && $transaction->due_at->isPast())
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-brand-secondary/15 text-brand-secondary">
                                            Overdue
                                        </span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-brand-tint text-content-heading">
                                            Borrowed
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-10 px-4">
                                    <p class="text-xs font-semibold text-content-heading">No matching circulation transactions found</p>
                                    <p class="text-[11px] text-content-muted mt-1">Try adjusting your search query or status filter.</p>
                                    @if ($search !== '' || $statusFilter !== 'all')
                                        <button
                                            type="button"
                                            wire:click="resetFilters"
                                            wire:loading.attr="disabled"
                                            class="mt-3 inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold bg-brand-primary text-white hover:bg-brand-primary-hover transition cursor-pointer"
                                        >
                                            Reset Filters
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Always-Visible Pagination Footer --}}
            <div wire:key="dashboard-transactions-pagination-footer" class="px-3 sm:px-4 py-3 border border-surface-border rounded-xl bg-surface-canvas/50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3 text-xs text-content-body">
                    <span>
                        Showing
                        <strong class="text-content-heading">{{ $recentTransactions->firstItem() ?? 0 }}</strong>
                        to
                        <strong class="text-content-heading">{{ $recentTransactions->lastItem() ?? 0 }}</strong>
                        of
                        <strong class="text-content-heading">{{ $recentTransactions->total() }}</strong>
                        entries
                    </span>

                    <div class="flex items-center gap-1">
                        <span class="text-content-muted">Show:</span>
                        @foreach ([10, 25, 50] as $size)
                            <button
                                type="button"
                                wire:click="$set('perPage', {{ $size }})"
                                wire:loading.attr="disabled"
                                class="px-2 py-0.5 rounded-md border border-surface-border text-[11px] font-semibold transition cursor-pointer {{ $perPage === $size ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light' }}"
                            >
                                {{ $size }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($recentTransactions->lastPage() > 1)
                    <nav aria-label="Dashboard Transactions Pagination" class="flex items-center gap-1.5 overflow-x-auto self-start sm:self-auto">
                        <button
                            type="button"
                            wire:click="previousPage('dashboardTransactionsPage')"
                            wire:loading.attr="disabled"
                            @if ($recentTransactions->onFirstPage()) disabled @endif
                            class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ $recentTransactions->onFirstPage() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Prev
                        </button>

                        @for ($page = 1; $page <= $recentTransactions->lastPage(); $page++)
                            <button
                                type="button"
                                wire:key="dtx-page-btn-{{ $page }}"
                                wire:click="gotoPage({{ $page }}, 'dashboardTransactionsPage')"
                                wire:loading.attr="disabled"
                                aria-current="{{ $recentTransactions->currentPage() === $page ? 'page' : 'false' }}"
                                class="min-w-7 px-2 py-1 rounded-lg border text-xs font-semibold transition cursor-pointer {{ $recentTransactions->currentPage() === $page ? 'bg-brand-primary text-white border-brand-primary' : 'bg-surface-card text-content-heading border-surface-border hover:bg-brand-tint-light' }}"
                            >
                                {{ $page }}
                            </button>
                        @endfor

                        <button
                            type="button"
                            wire:click="nextPage('dashboardTransactionsPage')"
                            wire:loading.attr="disabled"
                            @if (! $recentTransactions->hasMorePages()) disabled @endif
                            class="px-2.5 py-1 rounded-lg border border-surface-border text-xs font-semibold transition {{ ! $recentTransactions->hasMorePages() ? 'bg-surface-canvas text-content-muted opacity-50 cursor-not-allowed' : 'bg-surface-card text-content-heading hover:bg-brand-tint-light cursor-pointer' }}"
                        >
                            Next
                        </button>
                    </nav>
                @endif
            </div>
        </section>

    </div>
</div>
