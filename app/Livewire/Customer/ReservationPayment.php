<?php

namespace App\Livewire\Customer;

use App\Models\Reservation;
use App\Models\ReservationPayment as ReservationPaymentRecord;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Pembayaran Pemesanan')]
class ReservationPayment extends Component
{
    use WithFileUploads;

    public ?Reservation $reservation = null;

    public array $draft = [];

    public string $courtName = '';

    public string $bookingDate = '';

    public string $startAt = '';

    public string $endAt = '';

    public int $durationMinutes = 0;

    public string $method = 'Transfer Bank';

    public $proof;

    public array $priceBreakdown = [];

    public int $totalAmount = 0;

    #[Url(as: 'additional')]
    public bool $additionalPayment = false;

    public function mount(ReservationService $reservationService, ?Reservation $reservation = null): void
    {
        if ($reservation) {
            abort_unless((int) $reservation->user_id === (int) Auth::id(), 403);
            $this->reservation = $reservation->load('court');
            $this->courtName = (string) $reservation->court?->name;
            $this->bookingDate = CarbonImmutable::parse($reservation->booking_date)->toDateString();
            $this->startAt = CarbonImmutable::parse($reservation->start_at)->format('Y-m-d H:i');
            $this->endAt = CarbonImmutable::parse($reservation->end_at)->format('Y-m-d H:i');
            $this->durationMinutes = (int) $reservation->duration_minutes;
        } else {
            $draft = session('pending_reservation');
            abort_unless(is_array($draft), 404);
            $this->draft = $draft;
            $court = \App\Models\Court::query()->find((int) $draft['court_id']);
            abort_unless($court, 404);
            $this->courtName = $court->name;
            $this->bookingDate = (string) $draft['booking_date'];
            $this->startAt = "{$draft['booking_date']} {$draft['start_time']}";
            $this->endAt = "{$draft['booking_date']} {$draft['end_time']}";
            $this->durationMinutes = (int) CarbonImmutable::parse($this->startAt)->diffInMinutes(CarbonImmutable::parse($this->endAt));
        }

        if ($this->additionalPayment && $this->reservation) {
            $this->totalAmount = (int) round((float) ($this->reservation->reschedule_additional_amount ?? 0));
        } else {
            $this->totalAmount = $reservationService->calculateTotalAmount(
                CarbonImmutable::parse($this->startAt),
                CarbonImmutable::parse($this->endAt),
                $this->reservation?->court ?? (isset($court) ? $court : null),
            );
        }

        $cursor = CarbonImmutable::parse($this->startAt);
        $end = CarbonImmutable::parse($this->endAt);
        $court = $this->reservation?->court ?? (isset($court) ? $court : null);
        $regular = $court ? (int) $court->weekday_price : (int) config('padel.rates.regular');
        $busy = $court ? $court->weekendPrice() : (int) config('padel.rates.busy');
        while ($cursor->lt($end)) {
            $segmentEnd = $cursor->addHour()->min($end);
            $minutes = (int) $cursor->diffInMinutes($segmentEnd);
            $isBusy = $cursor->isWeekend();
            $rate = $isBusy ? $busy : $regular;
            $this->priceBreakdown[] = [
                'time' => $cursor->format('H:i').'–'.$segmentEnd->format('H:i'),
                'type' => $isBusy ? 'Jam ramai' : 'Jam biasa',
                'amount' => (int) round($rate * ($minutes / 60)),
            ];
            $cursor = $segmentEnd;
        }
    }

    public function submit(ReservationService $reservationService): void
    {
        $this->validate([
            'method' => ['required', 'string', 'in:Transfer Bank,E-Wallet,Tunai'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        if (! $this->reservation) {
            $this->reservation = $reservationService->create(Auth::user(), $this->draft);
            session()->forget('pending_reservation');
        }

        $serverAmount = $this->additionalPayment
            ? (int) round((float) ($this->reservation->reschedule_additional_amount ?? 0))
            : $reservationService->calculateTotalAmount(
                CarbonImmutable::parse($this->reservation->start_at),
                CarbonImmutable::parse($this->reservation->end_at),
                $this->reservation->court,
            );

        $payload = [
            'amount' => $serverAmount,
            'method' => $this->method,
            'status' => 'submitted',
        ];

        if ($this->proof !== null) {
            $payload['proof_path'] = $this->proof->store('payment-proofs', 'public');
        }

        ReservationPaymentRecord::query()->updateOrCreate(
            ['reservation_id' => $this->reservation->id],
            $payload,
        );

        if ($this->additionalPayment) {
            $this->reservation->update([
                'reschedule_additional_paid' => true,
                'total_amount' => (float) ($this->reservation->total_amount ?? 0) + $serverAmount,
                'subtotal' => (float) ($this->reservation->subtotal ?? 0) + $serverAmount,
            ]);
        }

        $this->redirectRoute('reservations.history', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.customer.reservation-payment')
            ->layout('layouts.app', ['title' => 'Pembayaran Pemesanan']);
    }
}
