<?php // app/Livewire/Registrations/AssistantUsersTab.php

namespace App\Livewire\Registrations;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class AssistantUsersTab extends Component
{
    use SanitizesInputs, WithPagination;

    public string $search = '';
    public int $perPage = 10;
    public bool $showUserModal = false;
    public bool $showDeleteModal = false;
    public ?int $idBeingDeleted = null;

    public ?int $userIdBeingEdited = null;
    public string $u_first_name = '';
    public ?string $u_middle_name = null;
    public string $u_last_name = '';
    public ?string $u_suffix = null;
    public string $u_username = '';
    public string $u_role = 'assistant';
    public string $u_email = '';
    public string $u_contact_number = '';
    public string $u_address = '';
    public string $u_password = '';

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        if (method_exists($user, 'hasAnyRole') && ! $user->hasAnyRole(['admin', 'super-admin', 'librarian'])) {
            $this->dispatch('toast', message: 'You are not authorized to manage system users.', type: 'error');

            return false;
        }

        return true;
    }

    private function toLowerTrim(?string $value): string
    {
        return Str::lower(trim((string) $value));
    }

    private function throwUserUniqueValidation(UniqueConstraintViolationException $e): never
    {
        $message = Str::lower($e->getMessage());

        if (str_contains($message, 'users_full_name_unique')) {
            throw ValidationException::withMessages([
                'u_first_name' => 'A user with this full name already exists.',
            ]);
        }

        if (str_contains($message, 'users_email_unique') || str_contains($message, 'email')) {
            throw ValidationException::withMessages([
                'u_email' => 'This email address is already in use.',
            ]);
        }

        if (str_contains($message, 'users_contact_number_unique') || str_contains($message, 'contact_number')) {
            throw ValidationException::withMessages([
                'u_contact_number' => 'This contact number is already in use.',
            ]);
        }

        if (str_contains($message, 'users_username_unique') || str_contains($message, 'username')) {
            throw ValidationException::withMessages([
                'u_username' => 'This username is already taken.',
            ]);
        }

        throw ValidationException::withMessages([
            'u_username' => 'A database unique constraint error occurred while saving this user.',
        ]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage('usersPage');
    }

    public function updatedPerPage($value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('usersPage');
    }

    public function openCreateUserModal(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->resetUserForm();
            $this->u_role = 'assistant';
            $this->showUserModal = true;
        } catch (Throwable $e) {
            Log::error('Error opening create user modal: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Could not open the user form.', type: 'error');
        }
    }

    public function openEditUserModal(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->resetUserForm();
            $user = User::findOrFail($id);

            $this->userIdBeingEdited = $user->id;
            $this->u_first_name = $this->toLowerTrim($user->first_name);
            $this->u_middle_name = blank($user->middle_name) ? null : $this->toLowerTrim($user->middle_name);
            $this->u_last_name = $this->toLowerTrim($user->last_name);
            $this->u_suffix = blank($user->suffix) ? null : $this->toLowerTrim($user->suffix);
            $this->u_username = $this->toLowerTrim($user->username);
            $this->u_role = $this->toLowerTrim($user->role) ?: 'assistant';
            $this->u_email = $this->toLowerTrim($user->email);
            $this->u_contact_number = $this->toLowerTrim($user->contact_number);
            $this->u_address = $this->toLowerTrim($user->address);

            $this->showUserModal = true;
        } catch (Throwable $e) {
            Log::error('Error opening edit user modal: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Could not load user details.', type: 'error');
        }
    }

    public function saveUser(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->cleanFields([
            'u_first_name', 'u_middle_name', 'u_last_name', 'u_suffix',
            'u_username', 'u_email', 'u_contact_number', 'u_address',
        ]);

        $firstName = $this->toLowerTrim($this->u_first_name);
        $middleName = blank($this->u_middle_name) ? null : $this->toLowerTrim($this->u_middle_name);
        $lastName = $this->toLowerTrim($this->u_last_name);
        $suffix = blank($this->u_suffix) ? null : $this->toLowerTrim($this->u_suffix);
        $username = $this->toLowerTrim($this->u_username);
        $email = $this->toLowerTrim($this->u_email);
        $contactNumber = preg_replace('/\D+/', '', (string) $this->u_contact_number) ?? '';
        $address = $this->toLowerTrim($this->u_address);

        $this->u_first_name = $firstName;
        $this->u_middle_name = $middleName;
        $this->u_last_name = $lastName;
        $this->u_suffix = $suffix;
        $this->u_username = $username;
        $this->u_email = $email;
        $this->u_contact_number = $contactNumber;
        $this->u_address = $address;

        $userBeingEdited = $this->userIdBeingEdited ? User::find($this->userIdBeingEdited) : null;
        $isLibrarian = $userBeingEdited && $userBeingEdited->role === 'librarian';

        $userFullNameRule = Rule::unique('users', 'first_name')
            ->where('first_name', $firstName)
            ->where('last_name', $lastName)
            ->when($middleName, fn ($q) => $q->where('middle_name', $middleName), fn ($q) => $q->whereNull('middle_name'))
            ->when($suffix, fn ($q) => $q->where('suffix', $suffix), fn ($q) => $q->whereNull('suffix'))
            ->ignore($this->userIdBeingEdited);

        $rules = [
            'u_first_name'     => ['required', 'string', 'max:50', $userFullNameRule],
            'u_middle_name'    => ['nullable', 'string', 'max:50'],
            'u_last_name'      => ['required', 'string', 'max:50'],
            'u_suffix'         => ['nullable', 'string', 'max:10'],
            'u_username'       => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->userIdBeingEdited)],
            'u_role'           => ['required', $isLibrarian ? 'in:librarian' : 'in:assistant'],
            'u_email'          => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($this->userIdBeingEdited)],
            'u_contact_number' => ['required', 'digits_between:10,15', Rule::unique('users', 'contact_number')->ignore($this->userIdBeingEdited)],
            'u_address'        => ['required', 'string', 'max:255'],
            'u_password'       => [$this->userIdBeingEdited ? 'nullable' : 'required', 'min:6'],
        ];

        $attributes = [
            'u_first_name'     => 'First Name',
            'u_middle_name'    => 'Middle Name',
            'u_last_name'      => 'Last Name',
            'u_suffix'         => 'Suffix',
            'u_username'       => 'Username',
            'u_role'           => 'Role',
            'u_email'          => 'Email Address',
            'u_contact_number' => 'Contact Number',
            'u_address'        => 'Address',
            'u_password'       => 'Password',
        ];

        $validated = $this->validate($rules, [], $attributes);

        $role = $isLibrarian ? 'librarian' : 'assistant';
        $data = [
            'first_name'     => $this->toLowerTrim($validated['u_first_name']),
            'middle_name'    => blank($validated['u_middle_name'] ?? null) ? null : $this->toLowerTrim($validated['u_middle_name']),
            'last_name'      => $this->toLowerTrim($validated['u_last_name']),
            'suffix'         => blank($validated['u_suffix'] ?? null) ? null : $this->toLowerTrim($validated['u_suffix']),
            'username'       => $this->toLowerTrim($validated['u_username']),
            'role'           => $role,
            'email'          => $this->toLowerTrim($validated['u_email']),
            'contact_number' => $this->toLowerTrim($validated['u_contact_number']),
            'address'        => $this->toLowerTrim($validated['u_address']),
        ];

        if (! empty($validated['u_password'])) {
            $data['password'] = Hash::make($validated['u_password']);
        }

        try {
            $createdUser = null;

            DB::transaction(function () use ($data, &$createdUser): void {
                if ($this->userIdBeingEdited) {
                    $user = User::query()->lockForUpdate()->findOrFail($this->userIdBeingEdited);
                    $user->update($data);
                } else {
                    $createdUser = User::query()->create($data);
                }
            });

            if ($createdUser) {
                $createdUser->sendEmailVerificationNotification();
                $message = Str::headline($role) . ' user created successfully. Verification email dispatched.';
            } else {
                $message = Str::headline($role) . ' user updated successfully.';
            }
        } catch (UniqueConstraintViolationException $e) {
            $this->throwUserUniqueValidation($e);
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch('toast', message: $firstError ?? 'Please check the form for errors.', type: 'error');
            throw $e;
        } catch (Throwable $e) {
            Log::error('Error saving user: ' . $e->getMessage());
            $this->dispatch('toast', message: 'An unexpected error occurred while saving the user.', type: 'error');

            return;
        }

        $this->showUserModal = false;
        $this->resetUserForm();
        $this->dispatch('toast', message: $message, type: 'success');
    }

    private function resetUserForm(): void
    {
        $this->reset([
            'userIdBeingEdited', 'u_first_name', 'u_middle_name', 'u_last_name',
            'u_suffix', 'u_username', 'u_email', 'u_contact_number', 'u_address', 'u_password',
        ]);
        $this->u_role = 'assistant';
        $this->resetValidation();
    }

    public function confirmDelete(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->idBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteRecord(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        if (! $this->idBeingDeleted) {
            return;
        }

        try {
            $outcome = DB::transaction(function (): string {
                $user = User::query()->lockForUpdate()->findOrFail($this->idBeingDeleted);

                if ($user->id === Auth::id()) {
                    return 'self';
                }

                if ($user->role === 'admin' || $user->role === 'librarian') {
                    return 'protected';
                }

                $user->delete();

                return 'deleted';
            });

            match ($outcome) {
                'self'      => $this->dispatch('toast', message: 'You cannot delete your own account.', type: 'error'),
                'protected' => $this->dispatch('toast', message: 'Admin or librarian accounts cannot be deleted from this view.', type: 'error'),
                'deleted'   => $this->dispatch('toast', message: 'User account deleted successfully.', type: 'success'),
                default     => null,
            };
        } catch (QueryException $e) {
            Log::error('Query error deleting user: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Cannot delete record: It is referenced by active transactions or logs.', type: 'error');
        } catch (Throwable $e) {
            Log::error('Unexpected error deleting user: ' . $e->getMessage());
            $this->dispatch('toast', message: 'An unexpected error occurred while deleting the record.', type: 'error');
        }

        $this->showDeleteModal = false;
        $this->reset(['idBeingDeleted']);
    }

    public function render(): View
    {
        try {
            $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $term = $this->toLowerTrim($this->search);

            $users = User::query()
                ->when($term !== '', function ($query) use ($operator, $term) {
                    $query->where(function ($q) use ($operator, $term) {
                        $q->where('username', $operator, "%{$term}%")
                            ->orWhere('first_name', $operator, "%{$term}%")
                            ->orWhere('middle_name', $operator, "%{$term}%")
                            ->orWhere('last_name', $operator, "%{$term}%")
                            ->orWhere('email', $operator, "%{$term}%")
                            ->orWhere('address', $operator, "%{$term}%");
                    });
                })
                ->latest()
                ->paginate($this->perPage, ['*'], 'usersPage');
        } catch (Throwable $e) {
            Log::error('Error rendering assistant users tab: ' . $e->getMessage());
            $users = new LengthAwarePaginator([], 0, $this->perPage);
        }

        return view('livewire.registrations.assistant-users-tab', [
            'users' => $users,
        ]);
    }
}
