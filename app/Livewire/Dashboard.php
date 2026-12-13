<?php // app/Livewire/Dashboard.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Accession;
use App\Models\Circulation;
use App\Models\Patron;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class Dashboard extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';

    public string $statusFilter = 'all';

    public int $perPage = 10;

    public int $alertPerPage = 5;

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        $allowedRoles = ['admin', 'super-admin', 'librarian', 'staff'];

        $hasAccess = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole($allowedRoles)
            : in_array(Str::lower(trim((string) ($user->role ?? ''))), $allowedRoles, true);

        if (! $hasAccess) {
            $this->dispatch('toast', message: 'You are not authorized to access dashboard records.', type: 'error');

            return false;
        }

        return true;
    }

    private function normalizeLower(?string $value, int $maxLength = 100): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }

        return $clean;
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public function updatedSearch(): void
    {
        $this->search = $this->normalizeLower($this->search);
        $this->resetPage('dashboardTransactionsPage');
        $this->resetPage('overdueAlertsPage');
    }

    public function updatedStatusFilter(): void
    {
        $status = Str::lower(trim($this->statusFilter));
        $this->statusFilter = in_array($status, ['all', 'borrowed', 'overdue', 'returned'], true)
            ? $status
            : 'all';
        $this->resetPage('dashboardTransactionsPage');
    }

    public function updatedPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('dashboardTransactionsPage');
    }

    public function updatedAlertPerPage(mixed $value): void
    {
        $allowed = [5, 10, 25];
        $this->alertPerPage = in_array((int) $value, $allowed, true) ? (int) $value : 5;
        $this->resetPage('overdueAlertsPage');
    }

    public function resetFilters(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->search = '';
        $this->statusFilter = 'all';
        $this->resetErrorBag();
        $this->resetPage('dashboardTransactionsPage');
        $this->resetPage('overdueAlertsPage');
    }

    #[Layout('components.layouts.app')]
    #[Title('Dashboard')]
    public function render()
    {
        $likeOperator = $this->likeOperator();
        $now = now();

        $totalAccessioned = 0;
        $unaccessionedCount = 0;
        $activeBorrows = 0;
        $overdueBooks = 0;
        $totalPatrons = 0;
        /** @var LengthAwarePaginator $overdueAlerts */
        $overdueAlerts = new Paginator([], 0, $this->alertPerPage, 1, [
            'pageName' => 'overdueAlertsPage',
        ]);
        /** @var LengthAwarePaginator $recentTransactions */
        $recentTransactions = new Paginator([], 0, $this->perPage, 1, [
            'pageName' => 'dashboardTransactionsPage',
        ]);

        if (! $this->ensureAuthorized()) {
            return view('livewire.dashboard', [
                'totalAccessioned'   => $totalAccessioned,
                'unaccessionedCount' => $unaccessionedCount,
                'activeBorrows'      => $activeBorrows,
                'overdueBooks'       => $overdueBooks,
                'totalPatrons'       => $totalPatrons,
                'overdueAlerts'      => $overdueAlerts,
                'recentTransactions' => $recentTransactions,
            ]);
        }

        try {
            $totalAccessioned = Accession::query()->count();
            $unaccessionedCount = Accession::query()
                ->where(function (Builder $q): void {
                    $q->whereNull('accession_number')
                        ->orWhere('accession_number', '');
                })
                ->count();

            $activeBorrows = Circulation::query()
                ->whereNull('returned_at')
                ->count();

            $overdueBooks = Circulation::query()
                ->whereNull('returned_at')
                ->where('due_at', '<', $now)
                ->count();

            $totalPatrons = Patron::query()->count();

            $searchTerm = $this->normalizeLower($this->search);
            $term = '%' . addcslashes($searchTerm, '%_\\') . '%';

            $overdueAlerts = Circulation::query()
                ->with(['patron', 'accession.catalog'])
                ->whereNull('returned_at')
                ->where('due_at', '<', $now)
                ->when($searchTerm !== '', function (Builder $q) use ($likeOperator, $term): void {
                    $q->where(function (Builder $sub) use ($likeOperator, $term): void {
                        $sub->whereHas('patron', function (Builder $p) use ($likeOperator, $term): void {
                            $p->where('first_name', $likeOperator, $term)
                                ->orWhere('last_name', $likeOperator, $term)
                                ->orWhere('school_id', $likeOperator, $term);
                        })
                            ->orWhereHas('accession', function (Builder $a) use ($likeOperator, $term): void {
                                $a->where('accession_number', $likeOperator, $term)
                                    ->orWhereHas('catalog', function (Builder $c) use ($likeOperator, $term): void {
                                        $c->where('title', $likeOperator, $term);
                                    });
                            });
                    });
                })
                ->orderBy('due_at', 'asc')
                ->paginate($this->alertPerPage, ['*'], 'overdueAlertsPage');

            $recentTransactions = Circulation::query()
                ->with([
                    'patron.patronType',
                    'accession.catalog.author',
                    'user',
                ])
                ->when($searchTerm !== '', function (Builder $q) use ($likeOperator, $term): void {
                    $q->where(function (Builder $sub) use ($likeOperator, $term): void {
                        $sub->whereHas('patron', function (Builder $p) use ($likeOperator, $term): void {
                            $p->where('first_name', $likeOperator, $term)
                                ->orWhere('last_name', $likeOperator, $term)
                                ->orWhere('school_id', $likeOperator, $term);
                        })
                            ->orWhereHas('accession', function (Builder $a) use ($likeOperator, $term): void {
                                $a->where('accession_number', $likeOperator, $term)
                                    ->orWhereHas('catalog', function (Builder $c) use ($likeOperator, $term): void {
                                        $c->where('title', $likeOperator, $term)
                                            ->orWhereHas('author', function (Builder $auth) use ($likeOperator, $term): void {
                                                $auth->where('name', $likeOperator, $term);
                                            });
                                    });
                            });
                    });
                })
                ->when($this->statusFilter !== 'all', function (Builder $q) use ($now): void {
                    if ($this->statusFilter === 'returned') {
                        $q->whereNotNull('returned_at');
                    } elseif ($this->statusFilter === 'overdue') {
                        $q->whereNull('returned_at')
                            ->where('due_at', '<', $now);
                    } elseif ($this->statusFilter === 'borrowed') {
                        $q->whereNull('returned_at')
                            ->where(function (Builder $sub) use ($now): void {
                                $sub->whereNull('due_at')
                                    ->orWhere('due_at', '>=', $now);
                            });
                    }
                })
                ->latest()
                ->paginate($this->perPage, ['*'], 'dashboardTransactionsPage');
        } catch (Throwable $e) {
            Log::error('Dashboard render error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            $this->dispatch(
                'toast',
                type: 'error',
                message: 'Unable to load latest dashboard records. Please try again.'
            );
        }

        return view('livewire.dashboard', [
            'totalAccessioned'   => $totalAccessioned,
            'unaccessionedCount' => $unaccessionedCount,
            'activeBorrows'      => $activeBorrows,
            'overdueBooks'       => $overdueBooks,
            'totalPatrons'       => $totalPatrons,
            'overdueAlerts'      => $overdueAlerts,
            'recentTransactions' => $recentTransactions,
        ]);
    }
}