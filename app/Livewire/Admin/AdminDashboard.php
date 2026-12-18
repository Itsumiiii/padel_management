<?php

namespace App\Livewire\Admin;

use App\Models\Court;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Dashboard Admin')]
class AdminDashboard extends Component
{
    #[Computed]
    public function todayReservationsCount(): int
    {
        return Reservation::query()
            ->whereDate('booking_date', CarbonImmutable::today()->toDateString())
            ->blockingSchedule()
            ->count();
    }

    #[Computed]
    public function pendingReservationsCount(): int
    {
        return Reservation::query()
            ->where('status', Reservation::STATUS_PENDING)
            ->count();
    }

    #[Computed]
    public function activeCourtsCount(): int
    {
        return Court::query()->active()->count();
    }

    #[Computed]
    public function totalCourtsCount(): int
    {
        return Court::query()->count();
    }

    /**
     * @return Collection<int, Reservation>
     */
    #[Computed]
    public function todayReservations(): Collection
    {
        return Reservation::query()
            ->with(['user', 'court'])
            ->whereDate('booking_date', CarbonImmutable::today()->toDateString())
            ->orderBy('start_at')
            ->limit(10)
            ->get();
    }

    public function render(): View
    {
        return view('livewire.admin.admin-dashboard')
            ->layout('layouts.app', ['title' => 'Dashboard Admin']);
    }
}
