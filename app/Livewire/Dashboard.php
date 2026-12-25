<?php // app/Livewire/Dashboard.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Mail\OverdueNoticeMail;
use App\Models\Accession;
use App\Models\Circulation;
use App\Models\Patron;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class Dashboard extends Component
{
    use SanitizesInputs, WithPagination;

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

    private function dispatchOverdueMail(Circulation $circulation, string $recipientEmail, bool $includeStaffCc = true): void
    {
        $circulation->loadMissing(['patron.patronType', 'accession.catalog', 'user']);

        $mailerName = (string) config('mail.default', 'smtp');
        $mailable = new OverdueNoticeMail($circulation);

        $pending = Mail::mailer($mailerName)->to($recipientEmail);

        if ($includeStaffCc) {
            $staffEmail = $this->normalizeLower(Auth::user()?->email ?? '', 100);

            if ($staffEmail !== '' && $staffEmail !== $recipientEmail && filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
                $pending->cc($staffEmail);
            }
        }

        $pending->send($mailable);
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

    public function sendOverdueEmail(int $circulationId): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $circulation = Circulation::query()
                ->with(['patron.patronType', 'accession.catalog', 'user'])
                ->whereNull('returned_at')
                ->where('due_at', '<', now())
                ->find($circulationId);

            if (! $circulation) {
                $this->dispatch('toast', type: 'error', message: 'Overdue record not found or already returned.');

                return;
            }

            $email = $this->normalizeLower($circulation->patron?->email ?? '', 100);

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->dispatch('toast', type: 'error', message: 'This patron does not have a valid email address on file.');

                return;
            }

            $this->dispatchOverdueMail($circulation, $email, includeStaffCc: true);

            $patronName = trim(($circulation->patron?->first_name ?? '') . ' ' . ($circulation->patron?->last_name ?? ''));
            $displayName = $patronName !== '' ? Str::title($patronName) : $email;

            $this->dispatch('toast', type: 'success', message: "Overdue notice sent to {$displayName}.");
        } catch (Throwable $e) {
            Log::error('Failed to send overdue email: ' . $e->getMessage(), [
                'circulation_id' => $circulationId,
                'exception'      => $e,
            ]);

            $this->dispatch('toast', type: 'error', message: 'Unable to send overdue email. Please check mail settings.');
        }
    }

    public function sendAllOverdueEmails(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $overdues = Circulation::query()
                ->with(['patron.patronType', 'accession.catalog', 'user'])
                ->whereNull('returned_at')
                ->where('due_at', '<', now())
                ->get();

            if ($overdues->isEmpty()) {
                $this->dispatch('toast', type: 'error', message: 'There are no overdue records to notify.');

                return;
            }

            $sent = 0;
            $skipped = 0;
            $failed = 0;
            $isSandbox = (string) config('mail.mailers.smtp.host') === 'sandbox.smtp.mailtrap.io';
            $delayMicroseconds = $isSandbox ? 1200000 : 250000;

            foreach ($overdues as $index => $circulation) {
                $email = $this->normalizeLower($circulation->patron?->email ?? '', 100);

                if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skipped++;
                    continue;
                }

                if ($index > 0) {
                    usleep($delayMicroseconds);
                }

                try {
                    $this->dispatchOverdueMail($circulation, $email, includeStaffCc: false);
                    $sent++;
                } catch (Throwable $mailException) {
                    $isRateLimited = str_contains($mailException->getMessage(), 'Too many emails per second');

                    if ($isRateLimited) {
                        sleep(2);

                        try {
                            $this->dispatchOverdueMail($circulation, $email, includeStaffCc: false);
                            $sent++;
                            continue;
                        } catch (Throwable $retryException) {
                            $mailException = $retryException;
                        }
                    }

                    $failed++;
                    Log::error('Failed to send overdue email in bulk: ' . $mailException->getMessage(), [
                        'circulation_id' => $circulation->id,
                        'exception'      => $mailException,
                    ]);
                }
            }

            if ($sent === 0) {
                $message = $failed > 0
                    ? 'Failed to send overdue notices due to mail rate limits or SMTP settings.'
                    : 'No valid patron email addresses found for overdue items.';

                $this->dispatch('toast', type: 'error', message: $message);

                return;
            }

            $message = "Sent {$sent} overdue " . Str::plural('notice', $sent) . '.';
            if ($skipped > 0) {
                $message .= " Skipped {$skipped} without a valid email.";
            }
            if ($failed > 0) {
                $message .= " {$failed} failed to send.";
            }

            $this->dispatch('toast', type: $failed > 0 ? 'error' : 'success', message: $message);
        } catch (Throwable $e) {
            Log::error('Failed to send bulk overdue emails: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            $this->dispatch('toast', type: 'error', message: 'An error occurred while sending overdue notices.');
        }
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

        $authorized = $this->ensureAuthorized();

        if (! $authorized) {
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
