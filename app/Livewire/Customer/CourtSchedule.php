<?php

namespace App\Livewire\Customer;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Jadwal & Pemesanan Lapangan')]
class CourtSchedule extends Component
{
    #[Url(as: 'court')]
    public ?int $courtId = null;

    #[Url(as: 'tanggal')]
    public string $bookingDate = '';

    public string $startTime = '10:00';

    public string $endTime = '11:00';

    public int $playerCount = 4;

    public string $notes = '';

    public ?string $successMessage = null;

    /**
     * @return array{valid: bool, duration_minutes: int, amount: int, rate: int, day_type: string}
     */
    #[Computed]
    public function bookingEstimate(): array
    {
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $this->bookingDate)->startOfDay();
            $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->bookingDate} {$this->startTime}");
            $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->bookingDate} {$this->endTime}");
        } catch (\Throwable) {
            return [
                'valid' => false,
                'duration_minutes' => 0,
                'amount' => 0,
                'rate' => (int) config('padel.rates.regular'),
                'day_type' => '',
            ];
        }

        if (! $endAt->gt($startAt)) {
            return [
                'valid' => false,
                'duration_minutes' => 0,
                'amount' => 0,
                'rate' => (int) ($date->isWeekend() ? config('padel.rates.busy') : config('padel.rates.regular')),
                'day_type' => $date->isWeekend() ? 'Sabtu–Minggu' : 'Senin–Jumat',
            ];
        }

        $court = Court::query()->find($this->courtId);
        $regularRate = $court ? (int) $court->weekday_price : (int) config('padel.rates.regular');
        $busyRate = $court ? $court->weekendPrice() : (int) config('padel.rates.busy');
        $rate = $date->isWeekend() ? $busyRate : $regularRate;

        return [
            'valid' => true,
            'duration_minutes' => (int) $startAt->diffInMinutes($endAt),
            'amount' => app(ReservationService::class)->calculateTotalAmount($startAt, $endAt, $court),
            'rate' => $rate,
            'day_type' => $date->isWeekend() ? 'Sabtu–Minggu' : 'Senin–Jumat',
        ];
    }

    public function mount(ReservationService $reservationService): void
    {
        $reservationService->completeExpiredReservations();

        if ($this->bookingDate === '') {
            $this->bookingDate = CarbonImmutable::today()->toDateString();
        }

        if ($this->courtId === null) {
            $firstCourt = Court::query()
                ->orderByDesc('is_active')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->first();

            $this->courtId = $firstCourt?->id;
        }
    }

    /**
     * @return Collection<int, Court>
     */
    #[Computed]
    public function courts(): Collection
    {
        return Court::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array{
     *     court: Court,
     *     operating_hour: CourtOperatingHour|null,
     *     reservations: Collection<int, Reservation>
     * }|null
     */
    #[Computed]
    public function scheduleData(): ?array
    {
        if (! $this->courtId || $this->bookingDate === '') {
            return null;
        }

        try {
            CarbonImmutable::createFromFormat('Y-m-d', $this->bookingDate);
        } catch (\Throwable) {
            return null;
        }

        if (! Court::query()->whereKey($this->courtId)->exists()) {
            return null;
        }

        return app(ReservationService::class)->getScheduleForCourtAndDate(
            $this->courtId,
            $this->bookingDate,
        );
    }

    /**
     * Build hourly availability slots from the court's operating hours.
     *
     * @return list<array{start: string, end: string, available: bool}>
     */
    #[Computed]
    public function hourlySlots(): array
    {
        $data = $this->scheduleData();

        if (! $data || ! $data['court']->is_active) {
            return [];
        }

        $operatingHour = $data['operating_hour'];
        if (! $operatingHour || $operatingHour->is_closed) {
            return [];
        }

        $open = CarbonImmutable::parse("{$this->bookingDate} {$operatingHour->open_time}");
        $close = CarbonImmutable::parse("{$this->bookingDate} {$operatingHour->close_time}");
        $reservations = $data['reservations'];

        $slots = [];
        $cursor = $open;
        $now = CarbonImmutable::now('Asia/Jakarta');

        while ($cursor->addHour()->lte($close)) {
            $slotStart = $cursor;
            $slotEnd = $cursor->addHour();

            $overlappingReservation = $reservations->first(function (Reservation $reservation) use ($slotStart, $slotEnd): bool {
                $resStart = CarbonImmutable::parse($reservation->start_at);
                $resEnd = CarbonImmutable::parse($reservation->end_at);

                return $slotStart->lt($resEnd) && $slotEnd->gt($resStart);
            });
            $isOccupied = $overlappingReservation !== null;
            $isPast = $slotStart->lte($now);
            $state = 'available';

            if (! $isOccupied && $isPast) {
                $state = 'past';
            } elseif ($isOccupied) {
                $state = $overlappingReservation->status === Reservation::STATUS_COMPLETED || $slotEnd->lte($now)
                    ? 'completed'
                    : 'booked';
            }

            $slots[] = [
                'start' => $slotStart->format('H:i'),
                'end' => $slotEnd->format('H:i'),
                'available' => ! $isOccupied && ! $isPast,
                'past' => $isPast,
                'state' => $state,
            ];

            $cursor = $slotEnd;
        }

        return $slots;
    }

    public function selectSlot(string $start, string $end): void
    {
        $this->startTime = $start;
        $this->endTime = $end;
        $this->resetValidation();
        $this->successMessage = null;
    }

    public function updatedCourtId(): void
    {
        $this->resetValidation();
        $this->successMessage = null;
    }

    public function updatedBookingDate(): void
    {
        unset($this->bookingEstimate);
        $this->resetValidation();
        $this->successMessage = null;
    }

    public function updatedStartTime(): void
    {
        unset($this->bookingEstimate);
    }

    public function updatedEndTime(): void
    {
        unset($this->bookingEstimate);
    }

    public function book(ReservationService $reservationService): void
    {
        $this->resetValidation();
        $this->successMessage = null;

        try {
            $draft = [
                'court_id' => $this->courtId,
                'booking_date' => $this->bookingDate,
                'start_time' => $this->startTime,
                'end_time' => $this->endTime,
                'player_count' => $this->playerCount,
                'notes' => $this->notes !== '' ? $this->notes : null,
            ];
            $reservationService->validateDraft(Auth::user(), $draft);
            session()->put('pending_reservation', $draft);

            $this->notes = '';
            $this->redirectRoute('payments.show', navigate: true);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
        }
    }

    public function render(): View
    {
        return view('livewire.customer.court-schedule')
            ->layout('layouts.app', ['title' => 'Jadwal & Pemesanan']);
    }
}
