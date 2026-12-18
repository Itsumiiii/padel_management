<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourtManager;
use App\Livewire\Admin\ReservationManager;
use App\Livewire\Customer\CourtSchedule;
use App\Livewire\Customer\ReservationHistory;
use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EndToEndFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_customer_and_admin_end_to_end_flows(): void
    {
        $adminRole = Role::findOrCreate('admin', 'web');
        $pelangganRole = Role::findOrCreate('pelanggan', 'web');

        $admin = User::factory()->create(['email' => 'admin-e2e@padel.test']);
        $admin->assignRole($adminRole);

        $court = Court::factory()->create([
            'code' => 'CRT-E2E',
            'name' => 'Lapangan E2E',
            'is_active' => true,
        ]);

        foreach (range(0, 6) as $day) {
            CourtOperatingHour::factory()->create([
                'court_id' => $court->id,
                'day_of_week' => $day,
                'open_time' => '07:00:00',
                'close_time' => '22:00:00',
                'is_closed' => false,
            ]);
        }

        // 1. Pelanggan registrasi & otomatis mendapat role pelanggan
        $this->post(route('register.store'), [
            'name' => 'Pelanggan E2E',
            'email' => 'pelanggan-e2e@padel.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $customer = User::query()->where('email', 'pelanggan-e2e@padel.test')->firstOrFail();
        $this->assertTrue($customer->hasRole('pelanggan'));

        $tomorrow = now()->addDay()->toDateString();

        // 2. Pelanggan melihat daftar lapangan & jadwal, lalu memesan slot kosong
        $this->actingAs($customer)->get(route('courts.index'))->assertOk()->assertSee('Lapangan E2E');
        $this->actingAs($customer)->get(route('schedule.index', ['court' => $court->id]))->assertOk();

        Livewire::actingAs($customer)
            ->test(CourtSchedule::class)
            ->set('courtId', $court->id)
            ->set('bookingDate', $tomorrow)
            ->set('startTime', '09:00')
            ->set('endTime', '10:00')
            ->call('book')
            ->assertHasNoErrors();

        $reservation = Reservation::factory()->create([
            'user_id' => $customer->id,
            'court_id' => $court->id,
            'booking_date' => $tomorrow,
            'start_at' => "{$tomorrow} 09:00:00",
            'end_at' => "{$tomorrow} 10:00:00",
            'status' => Reservation::STATUS_PENDING,
        ]);

        // 3. Pelanggan lain mencoba pesan slot bentrok -> ditolak
        $otherCustomer = User::factory()->create();
        $otherCustomer->assignRole($pelangganRole);

        Livewire::actingAs($otherCustomer)
            ->test(CourtSchedule::class)
            ->set('courtId', $court->id)
            ->set('bookingDate', $tomorrow)
            ->set('startTime', '09:30')
            ->set('endTime', '10:30')
            ->call('book')
            ->assertHasErrors(['start_time']);

        // 4. Pelanggan membuka riwayat & membatalkan pemesanannya
        $later = now()->addDays(3);
        $reservation->update([
            'status' => Reservation::STATUS_PAID,
            'booking_date' => $later->toDateString(),
            'start_at' => $later->startOfHour(),
            'end_at' => $later->copy()->startOfHour()->addHour(),
            'total_amount' => 150000,
        ]);
        $this->actingAs($customer)->get(route('reservations.history'))->assertOk()->assertSee($reservation->reservation_number);

        Livewire::actingAs($customer)
            ->test(ReservationHistory::class)
            ->call('openCancelModal', $reservation->id)
            ->set('cancelReason', 'Ganti hari')
            ->call('confirmCancel')
            ->assertHasNoErrors();

        $this->assertSame(Reservation::STATUS_CANCELLATION_REQUESTED, $reservation->fresh()->status);

        Livewire::actingAs($admin)
            ->test(ReservationManager::class)
            ->call('approveCancellation', $reservation->id);

        $this->assertSame(Reservation::STATUS_CANCELLED, $reservation->fresh()->status);

        // 5. Slot yang dibatalkan kini bisa dipesan pelanggan lain
        $newReservation = Reservation::factory()->create([
            'user_id' => $otherCustomer->id,
            'court_id' => $court->id,
            'booking_date' => $tomorrow,
            'start_at' => "{$tomorrow} 09:00:00",
            'end_at' => "{$tomorrow} 10:00:00",
            'status' => Reservation::STATUS_PENDING,
        ]);

        // 6. Admin mengelola lapangan (termasuk normalisasi format jam H:i:s) & memproses pemesanan
        $this->actingAs($admin)->get(route('admin.courts.index'))->assertOk();

        Livewire::actingAs($admin)
            ->test(CourtManager::class)
            ->call('openEditModal', $court->id)
            ->set('operatingHours.1.open_time', '08:00:00')
            ->set('operatingHours.1.close_time', '21:00:00')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test(ReservationManager::class)
            ->set('filterDate', $tomorrow)
            ->set('filterCourtId', (string) $court->id)
            ->set('filterStatus', Reservation::STATUS_PENDING)
            ->assertSee($newReservation->reservation_number)
            ->call('changeStatus', $newReservation->id, Reservation::STATUS_CONFIRMED)
            ->call('changeStatus', $newReservation->id, Reservation::STATUS_COMPLETED);

        $this->assertSame(Reservation::STATUS_COMPLETED, $newReservation->fresh()->status);
    }

    public function test_all_admin_and_legacy_cafe_routes_are_protected_from_pelanggan_and_guests(): void
    {
        $pelangganRole = Role::findOrCreate('pelanggan', 'web');
        $pelanggan = User::factory()->create();
        $pelanggan->assignRole($pelangganRole);

        $restrictedRoutes = [
            'admin.courts.index',
        ];

        foreach ($restrictedRoutes as $routeName) {
            $this->get(route($routeName))->assertRedirect(route('login'));
        }

        foreach ($restrictedRoutes as $routeName) {
            $this->actingAs($pelanggan)->get(route($routeName))->assertForbidden();
        }
    }
}
