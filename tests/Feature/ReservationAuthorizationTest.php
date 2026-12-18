<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReservationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    private User $admin;

    private User $pelanggan1;

    private User $pelanggan2;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ReservationService::class);

        $adminRole = Role::findOrCreate('admin', 'web');
        $pelangganRole = Role::findOrCreate('pelanggan', 'web');

        $this->admin = User::factory()->create();
        $this->admin->assignRole($adminRole);

        $this->pelanggan1 = User::factory()->create();
        $this->pelanggan1->assignRole($pelangganRole);

        $this->pelanggan2 = User::factory()->create();
        $this->pelanggan2->assignRole($pelangganRole);

        $this->court = Court::factory()->create(['is_active' => true]);
        foreach (range(0, 6) as $dayOfWeek) {
            CourtOperatingHour::factory()->create([
                'court_id' => $this->court->id,
                'day_of_week' => $dayOfWeek,
                'open_time' => '07:00:00',
                'close_time' => '22:00:00',
                'is_closed' => false,
            ]);
        }
    }

    public function test_tc15_customer_can_cancel_own_reservation(): void
    {
        $reservation = $this->service->create($this->pelanggan1, [
            'court_id' => $this->court->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $cancelled = $this->service->cancel($reservation, $this->pelanggan1, 'Berhalangan hadir');

        $this->assertSame(Reservation::STATUS_CANCELLATION_REQUESTED, $cancelled->status);
    }

    public function test_tc16_customer_cannot_cancel_another_customers_reservation(): void
    {
        $reservation = $this->service->create($this->pelanggan1, [
            'court_id' => $this->court->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->expectException(AuthorizationException::class);

        $this->service->cancel($reservation, $this->pelanggan2);
    }

    public function test_tc17_customer_is_forbidden_from_admin_routes_and_admin_status_actions(): void
    {
        $this->actingAs($this->pelanggan1)
            ->get(route('admin.courts.index'))
            ->assertForbidden();

        $reservation = $this->service->create($this->pelanggan1, [
            'court_id' => $this->court->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->expectException(AuthorizationException::class);
        $this->service->updateStatus($reservation, Reservation::STATUS_CONFIRMED, $this->pelanggan1);
    }

    public function test_admin_can_update_any_reservation_status_and_reactivation_checks_conflict(): void
    {
        $tomorrow = now()->addDay()->toDateString();

        $reservation = $this->service->create($this->pelanggan1, [
            'court_id' => $this->court->id,
            'booking_date' => $tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $cancelled = $this->service->updateStatus($reservation, Reservation::STATUS_CANCELLED, $this->admin);
        $this->assertSame(Reservation::STATUS_CANCELLED, $cancelled->status);

        $this->service->create($this->pelanggan2, [
            'court_id' => $this->court->id,
            'booking_date' => $tomorrow,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->expectException(ValidationException::class);
        $this->service->updateStatus($cancelled, Reservation::STATUS_CONFIRMED, $this->admin);
    }

    public function test_newly_registered_user_receives_pelanggan_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Pelanggan Baru',
            'email' => 'baru@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'baru@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole('pelanggan'));
        $this->assertFalse($user->hasRole('admin'));
    }
}
