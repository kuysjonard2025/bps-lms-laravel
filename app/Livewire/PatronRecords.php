<?php // app/Livewire/PatronRecords.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Circulation;
use App\Models\Patron;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class PatronRecords extends Component
{
    use WithPagination, SanitizesInputs;

    // Search and Filters
    public string $search = '';
    public string $statusFilter = 'all'; // 'all', 'active', 'inactive'
    public ?int $selectedPatronId = null;
    public int $patronPerPage = 10;

    // Transaction History Filters for Selected Patron
    public string $loanFilter = 'all'; // 'all', 'active', 'overdue', 'returned'
    public int $loanPerPage = 10;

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
            $this->dispatch('toast', message: 'You are not authorized to manage patron account statuses.', type: 'error');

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
        $this->resetPage('patronPage');
    }

    public function updatedPatronPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->patronPerPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('patronPage');
    }

    public function updatedLoanPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->loanPerPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('loanPage');
    }

    public function updatedStatusFilter(): void
    {
        $status = Str::lower(trim($this->statusFilter));
        $this->statusFilter = in_array($status, ['all', 'active', 'inactive'], true) ? $status : 'all';
        $this->resetPage('patronPage');
    }

    public function updatedLoanFilter(): void
    {
        $filter = Str::lower(trim($this->loanFilter));
        $this->loanFilter = in_array($filter, ['all', 'active', 'overdue', 'returned'], true) ? $filter : 'all';
        $this->resetPage('loanPage');
    }

    public function selectPatron(int $id): void
    {
        $this->selectedPatronId = $id;
        $this->loanFilter = 'all';
        $this->resetPage('loanPage');
    }

    public function clearSelectedPatron(): void
    {
        $this->selectedPatronId = null;
        $this->loanFilter = 'all';
        $this->resetPage('loanPage');
    }

    public function togglePatronStatus(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $updatedStatus = null;

            DB::transaction(function () use ($id, &$updatedStatus): void {
                $patron = Patron::query()->lockForUpdate()->find($id);

                if (! $patron) {
                    return;
                }

                $currentStatus = Str::lower(trim((string) $patron->status));
                $patron->status = $currentStatus === 'active' ? 'inactive' : 'active';
                $patron->save();
                $updatedStatus = Str::upper((string) $patron->status);
            });

            if ($updatedStatus) {
                $this->dispatch('toast', message: "PATRON STATUS UPDATED TO {$updatedStatus}.", type: 'success');
            } else {
                $this->dispatch('toast', message: 'PATRON RECORD NOT FOUND.', type: 'error');
            }
        } catch (Throwable $e) {
            Log::error('Error toggling patron status: ' . $e->getMessage());
            $this->dispatch('toast', message: 'UNABLE TO UPDATE PATRON STATUS RIGHT NOW.', type: 'error');
        }
    }

    #[Layout('components.layouts.app')]
    #[Title('Patron Records & History')]
    public function render()
    {
        $likeOperator = $this->likeOperator();
        $cleanSearch = $this->normalizeLower($this->search);
        $term = '%' . addcslashes($cleanSearch, '%_\\') . '%';

        $patrons = new LengthAwarePaginator([], 0, $this->patronPerPage, 1, ['pageName' => 'patronPage']);
        $selectedPatron = null;
        $patronLoans = new LengthAwarePaginator([], 0, $this->loanPerPage, 1, ['pageName' => 'loanPage']);

        try {
            $patrons = Patron::query()
                ->with(['patronType', 'department', 'gradeLevel', 'section'])
                ->withCount([
                    'circulations as active_loans_count' => fn (Builder $q) => $q->where('status', 'borrowed'),
                    'circulations as total_loans_count',
                ])
                ->when($this->statusFilter !== 'all', fn (Builder $q) => $q->where('status', $this->statusFilter))
                ->when($cleanSearch !== '', function (Builder $q) use ($likeOperator, $term): void {
                    $q->where(function (Builder $sub) use ($likeOperator, $term): void {
                        $sub->where('school_id', $likeOperator, $term)
                            ->orWhere('first_name', $likeOperator, $term)
                            ->orWhere('middle_name', $likeOperator, $term)
                            ->orWhere('last_name', $likeOperator, $term)
                            ->orWhere('email', $likeOperator, $term);
                    });
                })
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->paginate($this->patronPerPage, ['*'], 'patronPage');

            if ($this->selectedPatronId) {
                $selectedPatron = Patron::query()
                    ->with(['patronType', 'department', 'gradeLevel', 'section'])
                    ->find($this->selectedPatronId);

                if (! $selectedPatron) {
                    $this->selectedPatronId = null;
                } else {
                    $patronLoans = Circulation::query()
                        ->with(['accession.catalog.author', 'accession.catalog.assetType'])
                        ->where('patron_id', $selectedPatron->id)
                        ->when($this->loanFilter === 'active', function (Builder $q): void {
                            $q->where('status', 'borrowed')
                                ->where(function (Builder $sub): void {
                                    $sub->whereNull('due_at')
                                        ->orWhere('due_at', '>=', now());
                                });
                        })
                        ->when($this->loanFilter === 'overdue', function (Builder $q): void {
                            $q->where('status', 'borrowed')
                                ->whereNotNull('due_at')
                                ->where('due_at', '<', now());
                        })
                        ->when($this->loanFilter === 'returned', function (Builder $q): void {
                            $q->whereIn('status', ['returned', 'lost']);
                        })
                        ->latest('borrowed_at')
                        ->paginate($this->loanPerPage, ['*'], 'loanPage');
                }
            }
        } catch (Throwable $e) {
            Log::error('Error rendering patron records: ' . $e->getMessage());
        }

        return view('livewire.patron-records', [
            'patrons'        => $patrons,
            'selectedPatron' => $selectedPatron,
            'patronLoans'    => $patronLoans,
        ]);
    }
}