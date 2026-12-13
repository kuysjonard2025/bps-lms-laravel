<?php // app/Livewire/Auth/VerifyEmail.php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class VerifyEmail extends Component
{
    public string $userEmail = '';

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
            $this->dispatch('toast', type: 'error', message: 'Unable to verify your active account session.');
            $this->redirectRoute('login', navigate: true);

            return null;
        }

        return $user;
    }

    public function mount()
    {
        try {
            $user = $this->ensureAuthenticatedUser();
            if (! $user) {
                return;
            }

            if (method_exists($user, 'hasVerifiedEmail') && $user->hasVerifiedEmail()) {
                $this->dispatch('toast', type: 'success', message: 'Your email address is already verified.');

                return $this->redirectRoute('dashboard', navigate: true);
            }

            $this->userEmail = Str::lower(trim((string) ($user->email ?? '')));
        } catch (Throwable $e) {
            Log::error('VerifyEmail mount error: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Unable to load email verification status right now.');
        }
    }

    public function resendNotification()
    {
        try {
            $user = $this->ensureAuthenticatedUser();
            if (! $user) {
                return;
            }

            if (method_exists($user, 'hasVerifiedEmail') && $user->hasVerifiedEmail()) {
                $this->dispatch('toast', type: 'success', message: 'Your email address is already verified.');

                return $this->redirectRoute('dashboard', navigate: true);
            }

            if (method_exists($user, 'sendEmailVerificationNotification')) {
                $user->sendEmailVerificationNotification();
            }

            $this->userEmail = Str::lower(trim((string) ($user->email ?? $this->userEmail)));
            $this->dispatch('toast', type: 'success', message: 'A new verification link has been sent to your email address.');
        } catch (Throwable $e) {
            Log::error('VerifyEmail resendNotification error: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Sending email verification failed. Please check your connection and try again.');
        }
    }

    public function changeEmail()
    {
        try {
            $user = $this->ensureAuthenticatedUser();
            if (! $user) {
                return;
            }

            return $this->redirectRoute('profile.complete', navigate: true);
        } catch (Throwable $e) {
            Log::error('VerifyEmail changeEmail error: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Unable to open profile update right now.');
        }
    }

    public function logout()
    {
        try {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            $this->dispatch('toast', type: 'success', message: 'You have been logged out.');

            return $this->redirectRoute('login', navigate: true);
        } catch (Throwable $e) {
            Log::error('VerifyEmail logout error: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Unable to log out right now. Please try again.');
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Verify Email')]
    public function render()
    {
        return view('livewire.auth.verify-email');
    }
}