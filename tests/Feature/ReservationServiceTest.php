<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    private User $pelanggan;

    private Court $court;

    private string $tomorrow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ReservationService::class);

        $pelangganRole = Role::findOrCreate('pelanggan', 'web');
        $this->pelanggan = User::factory()->create();
        $this->pelanggan->assignRole($pelangganRole);

        $this->court = $this->createCourtWithOperatingHours();
        $this->tomorrow = now()->addDay()->toDateString();
    }

    private function createCourtWithOperatingHours(bool $isActive = true): Court
    {
        $court = Court::factory()->create(['is_active' => $isActive]);

        foreach (range(0, 6) as $dayOfWeek) {
            CourtOperatingHour::factory()->create([
                'court_id' => $court->id,
                'day_of_week' => $dayOfWeek,
                'open_time' => '07:00:00',
                'close_time' => '22:00:00',
                'is_closed' => false,
            ]);
        }

        return $court;
    }

    public function test_tc06_customer_can_create_reservation_on_available_slot(): void
    {
        $reservation = $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'player_count' => 4,
            'notes' => 'Main pagi',
        ]);

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'user_id' => $this->pelanggan->id,
            'court_id' => $this->court->id,
            'duration_minutes' => 60,
            'status' => Reservation::STATUS_PENDING,
        ]);
    }

    public function test_tc07_exact_same_slot_is_rejected_as_conflict(): void
    {
        $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $otherCustomer = User::factory()->create();
        $otherCustomer->assignRole('pelanggan');

        try {
            $this->service->create($otherCustomer, [
                'court_id' => $this->court->id,
                'booking_date' => $this->tomorrow,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ]);
            $this->fail('Expected ValidationException for exact conflict.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_time', $e->errors());
            $this->assertStringContainsString('bentrok', mb_strtolower($e->errors()['start_time'][0]));
        }

        $this->assertSame(1, Reservation::query()->count());
    }

    public function test_tc08_partially_overlapping_slots_are_rejected(): void
    {
        $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $overlappingRanges = [
            ['10:30', '11:30'],
            ['09:30', '10:30'],
            ['09:00', '12:00'],
            ['10:15', '10:45'],
        ];

        foreach ($overlappingRanges as [$start, $end]) {
            try {
                $this->service->create($this->pelanggan, [
                    'court_id' => $this->court->id,
                    'booking_date' => $this->tomorrow,
                    'start_time' => $start,
                    'end_time' => $end,
                ]);
                $this->fail("Expected conflict for {$start}-{$end}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('start_time', $e->errors());
            }
        }

        $this->assertSame(1, Reservation::query()->count());
    }

    public function test_tc09_adjacent_slots_do_not_conflict_and_are_saved(): void
    {
        $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $after = $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '11:00',
            'end_time' => '12:00',
        ]);

        $before = $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->assertNotNull($after->id);
        $this->assertNotNull($before->id);
        $this->assertSame(3, Reservation::query()->count());
    }

    public function test_tc10_end_time_before_or_equal_start_time_is_rejected(): void
    {
        foreach ([['11:00', '10:00'], ['10:00', '10:00']] as [$start, $end]) {
            try {
                $this->service->create($this->pelanggan, [
                    'court_id' => $this->court->id,
                    'booking_date' => $this->tomorrow,
                    'start_time' => $start,
                    'end_time' => $end,
                ]);
                $this->fail("Expected validation failure for {$start}-{$end}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('end_time', $e->errors());
            }
        }
    }

    public function test_tc11_past_booking_date_is_rejected(): void
    {
        $yesterday = now()->subDay()->toDateString();

        try {
            $this->service->create($this->pelanggan, [
                'court_id' => $this->court->id,
                'booking_date' => $yesterday,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ]);
            $this->fail('Expected validation failure for past date.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('booking_date', $e->errors());
        }
    }

    public function test_tc12_empty_required_fields_are_rejected(): void
    {
        try {
            $this->service->create($this->pelanggan, [
                'court_id' => '',
                'booking_date' => '',
                'start_time' => '',
                'end_time' => '',
            ]);
            $this->fail('Expected validation failure for empty fields.');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertArrayHasKey('court_id', $errors);
            $this->assertArrayHasKey('booking_date', $errors);
            $this->assertArrayHasKey('start_time', $errors);
            $this->assertArrayHasKey('end_time', $errors);
        }
    }

    public function test_tc13_inactive_court_cannot_be_booked(): void
    {
        $inactiveCourt = $this->createCourtWithOperatingHours(isActive: false);

        try {
            $this->service->create($this->pelanggan, [
                'court_id' => $inactiveCourt->id,
                'booking_date' => $this->tomorrow,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ]);
            $this->fail('Expected ValidationException for inactive court.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('court_id', $e->errors());
        }
    }

    public function test_tc14_slot_with_cancelled_or_expired_reservation_can_be_booked(): void
    {
        Reservation::factory()->cancelled()->create([
            'user_id' => $this->pelanggan->id,
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_at' => now()->addDay()->startOfDay()->setTime(10, 0),
            'end_at' => now()->addDay()->startOfDay()->setTime(11, 0),
        ]);

        Reservation::factory()->create([
            'user_id' => $this->pelanggan->id,
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_at' => now()->addDay()->startOfDay()->setTime(12, 0),
            'end_at' => now()->addDay()->startOfDay()->setTime(13, 0),
            'status' => Reservation::STATUS_EXPIRED,
        ]);

        $newOnCancelled = $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $newOnExpired = $this->service->create($this->pelanggan, [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '12:00',
            'end_time' => '13:00',
        ]);

        $this->assertSame(Reservation::STATUS_PENDING, $newOnCancelled->status);
        $this->assertSame(Reservation::STATUS_PENDING, $newOnExpired->status);
    }

    public function test_outside_operating_hours_is_rejected(): void
    {
        try {
            $this->service->create($this->pelanggan, [
                'court_id' => $this->court->id,
                'booking_date' => $this->tomorrow,
                'start_time' => '06:00',
                'end_time' => '07:00',
            ]);
            $this->fail('Expected ValidationException outside operating hours.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_time', $e->errors());
        }
    }

    public function test_tc22_two_competing_requests_for_same_slot_save_only_one_reservation(): void
    {
        $secondCustomer = User::factory()->create();
        $secondCustomer->assignRole('pelanggan');

        $payload = [
            'court_id' => $this->court->id,
            'booking_date' => $this->tomorrow,
            'start_time' => '15:00',
            'end_time' => '16:00',
        ];

        $savedCount = 0;
        $rejectedCount = 0;

        foreach ([$this->pelanggan, $secondCustomer] as $actor) {
            try {
                $this->service->create($actor, $payload);
                $savedCount++;
            } catch (ValidationException) {
                $rejectedCount++;
            }
        }

        $this->assertSame(1, $savedCount);
        $this->assertSame(1, $rejectedCount);
        $this->assertSame(1, Reservation::query()
            ->where('court_id', $this->court->id)
            ->whereDate('booking_date', $this->tomorrow)
            ->blockingSchedule()
            ->count());
    }
}
