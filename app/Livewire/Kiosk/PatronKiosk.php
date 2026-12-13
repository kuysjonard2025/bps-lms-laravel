<?php

namespace App\Livewire\Kiosk;

use App\Models\Patron;
use App\Models\PatronLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

class PatronKiosk extends Component
{
    public string $rfid_number = '';
    public bool $showResultModal = false;

    public ?Patron $scannedPatron = null;
    public string $actionStatus = '';
    public string $actionTime = '';
    public int $scanSequence = 0;

    private string $startTime = '07:00';
    private string $endTime = '23:00';

    private function hasValidKioskSession(): bool
    {
        return session()->get('kiosk_authenticated') === true
            && session()->has('kiosk_session.user_id');
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    private function normalizeRfid(?string $value): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if (mb_strlen($clean) > 100) {
            $clean = mb_substr($clean, 0, 100);
        }

        return $clean;
    }

    private function requestInputFocus(): void
    {
        $this->dispatch('focus-rfid-input');
    }

    public function mount(): void
    {
        try {
            if (! $this->hasValidKioskSession()) {
                $this->redirectRoute('kiosk.login', navigate: true);
                return;
            }

            $this->requestInputFocus();
        } catch (Throwable $e) {
            Log::error('Failed checking kiosk session in PatronKiosk::mount: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    public function updatedRfidNumber(mixed $value): void
    {
        $this->rfid_number = $this->normalizeRfid((string) $value);
    }

    #[Layout('components.layouts.kiosk')]
    #[Title('Patron RFID Kiosk')]
    public function scanRfid(?string $rfid = null): void
    {
        try {
            if (! $this->hasValidKioskSession()) {
                $this->redirectRoute('kiosk.login', navigate: true);
                return;
            }

            $now = now();
            $start = now()->setTimeFromTimeString($this->startTime);
            $end = now()->setTimeFromTimeString($this->endTime);
            $hoursLabel = $start->format('g:i A') . ' – ' . $end->format('g:i A');

            if (! $now->between($start, $end)) {
                $this->dispatch('toast', type: 'error', message: "Kiosk Is Outside Operating Hours ({$hoursLabel}).");
                $this->requestInputFocus();
                return;
            }

            $rawInput = $rfid ?? $this->rfid_number;
            $trimmedRfid = $this->normalizeRfid($rawInput);

            $this->rfid_number = '';

            if ($trimmedRfid === '') {
                $this->requestInputFocus();
                return;
            }

            if (mb_strlen($trimmedRfid) > 100) {
                $this->dispatch('toast', type: 'error', message: 'Invalid Input Format Detected.');
                $this->requestInputFocus();
                return;
            }

            $op = $this->likeOperator();
            $likeTerm = '%' . addcslashes($trimmedRfid, '%_\\') . '%';

            $patron = Patron::with(['patronType', 'department', 'gradeLevel', 'section'])
                ->where(function ($query) use ($op, $likeTerm) {
                    $query->where('rfid_tag', $op, $likeTerm)
                        ->orWhere('school_id', $op, $likeTerm);
                })
                ->first();

            if (! $patron) {
                $this->dispatch('toast', type: 'error', message: 'Invalid Or Unregistered RFID Card Scanned.');
                $this->requestInputFocus();
                return;
            }

            if (Str::lower(trim((string) $patron->status)) !== 'active') {
                $this->dispatch('toast', type: 'error', message: 'Patron Account Is Currently Inactive.');
                $this->requestInputFocus();
                return;
            }

            $today = $now->toDateString();
            $status = '';

            DB::transaction(function () use ($patron, $today, $now, &$status): void {
                $activeLog = PatronLog::query()
                    ->where('patron_id', $patron->id)
                    ->where('log_date', $today)
                    ->whereNull('time_out')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($activeLog) {
                    $activeLog->update([
                        'time_out' => $now,
                    ]);
                    $status = 'logged out';
                } else {
                    PatronLog::query()->create([
                        'patron_id' => $patron->id,
                        'time_in'   => $now,
                        'log_date'  => $today,
                    ]);
                    $status = 'logged in';
                }
            });

            $this->scannedPatron = $patron;
            $this->actionStatus = $status;
            $this->actionTime = $now->format('h:i:s A');
            $this->scanSequence++;
            $this->showResultModal = true;

            $this->dispatch('toast', type: 'success', message: "Patron {$status} at {$this->actionTime}.");
            $this->dispatch('patron-scanned', sequence: $this->scanSequence);
            $this->requestInputFocus();
        } catch (Throwable $e) {
            Log::error('Kiosk scan error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'An Unexpected System Error Occurred. Please Try Scanning Again.');
            $this->requestInputFocus();
        }
    }

    public function closeResultModal(): void
    {
        try {
            $this->showResultModal = false;
            $this->scannedPatron = null;
            $this->actionStatus = '';
            $this->actionTime = '';
            $this->requestInputFocus();
        } catch (Throwable $e) {
            Log::error('Failed closing kiosk result modal: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    public function exitKiosk(): void
    {
        try {
            session()->forget(['kiosk_authenticated', 'kiosk_session', 'kiosk_unlocked_by']);
            session()->regenerateToken();
            $this->dispatch('toast', type: 'success', message: 'Kiosk terminal locked.');
            $this->redirectRoute('kiosk.login', navigate: true);
        } catch (Throwable $e) {
            Log::error('Failed exiting kiosk terminal: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to exit the kiosk terminal right now.');
        }
    }

    public function render()
    {
        $start = now()->setTimeFromTimeString($this->startTime);
        $end = now()->setTimeFromTimeString($this->endTime);

        return view('livewire.kiosk.patron-kiosk', [
            'operatingHoursLabel' => $start->format('g:i A') . ' – ' . $end->format('g:i A'),
        ]);
    }
}