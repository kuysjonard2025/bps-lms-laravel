<?php // app/Livewire/DatabaseBackups.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Livewire\Traits\LogsActivity;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class DatabaseBackups extends Component
{
    use WithPagination, SanitizesInputs;

    public bool $isCreatingBackup = false;

    public int $perPage = 10;

    private function authorizeBackupAccess(bool $notify = true): bool
    {
        $user = Auth::user();

        if (! Auth::check() || ! $user) {
            if ($notify) {
                $message = 'Authentication required. Please sign in to manage database backups.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');
            }

            return false;
        }

        if (method_exists($user, 'hasAnyRole')) {
            $allowed = (bool) $user->hasAnyRole(['admin', 'super-admin', 'super_admin', 'librarian']);
        } elseif (method_exists($user, 'hasRole')) {
            $allowed = (bool) ($user->hasRole('admin') || $user->hasRole('super-admin') || $user->hasRole('super_admin') || $user->hasRole('librarian'));
        } else {
            $role = Str::lower(trim((string) ($user->role ?? '')));
            $allowed = in_array($role, ['admin', 'super-admin', 'super_admin', 'librarian'], true);
        }

        if (! $allowed) {
            Log::warning('Unauthorized database backup action attempt.', [
                'user_id' => Auth::id(),
            ]);

            if ($notify) {
                $message = 'You do not have permission to manage database backups.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');
            }

            return false;
        }

        return true;
    }

    public function updatedPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('backupsPage');
    }

    private function resolveBackupDisk(): FilesystemAdapter
    {
        $diskName = config('backup.backup.destination.disks')[0] ?? 'local';

        /** @var FilesystemAdapter $disk */
        return Storage::disk($diskName);
    }

    /**
     * @throws ValidationException
     */
    private function validateFileName(string $fileName): void
    {
        Validator::make(
            ['fileName' => $fileName],
            ['fileName' => ['required', 'string', 'max:255']],
            [
                'fileName.required' => 'Backup file name is required.',
                'fileName.max'      => 'Backup file name is too long.',
            ],
            ['fileName' => 'Backup File']
        )->validate();
    }

    private function isSafeBackupPath(string $fileName): bool
    {
        if (str_contains($fileName, "\0") || str_contains($fileName, '\\') || str_starts_with($fileName, '/')) {
            return false;
        }

        $normalized = trim($fileName);
        if ($normalized === '' || str_contains($normalized, '..') || ! str_ends_with(Str::lower($normalized), '.zip')) {
            return false;
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    public function createBackup(): void
    {
        if (! $this->authorizeBackupAccess()) {
            return;
        }

        $this->isCreatingBackup = true;

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(300);
            }

            $exitCode = Artisan::call('backup:run', ['--only-db' => true]);
            $output = trim(Artisan::output());

            $lower = Str::lower($output);
            $hasError = $exitCode !== 0
                || str_contains($lower, 'backup failed because')
                || str_contains($lower, 'pg_dump: not found')
                || str_contains($lower, 'mysqldump: not found')
                || str_contains($lower, 'cannot find the path specified');

            if ($hasError) {
                $defaultConn = (string) config('database.default');
                $dumpConfig = config("database.connections.{$defaultConn}.dump", []);
                $diskName = config('backup.backup.destination.disks')[0] ?? 'local';
                $diskRoot = config("filesystems.disks.{$diskName}.root");

                Log::error('Spatie backup:run failed', [
                    'exit_code'        => $exitCode,
                    'output'           => $output,
                    'connection'       => $defaultConn,
                    'dump_binary_path' => $dumpConfig['dump_binary_path'] ?? null,
                    'db_host'          => config("database.connections.{$defaultConn}.host"),
                    'db_port'          => config("database.connections.{$defaultConn}.port"),
                    'db_database'      => config("database.connections.{$defaultConn}.database"),
                    'backup_disk'      => $diskName,
                    'backup_disk_root' => $diskRoot,
                    'user_id'          => Auth::id(),
                ]);

                $message = 'Backup failed on server. Check dump client (pg_dump/mysqldump), dump_binary_path/PGSQL_DUMP_PATH, and storage permissions.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');
            } else {
                LogsActivity::logCustomActivity(
                    logName: 'backup',
                    event: 'created',
                    description: 'generated a manual database backup archive',
                    properties: [
                        'type'    => 'manual_db_backup',
                        'user_id' => Auth::id(),
                    ]
                );

                $this->resetPage('backupsPage');
                $message = 'Database backup created successfully.';
                session()->flash('success', $message);
                $this->dispatch('toast', message: $message, type: 'success');
            }
        } catch (Throwable $e) {
            $defaultConn = (string) config('database.default');
            $dumpConfig = config("database.connections.{$defaultConn}.dump", []);

            Log::error('Exception during createBackup: ' . $e->getMessage(), [
                'exception'        => $e,
                'connection'       => $defaultConn,
                'dump_binary_path' => $dumpConfig['dump_binary_path'] ?? null,
                'user_id'          => Auth::id(),
            ]);

            $message = 'Backup failed due to a server error. Check server logs.';
            session()->flash('error', $message);
            $this->dispatch('toast', message: $message, type: 'error');
        } finally {
            $this->isCreatingBackup = false;
        }
    }

    public function downloadBackup(string $fileName)
    {
        if (! $this->authorizeBackupAccess()) {
            return null;
        }

        try {
            $this->validateFileName($fileName);

            if (! $this->isSafeBackupPath($fileName)) {
                $message = 'Invalid backup file path.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return null;
            }

            $disk = $this->resolveBackupDisk();

            if (! $disk->exists($fileName)) {
                $message = 'Backup file not found.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return null;
            }

            try {
                LogsActivity::logCustomActivity(
                    logName: 'backup',
                    event: 'downloaded',
                    description: 'downloaded database backup archive: ' . Str::lower(basename($fileName)),
                    properties: [
                        'file'    => Str::lower($fileName),
                        'user_id' => Auth::id(),
                    ]
                );
            } catch (Throwable $logError) {
                Log::warning('Failed to record backup download activity log: ' . $logError->getMessage());
            }

            return $disk->download($fileName);
        } catch (Throwable $e) {
            Log::error('Error downloading backup archive: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
            ]);

            $message = 'Unable to download backup archive.';
            session()->flash('error', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return null;
        }
    }

    public function deleteBackup(string $fileName): void
    {
        if (! $this->authorizeBackupAccess()) {
            return;
        }

        try {
            $this->validateFileName($fileName);

            if (! $this->isSafeBackupPath($fileName)) {
                $message = 'Invalid backup file path.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return;
            }

            $disk = $this->resolveBackupDisk();

            if (! $disk->exists($fileName)) {
                $message = 'File could not be found.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return;
            }

            if (! $disk->delete($fileName)) {
                $message = 'Unable to delete backup archive from storage.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return;
            }

            try {
                LogsActivity::logCustomActivity(
                    logName: 'backup',
                    event: 'deleted',
                    description: 'deleted database backup archive: ' . Str::lower(basename($fileName)),
                    properties: [
                        'file'    => Str::lower($fileName),
                        'user_id' => Auth::id(),
                    ]
                );
            } catch (Throwable $logError) {
                Log::warning('Failed to record backup deletion activity log: ' . $logError->getMessage());
            }

            $message = 'Backup file deleted.';
            session()->flash('success', $message);
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (Throwable $e) {
            Log::error('Error deleting backup archive: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
            ]);

            $message = 'Unable to delete backup archive.';
            session()->flash('error', $message);
            $this->dispatch('toast', message: $message, type: 'error');
        }
    }

    #[Layout('components.layouts.app')]
    #[Title('Database Backups')]
    public function render()
    {
        $paginatedBackups = new LengthAwarePaginator([], 0, $this->perPage, 1, [
            'pageName' => 'backupsPage',
        ]);
        $stats = [
            'total_backups' => 0,
            'total_size'    => 0,
            'last_backup'   => null,
        ];

        try {
            if (! $this->authorizeBackupAccess(notify: false)) {
                return view('livewire.database-backups', [
                    'backups'         => $paginatedBackups->items(),
                    'backupPaginator' => $paginatedBackups,
                    'stats'           => $stats,
                ]);
            }

            $disk = $this->resolveBackupDisk();

            $files = collect($disk->allFiles())
                ->filter(fn ($file) => is_string($file) && str_ends_with(Str::lower($file), '.zip'))
                ->values();

            $allBackups = $files->map(function (string $file) use ($disk): array {
                return [
                    'file_name'     => $file,
                    'file_size'     => (int) $disk->size($file),
                    'last_modified' => (int) $disk->lastModified($file),
                ];
            })->sortByDesc('last_modified')->values();

            $stats = [
                'total_backups' => $allBackups->count(),
                'total_size'    => (int) $allBackups->sum('file_size'),
                'last_backup'   => $allBackups->first()['last_modified'] ?? null,
            ];

            $currentPage = LengthAwarePaginator::resolveCurrentPage('backupsPage');
            $slice = $allBackups->slice(($currentPage - 1) * $this->perPage, $this->perPage)->values();

            $paginatedBackups = new LengthAwarePaginator(
                $slice,
                $allBackups->count(),
                $this->perPage,
                $currentPage,
                [
                    'path'     => LengthAwarePaginator::resolveCurrentPath(),
                    'pageName' => 'backupsPage',
                ]
            );
        } catch (Throwable $e) {
            Log::error('Error loading backup archives: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load backup archives.', type: 'error');
        }

        return view('livewire.database-backups', [
            'backups'         => $paginatedBackups->items(),
            'backupPaginator' => $paginatedBackups,
            'stats'           => $stats,
        ]);
    }
}
