<?php // app/Livewire/Auth/CompleteProfile.php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class CompleteProfile extends Component
{
    public string $first_name = '';
    public ?string $middle_name = '';
    public string $last_name = '';
    public ?string $suffix = '';
    public string $address = '';
    public string $contact_number = '';
    public string $email = '';
    public string $username = '';
    public string $password = '';
    public string $password_confirmation = '';

    private function normalizeLower(?string $value, int $maxLength = 255): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }

        return $clean;
    }

    private function ensureAuthenticatedUser(): ?User
    {
        if (! Auth::check()) {
            $this->dispatch('toast', type: 'error', message: 'Your session has expired. Please sign in again.');
            $this->redirectRoute('login', navigate: true);

            return null;
        }

        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            $this->dispatch('toast', type: 'error', message: 'Unable to verify your account session.');
            $this->redirectRoute('login', navigate: true);

            return null;
        }

        return $user;
    }

    public function mount(): void
    {
        try {
            $user = $this->ensureAuthenticatedUser();
            if (! $user) {
                return;
            }

            $this->first_name = Str::lower(trim((string) ($user->first_name ?? '')));
            $this->middle_name = Str::lower(trim((string) ($user->middle_name ?? '')));
            $this->last_name = Str::lower(trim((string) ($user->last_name ?? '')));
            $this->suffix = Str::lower(trim((string) ($user->suffix ?? '')));
            $this->address = Str::lower(trim((string) ($user->address ?? '')));
            $this->contact_number = Str::lower(trim((string) ($user->contact_number ?? '')));
            $this->email = Str::lower(trim((string) ($user->email ?? '')));
            $this->username = Str::lower(trim((string) ($user->username ?? '')));
        } catch (Throwable $e) {
            Log::error('CompleteProfile mount failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Unable to load your profile setup details.');
        }
    }

    public function updatedFirstName(mixed $value): void
    {
        $this->first_name = $this->normalizeLower((string) $value, 50);
    }

    public function updatedMiddleName(mixed $value): void
    {
        $this->middle_name = $this->normalizeLower((string) $value, 50);
    }

    public function updatedLastName(mixed $value): void
    {
        $this->last_name = $this->normalizeLower((string) $value, 50);
    }

    public function updatedSuffix(mixed $value): void
    {
        $this->suffix = $this->normalizeLower((string) $value, 10);
    }

    public function updatedEmail(mixed $value): void
    {
        $this->email = $this->normalizeLower((string) $value, 100);
    }

    public function updatedUsername(mixed $value): void
    {
        $this->username = $this->normalizeLower((string) $value, 20);
    }

    public function updateProfile()
    {
        $user = $this->ensureAuthenticatedUser();
        if (! $user) {
            return;
        }

        $firstName = $this->normalizeLower($this->first_name, 50);
        $middleName = $this->normalizeLower($this->middle_name, 50);
        $lastName = $this->normalizeLower($this->last_name, 50);
        $suffixValue = $this->normalizeLower($this->suffix, 10);
        $suffix = $suffixValue !== '' ? $suffixValue : null;
        $address = $this->normalizeLower($this->address, 255);
        $contactNumber = $this->normalizeLower($this->contact_number, 20);
        $normalizedNewEmail = $this->normalizeLower($this->email, 100);
        $username = $this->normalizeLower($this->username, 20);

        $this->first_name = $firstName;
        $this->middle_name = $middleName;
        $this->last_name = $lastName;
        $this->suffix = $suffix;
        $this->address = $address;
        $this->contact_number = $contactNumber;
        $this->email = $normalizedNewEmail;
        $this->username = $username;

        $fullNameRule = Rule::unique('users', 'first_name')
            ->where(fn ($query) => $query
                ->whereRaw("LOWER(TRIM(COALESCE(middle_name, ''))) = ?", [$middleName])
                ->whereRaw("LOWER(TRIM(last_name)) = ?", [$lastName])
                ->where(function ($sub) use ($suffix) {
                    if ($suffix === null) {
                        $sub->whereNull('suffix')->orWhereRaw("TRIM(COALESCE(suffix, '')) = ''");
                    } else {
                        $sub->whereRaw("LOWER(TRIM(suffix)) = ?", [$suffix]);
                    }
                }))
            ->ignore($user->id);

        $rules = [
            'first_name'     => ['required', 'string', 'max:50', $fullNameRule],
            'middle_name'    => ['nullable', 'string', 'max:50'],
            'last_name'      => ['required', 'string', 'max:50'],
            'suffix'         => ['nullable', 'string', 'max:10'],
            'address'        => ['required', 'string', 'max:255'],
            'contact_number' => ['required', 'string', 'max:20', Rule::unique('users', 'contact_number')->ignore($user->id)],
            'email'          => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'username'       => ['required', 'string', 'max:20', Rule::unique('users', 'username')->ignore($user->id)],
            'password'       => ['nullable', 'string', 'min:6', 'max:20', 'confirmed'],
        ];

        $messages = [
            'first_name.unique' => 'An account with this full name and suffix already exists.',
            'password.min'      => 'The password must be at least 6 characters.',
            'password.max'      => 'The password must not exceed 20 characters.',
        ];

        $attributes = [
            'first_name'            => 'First Name',
            'middle_name'           => 'Middle Name',
            'last_name'             => 'Last Name',
            'suffix'                => 'Suffix',
            'address'               => 'Address',
            'contact_number'        => 'Contact Number',
            'email'                 => 'Email Address',
            'username'              => 'Username',
            'password'              => 'New Password',
            'password_confirmation' => 'Confirm Password',
        ];

        $this->validate($rules, $messages, $attributes);

        try {
            $normalizedOldEmail = Str::lower(trim((string) $user->email));
            $emailChanged = $normalizedOldEmail !== '' && $normalizedNewEmail !== $normalizedOldEmail;
            $passwordInput = trim((string) $this->password);

            DB::transaction(function () use (
                $user,
                $firstName,
                $middleName,
                $lastName,
                $suffix,
                $address,
                $contactNumber,
                $normalizedNewEmail,
                $username,
                $emailChanged,
                $passwordInput
            ): void {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

                $updateData = [
                    'first_name'     => $firstName,
                    'middle_name'    => $middleName !== '' ? $middleName : null,
                    'last_name'      => $lastName,
                    'suffix'         => $suffix,
                    'address'        => $address,
                    'contact_number' => $contactNumber,
                    'email'          => $normalizedNewEmail,
                    'username'       => $username,
                ];

                if ($emailChanged) {
                    $updateData['email_verified_at'] = null;
                }

                if ($passwordInput !== '') {
                    $updateData['password'] = Hash::make($passwordInput);
                }

                $lockedUser->update($updateData);
            });

            $user->refresh();
            $this->reset(['password', 'password_confirmation']);

            if ($emailChanged || is_null($user->email_verified_at)) {
                try {
                    if (method_exists($user, 'sendEmailVerificationNotification')) {
                        $user->sendEmailVerificationNotification();
                    }
                    $this->dispatch('toast', type: 'success', message: 'Profile updated successfully. Please check your email to verify your account.');
                } catch (Throwable $e) {
                    Log::error('CompleteProfile sendEmailVerificationNotification failed: ' . $e->getMessage(), ['exception' => $e]);
                    $this->dispatch('toast', type: 'error', message: 'Profile updated, but sending verification email failed. Please try again from the verification page.');
                }

                return $this->redirectRoute('verification.notice', navigate: true);
            }

            $this->dispatch('toast', type: 'success', message: 'Profile updated successfully.');

            return $this->redirectRoute('dashboard', navigate: true);
        } catch (Throwable $e) {
            Log::error('CompleteProfile updateProfile failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->addError('warning', 'Unable to save your profile changes right now. Please try again.');
            $this->dispatch('toast', type: 'error', message: 'Unable to save your profile changes right now.');
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Complete Profile')]
    public function render()
    {
        return view('livewire.auth.complete-profile');
    }
}