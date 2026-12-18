<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use App\Services\BookingCancellationService;
use App\Services\ReservationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingCancellationServiceTest extends TestCase
{
    use RefreshDatabase;

    private BookingCancellationService $service;

    private User $customer;

    private User $otherCustomer;

    private User $admin;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(BookingCancellationService::class);

        Role::findOrCreate('pelanggan', 'web');
        Role::findOrCreate('admin', 'web');
        $this->customer = User::factory()->create();
        $this->customer->assignRole('pelanggan');
        $this->otherCustomer = User::factory()->create();
        $this->otherCustomer->assignRole('pelanggan');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->court = Court::factory()->create(['is_active' => true]);
        foreach (range(0, 6) as $day) {
            CourtOperatingHour::factory()->create([
                'court_id' => $this->court->id,
                'day_of_week' => $day,
                'open_time' => '06:00:00',
                'close_time' => '23:00:00',
                'is_closed' => false,
            ]);
        }
    }

    private function paidReservation(\DateTimeInterface $startAt): Reservation
    {
        $start = now()->parse($startAt);
        return Reservation::factory()->create([
            'user_id' => $this->customer->id,
            'court_id' => $this->court->id,
            'booking_date' => $start->toDateString(),
            'start_at' => $start,
            'end_at' => $start->copy()->addHour(),
            'status' => Reservation::STATUS_PAID,
            'total_amount' => 150000,
        ]);
    }

    public function test_request_at_least_24_hours_calculates_75_percent_refund(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));
        $updated = $this->service->request($reservation, $this->customer, 'Berhalangan hadir');

        $this->assertSame(Reservation::STATUS_CANCELLATION_REQUESTED, $updated->fresh()->status);
        $this->assertEquals(112500, (float) $updated->fresh()->refund_amount);
    }

    public function test_request_less_than_24_hours_is_rejected(): void
    {
        $reservation = $this->paidReservation(now()->addHours(23));
        $this->expectException(ValidationException::class);
        $this->service->request($reservation, $this->customer, 'Berhalangan');
    }

    public function test_another_user_cannot_request_cancellation(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));
        $this->expectException(AuthorizationException::class);
        $this->service->request($reservation, $this->otherCustomer, 'Berhalangan');
    }

    public function test_non_paid_reservation_cannot_be_requested(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));
        $reservation->update(['status' => Reservation::STATUS_CONFIRMED]);
        $this->expectException(ValidationException::class);
        $this->service->request($reservation, $this->customer, 'Berhalangan');
    }

    public function test_admin_approval_cancels_reservation_and_opens_slot(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));
        $this->service->request($reservation, $this->customer, 'Berhalangan');
        $this->service->approve($reservation->fresh(), $this->admin);

        $this->assertSame(Reservation::STATUS_CANCELLED, $reservation->fresh()->status);

        app(ReservationService::class)->create($this->otherCustomer, [
            'court_id' => $this->court->id,
            'booking_date' => $reservation->booking_date->toDateString(),
            'start_time' => $reservation->start_at->format('H:i'),
            'end_time' => $reservation->end_at->format('H:i'),
        ]);
        $this->assertTrue(true);
    }

    public function test_admin_rejection_restores_paid_and_saves_reason(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));
        $this->service->request($reservation, $this->customer, 'Berhalangan');
        $updated = $this->service->reject($reservation->fresh(), $this->admin, 'Jadwal sudah diproses');

        $this->assertSame(Reservation::STATUS_PAID, $updated->fresh()->status);
        $this->assertSame('Jadwal sudah diproses', $updated->fresh()->cancellation_rejection_reason);
    }

    public function test_mark_refund_completed_only_for_cancelled_reservation(): void
    {
        $reservation = $this->paidReservation(now()->addDays(3));

        $this->expectException(ValidationException::class);
        $this->service->markRefundCompleted($reservation, $this->admin);
    }
}
