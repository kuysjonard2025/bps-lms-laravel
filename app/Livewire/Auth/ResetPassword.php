<?php // app/Livewire/Auth/ResetPassword.php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class ResetPassword extends Component
{
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    private function normalizeEmail(?string $value): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if (mb_strlen($clean) > 100) {
            $clean = mb_substr($clean, 0, 100);
        }

        return $clean;
    }

    private function sanitizeToken(?string $value): string
    {
        return trim(strip_tags((string) $value));
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public function mount(string $token): void
    {
        try {
            $this->token = $this->sanitizeToken($token);
            $this->email = $this->normalizeEmail(request()->query('email', ''));
        } catch (Throwable $e) {
            Log::error('ResetPassword mount error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to initialize the password reset form.');
        }
    }

    public function updatedEmail(mixed $value): void
    {
        $this->email = $this->normalizeEmail((string) $value);
    }

    public function resetPassword(): void
    {
        $this->token = $this->sanitizeToken($this->token);
        $this->email = $this->normalizeEmail($this->email);

        $rules = [
            'token'                 => ['required', 'string'],
            'email'                 => ['required', 'string', 'email', 'max:100'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required', 'string', 'min:8'],
        ];

        $messages = [
            'token.required'                 => 'The password reset token is missing or invalid.',
            'email.required'                 => 'The email address field is required.',
            'email.email'                    => 'Please enter a valid email address.',
            'password.required'              => 'The new password field is required.',
            'password.min'                   => 'The new password must be at least 8 characters.',
            'password.confirmed'             => 'The new password confirmation does not match.',
            'password_confirmation.required' => 'Please confirm your new password.',
        ];

        $attributes = [
            'token'                 => 'Reset Token',
            'email'                 => 'Email Address',
            'password'              => 'New Password',
            'password_confirmation' => 'Confirm New Password',
        ];

        $this->validate($rules, $messages, $attributes);

        try {
            $normalizedEmail = $this->normalizeEmail($this->email);
            $tokenValue = $this->sanitizeToken($this->token);
            $passwordValue = (string) $this->password;
            $passwordConfirmationValue = (string) $this->password_confirmation;

            $op = $this->likeOperator();
            $likeTerm = '%' . addcslashes($normalizedEmail, '%_\\') . '%';

            $matchedUser = User::query()
                ->where('email', $op, $likeTerm)
                ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
                ->first();

            $targetEmail = $matchedUser?->email
                ? Str::lower(trim((string) $matchedUser->email))
                : $normalizedEmail;

            $status = Password::reset(
                [
                    'token'                 => $tokenValue,
                    'email'                 => $targetEmail,
                    'password'              => $passwordValue,
                    'password_confirmation' => $passwordConfirmationValue,
                ],
                function ($user, string $password) use ($passwordValue): void {
                    $finalPassword = $password !== '' ? $password : $passwordValue;

                    DB::transaction(function () use ($user, $finalPassword): void {
                        $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

                        $lockedUser->forceFill([
                            'password'       => Hash::make($finalPassword),
                            'remember_token' => Str::random(60),
                        ])->save();

                        event(new PasswordReset($lockedUser));
                    });
                }
            );

            $this->reset('password', 'password_confirmation');

            if ($status === Password::PASSWORD_RESET) {
                $message = __($status);
                $this->dispatch('toast', type: 'success', message: $message);
                $this->redirectRoute('login', navigate: true);

                return;
            }

            $errorMessage = __($status);
            $this->addError('email', $errorMessage);
            $this->dispatch('toast', type: 'error', message: $errorMessage);
        } catch (Throwable $e) {
            Log::error('ResetPassword resetPassword error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->reset('password', 'password_confirmation');
            $fallbackMessage = 'Unable to reset your password right now. Please try again.';
            $this->addError('warning', $fallbackMessage);
            $this->dispatch('toast', type: 'error', message: $fallbackMessage);
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Reset Password')]
    public function render()
    {
        return view('livewire.auth.reset-password');
    }
}