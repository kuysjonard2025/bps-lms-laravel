<?php // app/Livewire/KioskSettingsManager.php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\KioskSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class KioskSettingsManager extends Component
{
    use SanitizesInputs;

    private const FIXED_TERMINAL_NAME = 'kiosk patron logs access pin';

    public string $terminal_name = self::FIXED_TERMINAL_NAME;
    public string $pin = '';
    public string $pin_confirmation = '';
    public bool $is_active = true;

    private function sanitizePinInput(?string $value): string
    {
        $clean = trim(strip_tags((string) $value));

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
        $this->pin = $this->sanitizePinInput($this->pin);
        $this->pin_confirmation = $this->sanitizePinInput($this->pin_confirmation);

        $rules = [
            'pin'              => ['required', 'string', 'min:4', 'max:50', 'same:pin_confirmation'],
            'pin_confirmation' => ['required', 'string', 'min:4', 'max:50'],
            'is_active'        => ['required', 'boolean'],
        ];

        $validated = $this->validate($rules, [], [
            'pin'              => 'Kiosk Access PIN',
            'pin_confirmation' => 'Confirm Kiosk Access PIN',
            'is_active'        => 'Active Status',
        ]);

        try {
            $exactPin = $this->sanitizePinInput((string) $validated['pin']);

            DB::transaction(function () use ($validated, $exactPin): void {
                $setting = KioskSetting::query()->lockForUpdate()->orderBy('id')->first();

                $payload = [
                    'terminal_name'    => Str::lower(self::FIXED_TERMINAL_NAME),
                    'access_code_hash' => Hash::make($exactPin),
                    'updated_by'       => Auth::id(),
                    'is_active'        => (bool) $validated['is_active'],
                ];

                if ($setting) {
                    $setting->update($payload);
                } else {
                    KioskSetting::query()->create($payload);
                }
            });

            $this->terminal_name = self::FIXED_TERMINAL_NAME;
            $this->reset(['pin', 'pin_confirmation']);
            $this->resetValidation();
            $this->dispatch('toast', message: 'Kiosk Access PIN Updated Successfully.', type: 'success');
        } catch (Throwable $e) {
            Log::error('Error saving kiosk settings: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Failed To Update Kiosk Access PIN.', type: 'error');
        }
    }

    #[Layout('components.layouts.app')]
    #[Title('Kiosk Settings')]
    public function render(): View
    {
        $setting = null;

        try {
            $setting = KioskSetting::query()
                ->with('updatedBy')
                ->orderBy('id')
                ->first();
        } catch (Throwable $e) {
            Log::error('Error rendering kiosk settings: ' . $e->getMessage());
        }

        return view('livewire.kiosk-settings-manager', [
            'setting'            => $setting,
            'fixedTerminalLabel' => Str::title(self::FIXED_TERMINAL_NAME),
        ]);
    }
}