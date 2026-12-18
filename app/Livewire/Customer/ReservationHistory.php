<?php

namespace App\Livewire\Customer;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Services\BookingCancellationService;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Riwayat Pemesanan')]
class ReservationHistory extends Component
{
    use WithPagination;

    public string $statusFilter = '';

    public bool $showCancelModal = false;

    public ?int $cancelReservationId = null;

    public string $cancelReservationNumber = '';

    public string $cancelReason = '';

    public string $cancelTotal = '';

    public string $cancelRefund = '';

    public string $cancelDeduction = '';

    public bool $showRescheduleModal = false;

    public ?int $rescheduleReservationId = null;

    public string $rescheduleReservationNumber = '';

    public string $rescheduleCourtId = '';

    public string $rescheduleDate = '';

    public string $rescheduleStartTime = '';

    public string $rescheduleEndTime = '';

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Court>
     */
    #[Computed]
    public function rescheduleCourts()
    {
        return Court::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function rescheduleEstimate(): array
    {
        if (! $this->rescheduleReservationId || $this->rescheduleCourtId === '' || $this->rescheduleDate === '') {
            return ['valid' => false, 'old_amount' => 0, 'new_amount' => 0, 'difference' => 0, 'type' => 'none'];
        }

        try {
            $reservation = Reservation::query()->findOrFail($this->rescheduleReservationId);
            $court = Court::query()->find((int) $this->rescheduleCourtId);
            $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->rescheduleDate} {$this->rescheduleStartTime}");
            $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->rescheduleDate} {$this->rescheduleEndTime}");
        } catch (\Throwable) {
            return ['valid' => false, 'old_amount' => 0, 'new_amount' => 0, 'difference' => 0, 'type' => 'none'];
        }

        if (! $court || ! $endAt->gt($startAt)) {
            return ['valid' => false, 'old_amount' => 0, 'new_amount' => 0, 'difference' => 0, 'type' => 'none'];
        }

        $newAmount = app(ReservationService::class)->calculateTotalAmount($startAt, $endAt, $court);
        $oldAmount = (int) round((float) ($reservation->payment?->amount ?? $reservation->total_amount));
        $difference = abs($newAmount - $oldAmount);

        return [
            'valid' => true,
            'old_amount' => $oldAmount,
            'new_amount' => $newAmount,
            'difference' => $difference,
            'type' => $newAmount < $oldAmount ? 'refund' : ($newAmount > $oldAmount ? 'additional' : 'same'),
        ];
    }

    #[Computed]
    public function rescheduleAvailableSlots(): array
    {
        if ($this->rescheduleCourtId === '' || $this->rescheduleDate === '') {
            return [];
        }

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $this->rescheduleDate);
            $courtId = (int) $this->rescheduleCourtId;
        } catch (\Throwable) {
            return [];
        }

        $hour = CourtOperatingHour::query()
            ->where('court_id', $courtId)
            ->where('day_of_week', $date->dayOfWeek)
            ->first();

        if (! $hour || $hour->is_closed) {
            return [];
        }

        $open = CarbonImmutable::parse("{$this->rescheduleDate} {$hour->open_time}");
        $close = CarbonImmutable::parse("{$this->rescheduleDate} {$hour->close_time}");
        $now = CarbonImmutable::now('Asia/Jakarta');
        $reservations = Reservation::query()
            ->where('court_id', $courtId)
            ->whereDate('booking_date', $this->rescheduleDate)
            ->whereKeyNot($this->rescheduleReservationId)
            ->blockingSchedule()
            ->get();

        $slots = [];
        $cursor = $open;
        while ($cursor->lt($close)) {
            $end = $cursor->addHour();
            if ($end->gt($close)) {
                break;
            }

            $occupied = $reservations->contains(fn (Reservation $reservation): bool =>
                $cursor->lt(CarbonImmutable::parse($reservation->end_at))
                && $end->gt(CarbonImmutable::parse($reservation->start_at))
            );

            $slots[] = [
                'start' => $cursor->format('H:i'),
                'end' => $end->format('H:i'),
                'available' => ! $occupied && $cursor->gt($now),
            ];
            $cursor = $end;
        }

        return $slots;
    }

    public function selectRescheduleSlot(string $start, string $end): void
    {
        $this->rescheduleStartTime = $start;
        $this->rescheduleEndTime = $end;
        unset($this->rescheduleEstimate, $this->rescheduleAvailableSlots);
    }

    public function updatedRescheduleCourtId(): void
    {
        unset($this->rescheduleEstimate, $this->rescheduleAvailableSlots);
    }

    public function updatedRescheduleDate(): void
    {
        unset($this->rescheduleEstimate, $this->rescheduleAvailableSlots);
    }

    public function updatedRescheduleStartTime(): void
    {
        unset($this->rescheduleEstimate);
    }

    public function updatedRescheduleEndTime(): void
    {
        unset($this->rescheduleEstimate);
    }

    /**
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function reservations(): LengthAwarePaginator
    {
        return Reservation::query()
            ->with(['court', 'payment'])
            ->where('user_id', Auth::id())
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->orderByDesc('booking_date')
            ->orderByDesc('start_at')
            ->paginate(10);
    }

    public function openCancelModal(int $reservationId): void
    {
        $reservation = Reservation::query()
            ->where('user_id', Auth::id())
            ->findOrFail($reservationId);

        if ($reservation->reschedule_used) {
            abort(403, 'Pemesanan yang sudah diubah jadwalnya tidak dapat dibatalkan atau direfund.');
        }

        if ($reservation->status !== Reservation::STATUS_PAID) {
            abort(403, 'Pesanan belum berstatus Lunas.');
        }

        $minimumHours = (int) config('booking.cancellation_min_hours', 24);
        $startAt = CarbonImmutable::parse($reservation->start_at, 'Asia/Jakarta');
        $now = CarbonImmutable::now('Asia/Jakarta');
        if (($startAt->getTimestamp() - $now->getTimestamp()) < ($minimumHours * 3600)) {
            abort(403, "Pengajuan pembatalan harus dilakukan minimal {$minimumHours} jam sebelum jadwal main.");
        }

        $this->cancelReservationId = $reservation->id;
        $this->cancelReservationNumber = $reservation->reservation_number;
        $this->cancelReason = '';
        $paidAmount = (float) ($reservation->payment?->amount ?? $reservation->total_amount);
        $refundPercent = (float) config('booking.cancellation_refund_percent', 75);
        $this->cancelTotal = number_format($paidAmount, 0, ',', '.');
        $this->cancelRefund = number_format(round($paidAmount * $refundPercent / 100, 2), 0, ',', '.');
        $this->cancelDeduction = number_format(round($paidAmount * (100 - $refundPercent) / 100, 2), 0, ',', '.');
        $this->resetValidation();
        $this->showCancelModal = true;
    }

    public function confirmCancel(BookingCancellationService $cancellationService): void
    {
        $reservation = Reservation::query()
            ->where('user_id', Auth::id())
            ->findOrFail($this->cancelReservationId);

        try {
            $cancellationService->request(
                $reservation,
                Auth::user(),
                $this->cancelReason,
            );

            $this->showCancelModal = false;
            $this->cancelReservationId = null;
            $this->cancelReservationNumber = '';
            $this->cancelReason = '';
            unset($this->reservations);

            Flux::toast(variant: 'success', text: 'Pengajuan pembatalan berhasil dikirim.');
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? 'Pemesanan tidak dapat dibatalkan.';
            Flux::toast(variant: 'danger', text: (string) $firstMessage);
            $this->showCancelModal = false;
        }
    }

    public function openRescheduleModal(int $reservationId): void
    {
        $reservation = Reservation::query()
            ->where('user_id', Auth::id())
            ->findOrFail($reservationId);

        if (! in_array($reservation->status, [
            Reservation::STATUS_PENDING,
            Reservation::STATUS_CONFIRMED,
            Reservation::STATUS_PAID,
        ], true)) {
            abort(403, 'Status pemesanan ini tidak dapat dijadwalkan ulang.');
        }

        if ($reservation->reschedule_used) {
            abort(403, 'Pemesanan ini sudah pernah diubah jadwalnya dan tidak dapat diubah lagi.');
        }

        $this->rescheduleReservationId = $reservation->id;
        $this->rescheduleReservationNumber = $reservation->reservation_number;
        $this->rescheduleCourtId = (string) $reservation->court_id;
        $this->rescheduleDate = CarbonImmutable::parse($reservation->booking_date)->toDateString();
        $this->rescheduleStartTime = $reservation->start_at->format('H:i');
        $this->rescheduleEndTime = $reservation->end_at->format('H:i');
        $this->resetValidation();
        $this->showRescheduleModal = true;
    }

    public function confirmReschedule(ReservationService $reservationService): void
    {
        if (! $this->rescheduleReservationId) {
            return;
        }

        $reservation = Reservation::query()
            ->where('user_id', Auth::id())
            ->findOrFail($this->rescheduleReservationId);

        try {
            $reservationService->reschedule($reservation, Auth::user(), [
                'court_id' => (int) $this->rescheduleCourtId,
                'booking_date' => $this->rescheduleDate,
                'start_time' => $this->rescheduleStartTime,
                'end_time' => $this->rescheduleEndTime,
                'player_count' => $reservation->player_count,
                'notes' => $reservation->notes,
            ]);

            $this->showRescheduleModal = false;
            $this->rescheduleReservationId = null;
            unset($this->reservations);
            Flux::toast(variant: 'success', text: 'Pengajuan ubah jadwal dikirim dan menunggu konfirmasi admin.');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, (string) $message);
                }
            }
        }
    }

    public function render(): View
    {
        return view('livewire.customer.reservation-history')
            ->layout('layouts.app', ['title' => 'Riwayat Pemesanan']);
    }
}
