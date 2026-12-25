<?php

use App\Http\Middleware\EnsureKioskAuthenticated;
use App\Livewire\AcademicInfo;
use App\Livewire\Accessions;
use App\Livewire\Acquisitions;
use App\Livewire\ActiveSessions;
use App\Livewire\AssetDetails\Index as AssetDetails;
use App\Livewire\Auth\CompleteProfile;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login as LoginComponent;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\AuthenticationLogs;
use App\Livewire\Catalogs;
use App\Livewire\Circulations;
use App\Livewire\CirculationPolicy;
use App\Livewire\Dashboard;
use App\Livewire\DatabaseBackups;
use App\Livewire\Imports\ImportsIndex;
use App\Livewire\InventoryManagement;
use App\Livewire\Kiosk\KioskLogin;
use App\Livewire\Kiosk\PatronKiosk;
use App\Livewire\KioskSettingsManager;
use App\Livewire\PatronAuth\Login as PatronLogin;
use App\Livewire\PatronLogs;
use App\Livewire\PatronPortal;
use App\Livewire\PatronRecords;
use App\Livewire\Registrations;
use App\Livewire\UserActivityLogs;
use App\Livewire\Vendors;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;
use Throwable;

// UptimeRobot Health Check (unauthenticated, no-cache)
Route::get('/health', function () {
    $dbHealthy = true;

    try {
        DB::connection()->getPdo();
    } catch (Throwable $e) {
        $dbHealthy = false;
        Log::error('Health check database failure: ' . $e->getMessage(), [
            'exception' => $e,
        ]);
    }

    return response()->json([
        'status'    => $dbHealthy ? 'ok' : 'error',
        'app'       => config('app.name', 'laravel'),
        'database'  => $dbHealthy ? 'connected' : 'disconnected',
        'timestamp' => now()->toIso8601String(),
    ], $dbHealthy ? 200 : 503)->header('Cache-Control', 'no-store, no-cache, must-revalidate');
})->name('health');

Route::middleware('guest')->group(function () {
    Route::get('/', LoginComponent::class)->name('login');
    Route::redirect('/login', '/');

    // Password Reset Routes
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::prefix('patron')->name('patron.')->group(function () {
    Route::get('/login', PatronLogin::class)->name('login');
    Route::get('/portal', PatronPortal::class)->name('portal');
});

Route::prefix('kiosk')->name('kiosk.')->group(function () {
    Route::get('/login', KioskLogin::class)->name('login');

    Route::middleware(EnsureKioskAuthenticated::class)->group(function () {
        Route::get('/patron-log', PatronKiosk::class)->name('patron-log');
    });
});

Route::middleware('auth')->group(function () {

    Route::get('/complete-profile', CompleteProfile::class)->name('profile.complete');

    Route::get('/email/verify', VerifyEmail::class)->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        $user = $request->user();
        if ($user) {
            $user->refresh();
        }

        return redirect()->route('dashboard')->with('status', 'Your email address has been verified successfully!');
    })->middleware('signed')->name('verification.verify');

    Route::middleware(['profile.completed', 'verified'])->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');

        // Process (Accessible by both roles)
        Route::middleware([RoleMiddleware::using('librarian|assistant')])->group(function () {
            Route::get('/acquisitions', Acquisitions::class)->name('acquisitions');
            Route::get('/patron-logs', PatronLogs::class)->name('patron-logs');
            Route::get('/circulations', Circulations::class)->name('circulations');
            Route::get('/patron-records', PatronRecords::class)->name('patron-records');
            Route::get('/inventory-management', InventoryManagement::class)->name('inventory-management');
        });

        // Maintenance & System Reports (Strictly for full Librarians)
        Route::middleware([RoleMiddleware::using('librarian')])->group(function () {
            // Pages
            Route::get('/asset-details', AssetDetails::class)->name('asset-details');
            Route::get('/catalogs', Catalogs::class)->name('catalogs');
            Route::get('/imports', ImportsIndex::class)->name('imports.index');
            Route::get('/vendors', Vendors::class)->name('vendors');
            Route::get('/accessions', Accessions::class)->name('accessions');
            Route::get('/academic-info', AcademicInfo::class)->name('academic-info');
            Route::get('/registrations', Registrations::class)->name('registrations');
            Route::get('/circulation-policy', CirculationPolicy::class)->name('circulation-policy');
            Route::get('/kiosk-settings', KioskSettingsManager::class)->name('kiosk.settings');
            Route::get('/active-sessions', ActiveSessions::class)->name('active-sessions');

            // System Logs
            Route::get('/authentication-logs', AuthenticationLogs::class)->name('authentication-logs');
            Route::get('/user-activity-logs', UserActivityLogs::class)->name('user-activity-logs');

            // System Backups
            Route::get('/database-backups', DatabaseBackups::class)->name('database-backups');
        });
    });

    Route::post('/logout', function () {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
