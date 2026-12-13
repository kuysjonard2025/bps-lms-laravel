<?php // app/Livewire/Auth/ForgotPassword.php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class ForgotPassword extends Component
{
    public string $email = '';
    public ?string $status = null;

    private function normalizeEmail(?string $value): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if (mb_strlen($clean) > 100) {
            $clean = mb_substr($clean, 0, 100);
        }

        return $clean;
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public function updatedEmail(mixed $value): void
    {
        $this->email = $this->normalizeEmail((string) $value);
    }

    public function sendResetLink(): void
    {
        $this->email = $this->normalizeEmail($this->email);
        $this->status = null;

        $rules = [
            'email' => ['required', 'string', 'email', 'max:100'],
        ];

        $messages = [
            'email.required' => 'The email address field is required.',
            'email.email'    => 'Please enter a valid email address.',
        ];

        $attributes = [
            'email' => 'Email Address',
        ];

        $this->validate($rules, $messages, $attributes);

        try {
            $normalizedEmail = $this->normalizeEmail($this->email);
            $op = $this->likeOperator();
            $likeTerm = '%' . addcslashes($normalizedEmail, '%_\\') . '%';

            $matchedUser = User::query()
                ->where('email', $op, $likeTerm)
                ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
                ->first();

            $targetEmail = $matchedUser?->email
                ? Str::lower(trim((string) $matchedUser->email))
                : $normalizedEmail;

            $responseStatus = Password::sendResetLink([
                'email' => $targetEmail,
            ]);

            if ($responseStatus === Password::RESET_LINK_SENT) {
                $message = __($responseStatus);
                $this->status = $message;
                $this->reset('email');
                $this->dispatch('toast', type: 'success', message: $message);

                return;
            }

            $errorMessage = __($responseStatus);
            $this->addError('email', $errorMessage);
            $this->dispatch('toast', type: 'error', message: $errorMessage);
        } catch (Throwable $e) {
            Log::error('ForgotPassword sendResetLink error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $fallbackMessage = 'Unable to send the password reset link right now. Please try again.';
            $this->addError('warning', $fallbackMessage);
            $this->dispatch('toast', type: 'error', message: $fallbackMessage);
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Forgot Password')]
    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}