<?php // app/Livewire/KioskSettingsManager.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\KioskSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class KioskSettingsManager extends Component
{
    use SanitizesInputs;

    private const FIXED_TERMINAL_NAME = 'kiosk patron logs access code';

    public string $terminal_name = self::FIXED_TERMINAL_NAME;
    public string $access_code = '';
    public string $access_code_confirmation = '';
    public bool $is_active = true;

    private function sanitizeAccessCodeInput(?string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', trim(strip_tags((string) $value))) ?? '';

        if (mb_strlen($clean) > 50) {
            $clean = mb_substr($clean, 0, 50);
        }

        return $clean;
    }

    public function mount(): void
    {
        $this->ensureMainUserAccess();
        $this->terminal_name = self::FIXED_TERMINAL_NAME;

        try {
            $setting = KioskSetting::query()->orderBy('id')->first();
            if ($setting) {
                $this->is_active = (bool) $setting->is_active;
            }
        } catch (Throwable $e) {
            Log::error('Error loading kiosk settings on mount: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Failed to load kiosk settings.', type: 'error');
        }
    }

    private function ensureMainUserAccess(): void
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');
            abort(403, 'Unauthorized. Active authenticated session is required.');
        }

        $user = Auth::user();
        $allowedRoles = ['librarian', 'admin', 'super-admin', 'super_admin'];
        $hasRoleAccess = method_exists($user, 'hasAnyRole')
            ? (bool) $user->hasAnyRole($allowedRoles)
            : in_array(Str::lower(trim((string) ($user->role ?? ''))), $allowedRoles, true);

        if (! $user || ! $hasRoleAccess) {
            $this->dispatch('toast', message: 'Unauthorized. Only the main user can configure kiosk settings.', type: 'error');
            abort(403, 'Unauthorized. Only The Main User Can Configure Kiosk Settings.');
        }
    }

    public function goToKioskLogin(): void
    {
        $this->ensureMainUserAccess();

        try {
            $this->redirectRoute('kiosk.login', navigate: true);
        } catch (Throwable $e) {
            Log::error('Error navigating to kiosk login: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to open Kiosk Login right now.', type: 'error');
        }
    }

    public function saveKioskSettings(): void
    {
        $this->ensureMainUserAccess();
        $this->terminal_name = self::FIXED_TERMINAL_NAME;
        $this->access_code = $this->sanitizeAccessCodeInput($this->access_code);
        $this->access_code_confirmation = $this->sanitizeAccessCodeInput($this->access_code_confirmation);

        $rules = [
            'access_code'              => ['required', 'string', 'alpha_num', 'min:4', 'max:50', 'same:access_code_confirmation'],
            'access_code_confirmation' => ['required', 'string', 'alpha_num', 'min:4', 'max:50'],
            'is_active'                => ['required', 'boolean'],
        ];

        $messages = [
            'access_code.alpha_num'              => 'Access Code may only contain letters and numbers.',
            'access_code_confirmation.alpha_num' => 'Confirm Access Code may only contain letters and numbers.',
        ];

        $validated = $this->validate($rules, $messages, [
            'access_code'              => 'Kiosk Access Code',
            'access_code_confirmation' => 'Confirm Kiosk Access Code',
            'is_active'                => 'Active Status',
        ]);

        try {
            $exactCode = $this->sanitizeAccessCodeInput((string) $validated['access_code']);

            DB::transaction(function () use ($validated, $exactCode): void {
                $setting = KioskSetting::query()->lockForUpdate()->orderBy('id')->first();

                if ($setting && Hash::check($exactCode, (string) $setting->access_code)) {
                    $setting->update([
                        'is_active' => (bool) $validated['is_active'],
                    ]);

                    return;
                }

                $hashedCode = Hash::make($exactCode);

                if (KioskSetting::query()
                    ->when($setting, fn ($q) => $q->where('id', '!=', $setting->id))
                    ->where('access_code', $hashedCode)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'access_code' => 'This Kiosk Access Code conflicts with an existing record. Please choose another code.',
                    ]);
                }

                $payload = [
                    'access_code' => $hashedCode,
                    'is_active'   => (bool) $validated['is_active'],
                ];

                if ($setting) {
                    $setting->update($payload);
                } else {
                    KioskSetting::query()->create($payload);
                }
            });

            $this->terminal_name = self::FIXED_TERMINAL_NAME;
            $this->reset(['access_code', 'access_code_confirmation']);
            $this->resetValidation();
            $this->dispatch('toast', message: 'Kiosk Access Code Updated Successfully.', type: 'success');
        } catch (ValidationException $e) {
            throw $e;
        } catch (UniqueConstraintViolationException $e) {
            Log::warning('Duplicate access_code constraint in kiosk_settings: ' . $e->getMessage());
            $this->addError('access_code', 'Unable to save this Access Code due to a uniqueness conflict. Please try another code.');
            $this->dispatch('toast', message: 'Access Code already in use. Please enter a different code.', type: 'error');
        } catch (Throwable $e) {
            Log::error('Error saving kiosk settings: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Failed To Update Kiosk Access Code.', type: 'error');
        }
    }

    #[Layout('components.layouts.app')]
    #[Title('Kiosk Settings')]
    public function render(): View
    {
        $setting = null;

        try {
            $setting = KioskSetting::query()->orderBy('id')->first();
        } catch (Throwable $e) {
            Log::error('Error rendering kiosk settings: ' . $e->getMessage());
        }

        return view('livewire.kiosk-settings-manager', [
            'setting'            => $setting,
            'fixedTerminalLabel' => Str::title(self::FIXED_TERMINAL_NAME),
        ]);
    }
}
