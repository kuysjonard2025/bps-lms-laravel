<?php // app/Livewire/DatabaseBackups.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Livewire\Traits\LogsActivity;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class DatabaseBackups extends Component
{
    use SanitizesInputs;

    public bool $isCreatingBackup = false;

    private function authorizeBackupAccess(): bool
    {
        $user = Auth::user();

        if (! Auth::check() || ! $user) {
            $message = 'Authentication required. Please sign in to manage database backups.';
            session()->flash('error', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return false;
        }

        if (method_exists($user, 'hasAnyRole')) {
            $allowed = (bool) $user->hasAnyRole(['admin', 'super-admin', 'librarian']);
        } elseif (method_exists($user, 'hasRole')) {
            $allowed = (bool) ($user->hasRole('admin') || $user->hasRole('super-admin') || $user->hasRole('librarian'));
        } else {
            $role = strtolower((string) ($user->role ?? ''));
            $allowed = in_array($role, ['admin', 'super-admin', 'librarian'], true);
        }

        if (! $allowed) {
            Log::warning('Unauthorized database backup action attempt.', [
                'user_id' => Auth::id(),
            ]);

            $message = 'You do not have permission to manage database backups.';
            session()->flash('error', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return false;
        }

        return true;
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
        $rules = [
            'fileName' => ['required', 'string', 'max:255'],
        ];

        $messages = [
            'fileName.required' => 'Backup file name is required.',
            'fileName.max'      => 'Backup file name is too long.',
        ];

        $attributes = [
            'fileName' => 'Backup File',
        ];

        Validator::make(['fileName' => $fileName], $rules, $messages, $attributes)->validate();
    }

    private function isSafeBackupPath(string $fileName): bool
    {
        if (str_contains($fileName, "\0") || str_contains($fileName, '\\') || str_starts_with($fileName, '/')) {
            return false;
        }

        $normalized = trim($fileName);
        if ($normalized === '' || str_contains($normalized, '..') || ! str_ends_with(strtolower($normalized), '.zip')) {
            return false;
        }

        $segments = explode('/', $normalized);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function ensurePgDumpEnvironment(): void
    {
        if (config('database.default') !== 'pgsql') {
            return;
        }

        if (! getenv('PG_RESTRICT_KEY')) {
            $key = bin2hex(random_bytes(16));
            putenv("PG_RESTRICT_KEY={$key}");
            $_ENV['PG_RESTRICT_KEY'] = $key;
            $_SERVER['PG_RESTRICT_KEY'] = $key;
        }
    }

    public function createBackup(): void
    {
        if (! $this->authorizeBackupAccess()) {
            return;
        }

        $this->isCreatingBackup = true;

        try {
            $this->ensurePgDumpEnvironment();

            $exitCode = Artisan::call('backup:run', ['--only-db' => true]);
            $output = trim(Artisan::output());

            $lower = strtolower($output);
            $hasError = $exitCode !== 0
                || str_contains($lower, 'backup failed')
                || str_contains($lower, 'exception')
                || str_contains($lower, 'error:')
                || str_contains($lower, 'cannot find the path specified');

            if ($hasError) {
                $dumpBinaryPath = config('database.connections.pgsql.dump.dump_binary_path');

                Log::error('Spatie backup:run failed', [
                    'exit_code'        => $exitCode,
                    'output'           => $output,
                    'dump_binary_path' => $dumpBinaryPath,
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

                $message = 'Database backup created successfully.';
                session()->flash('success', $message);
                $this->dispatch('toast', message: $message, type: 'success');
            }
        } catch (Throwable $e) {
            Log::error('Exception during createBackup: ' . $e->getMessage(), [
                'exception' => $e,
                'user_id'   => Auth::id(),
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
                    description: 'downloaded database backup archive: ' . strtolower(basename($fileName)),
                    properties: [
                        'file'    => strtolower($fileName),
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

            $deleted = $disk->delete($fileName);

            if (! $deleted) {
                $message = 'Unable to delete backup archive from storage.';
                session()->flash('error', $message);
                $this->dispatch('toast', message: $message, type: 'error');

                return;
            }

            try {
                LogsActivity::logCustomActivity(
                    logName: 'backup',
                    event: 'deleted',
                    description: 'deleted database backup archive: ' . strtolower(basename($fileName)),
                    properties: [
                        'file'    => strtolower($fileName),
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
        $backups = collect();
        $stats = [
            'total_backups' => 0,
            'total_size'    => 0,
            'last_backup'   => null,
        ];

        try {
            if (! Auth::check()) {
                return view('livewire.database-backups', [
                    'backups' => $backups,
                    'stats'   => $stats,
                ]);
            }

            $disk = $this->resolveBackupDisk();

            $files = collect($disk->allFiles())
                ->filter(fn ($file) => is_string($file) && str_ends_with(strtolower($file), '.zip'))
                ->values();

            $backups = $files->map(function (string $file) use ($disk): array {
                return [
                    'file_name'     => $file,
                    'file_size'     => (int) $disk->size($file),
                    'last_modified' => (int) $disk->lastModified($file),
                ];
            })->sortByDesc('last_modified')->values();

            $stats = [
                'total_backups' => $backups->count(),
                'total_size'    => (int) $backups->sum('file_size'),
                'last_backup'   => $backups->first()['last_modified'] ?? null,
            ];
        } catch (Throwable $e) {
            Log::error('Error loading backup archives: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load backup archives.', type: 'error');
        }

        return view('livewire.database-backups', [
            'backups' => $backups,
            'stats'   => $stats,
        ]);
    }
}
