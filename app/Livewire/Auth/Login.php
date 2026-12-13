<?php

namespace App\Livewire\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class Login extends Component
{
    public string $umail = '';
    public string $password = '';
    public bool $remember = false;

    private function normalizeIdentifier(?string $value): string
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

    public function updatedUmail(mixed $value): void
    {
        $this->umail = $this->normalizeIdentifier((string) $value);
    }

    public function login()
    {
        $this->umail = $this->normalizeIdentifier($this->umail);

        $this->validate([
            'umail'    => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ], [
            'umail.required'    => 'Username or email field is required.',
            'password.required' => 'Password field is required.',
        ]);

        try {
            $umail = $this->normalizeIdentifier($this->umail);
            $ipAddress = request()->ip() ?: 'unknown';
            $throttleKey = Str::transliterate('login-attempt:' . $umail . '|' . $ipAddress);

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $seconds = RateLimiter::availableIn($throttleKey);

                if (Cache::add("lockout-logged:{$throttleKey}", true, $seconds)) {
                    event(new Lockout(request()));
                }

                $message = "Too many failed login attempts. Please wait {$seconds} seconds before trying again.";
                $this->addError('warning', $message);
                $this->dispatch('toast', type: 'error', message: $message);
                $this->reset('password');

                return;
            }

            $isEmail = filter_var($umail, FILTER_VALIDATE_EMAIL) !== false;
            $column = $isEmail ? 'email' : 'username';
            $op = $this->likeOperator();
            $likeTerm = '%' . addcslashes($umail, '%_\\') . '%';

            $user = \App\Models\User::query()
                ->where($column, $op, $likeTerm)
                ->whereRaw("LOWER(TRIM({$column})) = ?", [$umail])
                ->first();

            $authenticated = $user
                && Auth::attempt([$column => $user->{$column}, 'password' => $this->password], (bool) $this->remember);

            if ($authenticated) {
                RateLimiter::clear($throttleKey);
                Cache::forget("lockout-logged:{$throttleKey}");
                session()->regenerate();

                $this->dispatch('toast', type: 'success', message: 'Signed in successfully.');

                return $this->redirectIntended(default: route('dashboard'), navigate: true);
            }

            RateLimiter::hit($throttleKey, 60);
            $this->reset('password');

            $errorMessage = 'The provided credentials do not match our records.';
            $this->addError('warning', $errorMessage);
            $this->dispatch('toast', type: 'error', message: $errorMessage);
        } catch (Throwable $e) {
            Log::error('Staff login error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->reset('password');
            $this->dispatch('toast', type: 'error', message: 'Unable to sign in right now. Please try again.');
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Login')]
    public function render()
    {
        return view('livewire.auth.login');
    }
}