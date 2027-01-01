<?php // app/Livewire/Kiosk/KioskLogin.php

namespace App\Livewire\Kiosk;

use App\Models\KioskSetting;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.kiosk')]
#[Title('Kiosk Terminal Access')]
class KioskLogin extends Component
{
    public string $login = '';
    public string $password = '';
    public string $access_code = '';

    private function hasKioskSession(): bool
    {
        return session()->get('kiosk_authenticated') === true
            && session()->has('kiosk_session.user_id');
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    private function normalizeLogin(?string $value): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if (mb_strlen($clean) > 100) {
            $clean = mb_substr($clean, 0, 100);
        }

        return $clean;
    }

    private function sanitizeAccessCode(?string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', trim(strip_tags((string) $value))) ?? '';

        if (mb_strlen($clean) > 50) {
            $clean = mb_substr($clean, 0, 50);
        }

        return $clean;
    }

    public function mount(): void
    {
        try {
            if ($this->hasKioskSession()) {
                $this->redirectRoute('kiosk.patron-log', navigate: true);
            }
        } catch (Throwable $e) {
            Log::error('Failed checking kiosk session in KioskLogin::mount: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    public function updatedLogin(mixed $value): void
    {
        $this->login = $this->normalizeLogin((string) $value);
    }

    public function authenticate(): void
    {
        $this->login = $this->normalizeLogin($this->login);
        $this->access_code = $this->sanitizeAccessCode($this->access_code);

        $validated = $this->validate([
            'login'       => ['required', 'string', 'max:100'],
            'password'    => ['required', 'string'],
            'access_code' => ['required', 'string', 'alpha_num', 'max:50'],
        ], [
            'access_code.alpha_num' => 'Access Code may only contain letters and numbers.',
        ], [
            'login'       => 'Username or Email',
            'password'    => 'Account Password',
            'access_code' => 'Kiosk Access Code',
        ]);

        try {
            $loginValue = $this->normalizeLogin($validated['login']);
            $accessCodeValue = $this->sanitizeAccessCode($validated['access_code']);
            $op = $this->likeOperator();
            $likeTerm = '%' . addcslashes($loginValue, '%_\\') . '%';
            $ipAddress = request()->ip() ?: 'unknown';
            $throttleKey = Str::transliterate('kiosk-login:' . $loginValue . '|' . $ipAddress);

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                event(new Lockout(request()));
                $seconds = RateLimiter::availableIn($throttleKey);
                $this->addError('login', "Too many failed attempts. Please wait {$seconds} seconds.");
                $this->reset('password', 'access_code');

                return;
            }

            $user = User::query()
                ->where(function ($query) use ($op, $likeTerm) {
                    $query->where('username', $op, $likeTerm)
                        ->orWhere('email', $op, $likeTerm);
                })
                ->first();

            if (! $user || ! Hash::check((string) $validated['password'], (string) $user->password)) {
                $this->failAttempt($throttleKey, 'login', 'Invalid Staff Credentials.');

                return;
            }

            $allowedRoles = ['librarian', 'assistant'];
            $hasRole = method_exists($user, 'hasAnyRole')
                ? (bool) $user->hasAnyRole($allowedRoles)
                : in_array(Str::lower(trim((string) ($user->role ?? ''))), $allowedRoles, true);

            if (! $hasRole) {
                $this->failAttempt($throttleKey, 'login', 'Only Librarian Or Assistant Staff Can Unlock The Kiosk.');

                return;
            }

            $kioskSetting = KioskSetting::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if (! $kioskSetting || ! Hash::check($accessCodeValue, (string) $kioskSetting->access_code)) {
                $this->failAttempt($throttleKey, 'access_code', 'Invalid Kiosk Access Code.');

                return;
            }

            RateLimiter::clear($throttleKey);
            session()->regenerate();

            $roleName = method_exists($user, 'getRoleNames')
                ? Str::lower(trim((string) ($user->getRoleNames()->first() ?? 'staff')))
                : Str::lower(trim((string) ($user->role ?? 'staff')));

            $fullName = trim(implode(' ', array_filter([
                $user->first_name ?? null,
                $user->last_name ?? null,
            ])));
            if ($fullName === '') {
                $fullName = (string) ($user->name ?? $user->username ?? 'Staff User');
            }

            session()->put('kiosk_session', [
                'user_id'      => $user->id,
                'role'         => $roleName,
                'full_name'    => Str::lower($fullName),
                'logged_in_at' => now()->toDateTimeString(),
            ]);
            session()->put('kiosk_authenticated', true);
            session()->put('kiosk_unlocked_by', $user->id);

            $this->dispatch('toast', type: 'success', message: 'Kiosk terminal unlocked.');
            $this->redirectRoute('kiosk.patron-log', navigate: true);
        } catch (Throwable $e) {
            Log::error('Kiosk terminal authentication error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->reset('password', 'access_code');
            $this->dispatch('toast', type: 'error', message: 'Unable to unlock the kiosk terminal right now.');
        }
    }

    private function failAttempt(string $key, string $field, string $message): void
    {
        RateLimiter::hit($key, 60);
        $this->addError($field, $message);
        $this->reset('password', 'access_code');
    }

    public function render()
    {
        return view('livewire.kiosk.kiosk-login');
    }
}
