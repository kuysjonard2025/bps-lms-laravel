<?php

namespace App\Livewire\PatronAuth;

use App\Models\Patron;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class Login extends Component
{
    public string $borrowerNumber = '';

    private function normalizeBorrowerNumber(?string $value): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if (mb_strlen($clean) > 50) {
            $clean = mb_substr($clean, 0, 50);
        }

        return $clean;
    }

    public function mount(): void
    {
        try {
            if (Session::has('patron_session_id')) {
                Session::put('patron_last_activity', now()->timestamp);
                $this->redirect(route('patron.portal'), navigate: true);
            }
        } catch (Throwable $e) {
            Log::error('Failed checking patron session in PatronAuth\\Login::mount: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    public function updatedBorrowerNumber(mixed $value): void
    {
        $this->borrowerNumber = $this->normalizeBorrowerNumber((string) $value);
    }

    public function clearBorrowerNumber(): void
    {
        $this->borrowerNumber = '';
        $this->resetErrorBag('borrowerNumber');
    }

    public function goToPatronPortal(): void
    {
        $this->redirect(route('patron.portal'), navigate: true);
    }

    public function login(): void
    {
        $cleanId = $this->normalizeBorrowerNumber($this->borrowerNumber);
        $this->borrowerNumber = $cleanId;

        $this->validate([
            'borrowerNumber' => ['required', 'string', 'max:50'],
        ], [
            'borrowerNumber.required' => 'Please enter your Student / Employee ID or scan your RFID card.',
            'borrowerNumber.max'      => 'The ID or RFID tag must not exceed 50 characters.',
        ], [
            'borrowerNumber' => 'Student / Employee ID or RFID Tag',
        ]);

        $throttleKey = 'patron-login:' . (request()->ip() ?: 'unknown');

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('borrowerNumber', "Too many failed attempts. Please wait {$seconds} seconds before trying again.");
            return;
        }

        try {
            $patron = Patron::with('patronType')
                ->where(function ($query) use ($cleanId) {
                    $query->whereRaw('LOWER(TRIM(school_id)) = ?', [$cleanId])
                        ->orWhereRaw('LOWER(TRIM(rfid_tag)) = ?', [$cleanId]);
                })
                ->first();

            if (! $patron || Str::lower(trim((string) $patron->status)) !== 'active') {
                RateLimiter::hit($throttleKey, 60);
                $this->addError('borrowerNumber', 'ID not found or account inactive. Please approach the librarian if you need help.');
                return;
            }

            RateLimiter::clear($throttleKey);
            Session::regenerate();
            Session::put('patron_session_id', $patron->id);
            Session::put('patron_last_activity', now()->timestamp);

            $this->dispatch('toast', type: 'success', message: 'Welcome to the Library Portal!');
            $this->redirect(route('patron.portal'), navigate: true);
        } catch (Throwable $e) {
            Log::error('Patron login failed: ' . $e->getMessage(), ['exception' => $e]);
            $this->dispatch('toast', type: 'error', message: 'Unable to process patron sign-in right now.');
        }
    }

    #[Layout('components.layouts.guest')]
    #[Title('Patron Login')]
    public function render()
    {
        return view('livewire.patron-auth.login');
    }
}