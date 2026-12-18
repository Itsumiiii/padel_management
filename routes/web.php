<?php

use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\CourtManager;
use App\Livewire\Admin\ReservationManager;
use App\Livewire\Customer\CourtIndex;
use App\Livewire\Customer\CourtSchedule;
use App\Livewire\Customer\ReservationPayment;
use App\Livewire\Customer\ReservationHistory;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard')->middleware('admin.court-panel');

    // Halaman Pelanggan
    Route::middleware('admin.court-panel')->group(function () {
        Route::get('lapangan', CourtIndex::class)->name('courts.index');
        Route::get('jadwal', CourtSchedule::class)->name('schedule.index');
        Route::get('riwayat-pemesanan', ReservationHistory::class)->name('reservations.history');
        Route::get('pembayaran/{reservation?}', ReservationPayment::class)->name('payments.show');
    });

    // Halaman Admin (dilindungi middleware peran admin)
    Route::middleware('role:admin')->group(function () {
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('dashboard', AdminDashboard::class)->name('dashboard');
            Route::get('lapangan', CourtManager::class)->name('courts.index');
            Route::get('pemesanan', ReservationManager::class)->name('reservations.index');
        });
    });
});

require __DIR__ . '/settings.php';

Route::fallback(function () {
    if (auth()->check() && auth()->user()->isAdmin()) {
        return redirect()->route('admin.courts.index');
    }

    abort(404);
});
