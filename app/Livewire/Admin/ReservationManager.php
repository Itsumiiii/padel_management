<?php

namespace App\Livewire\Admin;

use App\Models\Court;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Services\BookingCancellationService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Kelola Pemesanan')]
class ReservationManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterDate = '';

    public string $filterCourtId = '';

    public string $filterStatus = '';

    public ?string $errorMessage = null;

    public bool $showRejectModal = false;

    public ?int $rejectReservationId = null;

    public string $rejectReason = '';

    public function mount(ReservationService $reservationService): void
    {
        $reservationService->completeExpiredReservations();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDate(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCourtId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->filterDate = '';
        $this->filterCourtId = '';
        $this->filterStatus = '';
        $this->errorMessage = null;
        $this->resetPage();
    }

    /**
     * @return Collection<int, Court>
     */
    #[Computed]
    public function courts(): Collection
    {
        return Court::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        return Reservation::query()
            ->with(['user', 'court', 'rescheduleCourt', 'payment'])
            ->when($this->search !== '', function ($query): void {
                $term = "%{$this->search}%";
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('reservation_number', 'like', $term)
                        ->orWhereHas('user', function ($userQuery) use ($term): void {
                            $userQuery->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term);
                        });
                });
            })
            ->when($this->filterDate !== '', fn ($query) => $query->whereDate('booking_date', $this->filterDate))
            ->when($this->filterCourtId !== '', fn ($query) => $query->where('court_id', (int) $this->filterCourtId))
            ->when($this->filterStatus !== '', fn ($query) => $query->where('status', $this->filterStatus))
            ->orderByDesc('booking_date')
            ->orderBy('start_at')
            ->paginate(12);
    }

    public function changeStatus(int $reservationId, string $status, ReservationService $reservationService): void
    {
        $this->errorMessage = null;
        $reservation = Reservation::query()->findOrFail($reservationId);

        try {
            $updated = $reservationService->updateStatus($reservation, $status, Auth::user());
            unset($this->reservations);

            Flux::toast(
                variant: 'success',
                text: "Status {$updated->reservation_number} diubah menjadi {$updated->statusLabel()}.",
            );
        } catch (ValidationException $e) {
            $message = (string) (collect($e->errors())->flatten()->first() ?? 'Gagal mengubah status pemesanan.');
            $this->errorMessage = $message;
            Flux::toast(variant: 'danger', text: $message);
        }
    }

    public function markPaid(int $reservationId): void
    {
        $reservation = Reservation::query()->findOrFail($reservationId);
        if ($reservation->status !== Reservation::STATUS_CONFIRMED) {
            $this->errorMessage = 'Hanya pesanan Dikonfirmasi yang dapat ditandai Lunas.';
            return;
        }

        $reservation->update(['status' => Reservation::STATUS_PAID]);
        unset($this->reservations);
        Flux::toast(variant: 'success', text: 'Pembayaran pesanan ditandai Lunas.');
    }

    public function approveCancellation(int $reservationId, BookingCancellationService $service): void
    {
        try {
            $service->approve(Reservation::query()->findOrFail($reservationId), Auth::user());
            unset($this->reservations);
            Flux::toast(variant: 'success', text: 'Pembatalan disetujui.');
        } catch (ValidationException $e) {
            $this->errorMessage = (string) (collect($e->errors())->flatten()->first() ?? 'Pembatalan gagal disetujui.');
        }
    }

    public function openRejectModal(int $reservationId): void
    {
        $this->rejectReservationId = $reservationId;
        $this->rejectReason = '';
        $this->showRejectModal = true;
    }

    public function rejectCancellation(BookingCancellationService $service): void
    {
        if (! $this->rejectReservationId) {
            return;
        }

        try {
            $service->reject(Reservation::query()->findOrFail($this->rejectReservationId), Auth::user(), $this->rejectReason);
            $this->showRejectModal = false;
            $this->rejectReservationId = null;
            $this->rejectReason = '';
            unset($this->reservations);
            Flux::toast(variant: 'success', text: 'Pembatalan ditolak.');
        } catch (ValidationException $e) {
            $this->addError('rejectReason', (string) (collect($e->errors())->flatten()->first() ?? 'Alasan penolakan wajib diisi.'));
        }
    }

    public function markRefundCompleted(int $reservationId, BookingCancellationService $service): void
    {
        try {
            $service->markRefundCompleted(Reservation::query()->findOrFail($reservationId), Auth::user());
            unset($this->reservations);
            Flux::toast(variant: 'success', text: 'Refund ditandai selesai.');
        } catch (ValidationException $e) {
            $this->errorMessage = (string) (collect($e->errors())->flatten()->first() ?? 'Refund gagal ditandai.');
        }
    }

    public function approveReschedule(int $reservationId): void
    {
        $reservation = Reservation::query()->findOrFail($reservationId);
        if ($reservation->status !== Reservation::STATUS_RESCHEDULE_REQUESTED
            || ! $reservation->reschedule_court_id
            || ! $reservation->reschedule_start_at
            || ! $reservation->reschedule_end_at) {
            $this->errorMessage = 'Pengajuan ubah jadwal tidak valid.';
            return;
        }

        $reservation->update([
            'court_id' => $reservation->reschedule_court_id,
            'booking_date' => $reservation->reschedule_booking_date,
            'start_at' => $reservation->reschedule_start_at,
            'end_at' => $reservation->reschedule_end_at,
            'duration_minutes' => (int) $reservation->reschedule_start_at->diffInMinutes($reservation->reschedule_end_at),
            'status' => $reservation->reschedule_previous_status ?: Reservation::STATUS_PAID,
            'reschedule_used' => true,
        ]);

        unset($this->reservations);
        Flux::toast(variant: 'success', text: 'Pengajuan ubah jadwal disetujui.');
    }

    public function rejectReschedule(int $reservationId): void
    {
        $reservation = Reservation::query()->findOrFail($reservationId);
        if ($reservation->status !== Reservation::STATUS_RESCHEDULE_REQUESTED) {
            return;
        }

        $reservation->update([
            'status' => $reservation->reschedule_previous_status ?: Reservation::STATUS_PAID,
            'reschedule_court_id' => null,
            'reschedule_booking_date' => null,
            'reschedule_start_at' => null,
            'reschedule_end_at' => null,
            'reschedule_refund_amount' => null,
            'reschedule_additional_amount' => null,
            'reschedule_requested_at' => null,
        ]);

        unset($this->reservations);
        Flux::toast(variant: 'success', text: 'Pengajuan ubah jadwal ditolak.');
    }

    public function render(): View
    {
        return view('livewire.admin.reservation-manager')
            ->layout('layouts.app', ['title' => 'Kelola Pemesanan']);
    }
}
