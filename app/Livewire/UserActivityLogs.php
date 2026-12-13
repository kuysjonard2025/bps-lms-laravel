<?php // app/Livewire/UserActivityLogs.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\ActivityLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UserActivityLogs extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public string $eventFilter = 'all';
    public string $moduleFilter = 'all';
    public string $moduleSearch = '';
    public int $perPage = 10;

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        $allowedRoles = ['admin', 'super-admin', 'super_admin', 'librarian'];

        $hasAccess = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole($allowedRoles)
            : in_array(Str::lower(trim((string) ($user->role ?? ''))), $allowedRoles, true);

        if (! $hasAccess) {
            $this->dispatch('toast', message: 'You are not authorized to view or export user activity logs.', type: 'error');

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

    private function parseDeviceBrowserOs(?string $userAgent): string
    {
        $ua = Str::lower((string) $userAgent);

        if ($ua === '') {
            return 'Unknown';
        }

        $browser = match (true) {
            str_contains($ua, 'edg/') || str_contains($ua, 'edge/') => 'Edge',
            str_contains($ua, 'opr/') || str_contains($ua, 'opera') => 'Opera',
            str_contains($ua, 'firefox') || str_contains($ua, 'fxios') => 'Firefox',
            str_contains($ua, 'crios') || str_contains($ua, 'chrome') || str_contains($ua, 'chromium') => 'Chrome',
            str_contains($ua, 'safari') && ! str_contains($ua, 'chrome') && ! str_contains($ua, 'chromium') => 'Safari',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($ua, 'android') => 'Android',
            str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ipod') => 'iOS',
            str_contains($ua, 'windows') => 'Windows',
            str_contains($ua, 'macintosh') || str_contains($ua, 'mac os x') => 'macOS',
            str_contains($ua, 'cros') => 'ChromeOS',
            str_contains($ua, 'linux') => 'Linux',
            default => 'Other OS',
        };

        return "{$browser} ({$os})";
    }

    public function updatedSearch(): void
    {
        $this->search = $this->normalizeLower($this->search);
        $this->resetPage('activityLogsPage');
    }

    public function updatedPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('activityLogsPage');
    }

    public function updatedEventFilter(): void
    {
        $event = Str::lower(trim($this->eventFilter));
        $this->eventFilter = in_array($event, ['all', 'created', 'updated', 'deleted'], true)
            ? $event
            : 'all';
        $this->resetPage('activityLogsPage');
    }

    public function updatedModuleSearch(mixed $value): void
    {
        $clean = $this->normalizeLower((string) $value);
        $this->moduleSearch = $clean;

        if ($clean === '' || $clean === 'all modules') {
            $this->moduleFilter = 'all';
            $this->resetPage('activityLogsPage');

            return;
        }

        try {
            $term = '%' . addcslashes($clean, '%_\\') . '%';
            $matched = ActivityLog::query()
                ->whereNotNull('log_name')
                ->where('log_name', '!=', '')
                ->where('log_name', $this->likeOperator(), $term)
                ->value('log_name');

            if ($matched) {
                $this->moduleFilter = Str::lower((string) $matched);
                $this->moduleSearch = Str::title(str_replace(['_', '-'], ' ', (string) $matched));
                $this->resetPage('activityLogsPage');
            }
        } catch (Throwable $e) {
            Log::error('Error matching activity module search: ' . $e->getMessage());
        }
    }

    public function selectModule(string $module): void
    {
        $clean = $this->normalizeLower($module);

        if ($clean === '' || $clean === 'all' || $clean === 'all modules') {
            $this->moduleFilter = 'all';
            $this->moduleSearch = '';
            $this->resetPage('activityLogsPage');

            return;
        }

        $this->moduleFilter = $clean;
        $this->moduleSearch = Str::title(str_replace(['_', '-'], ' ', $clean));
        $this->resetPage('activityLogsPage');
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->eventFilter = 'all';
        $this->moduleFilter = 'all';
        $this->moduleSearch = '';
        $this->resetErrorBag();
        $this->resetPage('activityLogsPage');
    }

    private function validateFilters(): void
    {
        $rules = [
            'search'       => ['nullable', 'string', 'max:100'],
            'eventFilter'  => ['required', 'string', 'in:all,created,updated,deleted'],
            'moduleFilter' => ['required', 'string', 'max:100'],
            'moduleSearch' => ['nullable', 'string', 'max:100'],
        ];

        $messages = [
            'search.max'       => 'Search keyword cannot exceed 100 characters.',
            'eventFilter.in'   => 'Selected activity event filter is invalid.',
            'moduleSearch.max' => 'Module filter cannot exceed 100 characters.',
        ];

        $attributes = [
            'search'       => 'Activity Search',
            'eventFilter'  => 'Event Filter',
            'moduleFilter' => 'Module Filter',
            'moduleSearch' => 'Module Search',
        ];

        $this->validate($rules, $messages, $attributes);
    }

    private function getFilteredLogsQuery(): Builder
    {
        $likeOperator = $this->likeOperator();
        $cleanSearch = $this->normalizeLower($this->search);
        $cleanModule = $this->normalizeLower($this->moduleFilter);
        $term = '%' . addcslashes($cleanSearch, '%_\\') . '%';

        return ActivityLog::query()
            ->with('user')
            ->when($this->eventFilter !== 'all', fn (Builder $q) => $q->where('event', $this->eventFilter))
            ->when($cleanModule !== '' && $cleanModule !== 'all', fn (Builder $q) => $q->where('log_name', $cleanModule))
            ->when($cleanSearch !== '', function (Builder $q) use ($likeOperator, $term): void {
                $q->where(function (Builder $sub) use ($likeOperator, $term): void {
                    $sub->where('description', $likeOperator, $term)
                        ->orWhere('ip_address', $likeOperator, $term)
                        ->orWhereHas('user', function (Builder $u) use ($likeOperator, $term): void {
                            $u->where('name', $likeOperator, $term)
                                ->orWhere('email', $likeOperator, $term);
                        });
                });
            })
            ->latest('created_at');
    }

    private function getStats(): array
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $row = ActivityLog::query()
                ->selectRaw('count(*) as total_logs')
                ->selectRaw("count(*) filter (where event = 'created') as total_created")
                ->selectRaw("count(*) filter (where event = 'updated') as total_updated")
                ->selectRaw("count(*) filter (where event = 'deleted') as total_deleted")
                ->first();

            return [
                'total_logs'    => (int) ($row?->total_logs ?? 0),
                'total_created' => (int) ($row?->total_created ?? 0),
                'total_updated' => (int) ($row?->total_updated ?? 0),
                'total_deleted' => (int) ($row?->total_deleted ?? 0),
            ];
        }

        return [
            'total_logs'    => ActivityLog::query()->count(),
            'total_created' => ActivityLog::query()->where('event', 'created')->count(),
            'total_updated' => ActivityLog::query()->where('event', 'updated')->count(),
            'total_deleted' => ActivityLog::query()->where('event', 'deleted')->count(),
        ];
    }

    private function getModules(): Collection
    {
        return ActivityLog::query()
            ->whereNotNull('log_name')
            ->where('log_name', '!=', '')
            ->select('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->map(fn ($m) => Str::lower(trim((string) $m)))
            ->filter()
            ->unique()
            ->values();
    }

    public function exportExcel(): ?StreamedResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        $this->validateFilters();

        try {
            $filename = 'user-activity-logs-' . now()->format('Y-m-d') . '.csv';
            $cleanSearch = $this->normalizeLower($this->search);
            $cleanModule = $this->normalizeLower($this->moduleFilter);
            $logs = $this->getFilteredLogsQuery()->get();
            $stats = $this->getStats();
            $generatedBy = Str::upper((string) (Auth::user()?->name ?? 'System User'));
            $searchLabel = $cleanSearch !== '' ? $cleanSearch : 'none';

            return response()->stream(function () use ($logs, $stats, $generatedBy, $searchLabel, $cleanModule): void {
                $file = fopen('php://output', 'w');
                fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

                fputcsv($file, ['TFVC LIBRARY MANAGEMENT SYSTEM']);
                fputcsv($file, ['USER ACTIVITY LOGS AUDIT REPORT']);
                fputcsv($file, ['Generated On: ' . now()->format('F d, Y h:i A'), '', 'Generated By: ' . $generatedBy]);
                fputcsv($file, ['Event Filter: ' . $this->eventFilter, 'Module Filter: ' . $cleanModule, 'Search: ' . $searchLabel]);
                fputcsv($file, []);

                fputcsv($file, ['Total Actions', 'Created', 'Updated', 'Deleted']);
                fputcsv($file, [$stats['total_logs'], $stats['total_created'], $stats['total_updated'], $stats['total_deleted']]);
                fputcsv($file, []);

                fputcsv($file, ['User Name', 'Email', 'Event', 'Module', 'Description', 'IP Address', 'Device (Browser / OS)', 'User Agent', 'Timestamp']);

                foreach ($logs as $log) {
                    fputcsv($file, [
                        Str::title((string) ($log->user?->name ?? 'System/Automated')),
                        Str::lower((string) ($log->user?->email ?? 'n/a')),
                        Str::lower((string) ($log->event ?? 'unknown')),
                        Str::lower((string) ($log->log_name ?? 'general')),
                        Str::lower((string) ($log->description ?? '')),
                        Str::lower((string) ($log->ip_address ?? 'n/a')),
                        $this->parseDeviceBrowserOs($log->user_agent),
                        Str::lower((string) ($log->user_agent ?? 'n/a')),
                        $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : 'N/A',
                    ]);
                }

                fclose($file);
            }, 200, [
                'Content-type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ]);
        } catch (Throwable $e) {
            Log::error('Error exporting user activity logs CSV: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export user activity logs CSV.', type: 'error');

            return null;
        }
    }

    public function exportPdf(): ?StreamedResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        $this->validateFilters();

        try {
            $logs = $this->getFilteredLogsQuery()->get()->map(function (ActivityLog $log): ActivityLog {
                $log->setAttribute('device_browser_os', $this->parseDeviceBrowserOs($log->user_agent));

                return $log;
            });
            $stats = $this->getStats();

            $pdf = Pdf::loadView('pdf.user-activity-logs', [
                'logs'         => $logs,
                'stats'        => $stats,
                'eventFilter'  => $this->eventFilter,
                'moduleFilter' => $this->normalizeLower($this->moduleFilter),
                'search'       => $this->normalizeLower($this->search),
            ])->setPaper('a4', 'landscape');

            $filename = 'user-activity-logs-' . now()->format('Y-m-d_H-i-s') . '.pdf';

            return response()->streamDownload(function () use ($pdf): void {
                echo $pdf->output();
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (Throwable $e) {
            Log::error('Error exporting user activity logs PDF: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export user activity logs PDF.', type: 'error');

            return null;
        }
    }

    #[Layout('components.layouts.app')]
    #[Title('User Activity Logs')]
    public function render()
    {
        $stats = [
            'total_logs'    => 0,
            'total_created' => 0,
            'total_updated' => 0,
            'total_deleted' => 0,
        ];
        $modules = new Collection();
        $logs = new LengthAwarePaginator(collect(), 0, $this->perPage, 1, [
            'pageName' => 'activityLogsPage',
        ]);

        if (! $this->ensureAuthorized()) {
            return view('livewire.user-activity-logs', [
                'logs'    => $logs,
                'stats'   => $stats,
                'modules' => $modules,
            ]);
        }

        try {
            $stats = $this->getStats();
            $modules = $this->getModules();
            $logs = $this->getFilteredLogsQuery()->paginate($this->perPage, ['*'], 'activityLogsPage');
            $logs->getCollection()->transform(function (ActivityLog $log): ActivityLog {
                $log->setAttribute('device_browser_os', $this->parseDeviceBrowserOs($log->user_agent));

                return $log;
            });
        } catch (Throwable $e) {
            Log::error('Error loading user activity logs: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load user activity logs.', type: 'error');
        }

        return view('livewire.user-activity-logs', [
            'logs'    => $logs,
            'stats'   => $stats,
            'modules' => $modules,
        ]);
    }
}