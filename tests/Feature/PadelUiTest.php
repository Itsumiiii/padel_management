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

class PadelUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pelanggan1;

    private User $pelanggan2;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::findOrCreate('admin', 'web');
        $pelangganRole = Role::findOrCreate('pelanggan', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin Padel']);
        $this->admin->assignRole($adminRole);

        $this->pelanggan1 = User::factory()->create(['name' => 'Pelanggan Satu']);
        $this->pelanggan1->assignRole($pelangganRole);

        $this->pelanggan2 = User::factory()->create(['name' => 'Pelanggan Dua']);
        $this->pelanggan2->assignRole($pelangganRole);

        $this->court = Court::factory()->create([
            'code' => 'CRT-01',
            'name' => 'Lapangan Padel 1',
            'is_active' => true,
        ]);

        foreach (range(0, 6) as $day) {
            CourtOperatingHour::factory()->create([
                'court_id' => $this->court->id,
                'day_of_week' => $day,
                'open_time' => '07:00:00',
                'close_time' => '22:00:00',
                'is_closed' => false,
            ]);
        }
    }

    public function test_customer_pages_render_in_indonesian_without_payment_elements(): void
    {
        $this->actingAs($this->pelanggan1)
            ->get(route('courts.index'))
            ->assertOk()
            ->assertSee('Daftar Lapangan Padel')
            ->assertSee('Lapangan Padel 1')
            ->assertDontSee('Pembayaran')
            ->assertDontSee('Invoice');

        $this->actingAs($this->pelanggan1)
            ->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('Jadwal & Pemesanan Lapangan')
            ->assertDontSee('Pembayaran');

        $this->actingAs($this->pelanggan1)
            ->get(route('reservations.history'))
            ->assertOk()
            ->assertSee('Riwayat Pemesanan Saya')
            ->assertDontSee('Pembayaran');
    }

    public function test_customer_can_book_and_sees_conflict_error_callout_via_livewire(): void
    {
        $tomorrow = now()->addDay()->toDateString();

        $booking = Livewire::actingAs($this->pelanggan1)
            ->test(CourtSchedule::class)
            ->set('courtId', $this->court->id)
            ->set('bookingDate', $tomorrow)
            ->set('startTime', '10:00')
            ->set('endTime', '11:00')
            ->set('playerCount', 4)
            ->call('book')
            ->assertHasNoErrors();

        $booking->assertRedirect(route('payments.show'));
        $this->assertDatabaseCount('reservations', 0);

        Reservation::factory()->create([
            'user_id' => $this->pelanggan1->id,
            'court_id' => $this->court->id,
            'booking_date' => $tomorrow,
            'start_at' => "{$tomorrow} 10:00:00",
            'end_at' => "{$tomorrow} 11:00:00",
            'status' => Reservation::STATUS_PENDING,
        ]);

        Livewire::actingAs($this->pelanggan2)
            ->test(CourtSchedule::class)
            ->set('courtId', $this->court->id)
            ->set('bookingDate', $tomorrow)
            ->set('startTime', '10:30')
            ->set('endTime', '11:30')
            ->call('book')
            ->assertHasErrors(['start_time'])
            ->assertSee('Pemesanan Tidak Dapat Diproses')
            ->assertSee('bentrok');
    }

    public function test_customer_history_shows_only_own_reservations_and_can_cancel(): void
    {
        $own = Reservation::factory()->create([
            'user_id' => $this->pelanggan1->id,
            'court_id' => $this->court->id,
            'reservation_number' => 'RSV-OWN-001',
            'status' => Reservation::STATUS_PAID,
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHour(),
            'total_amount' => 150000,
        ]);

        Reservation::factory()->create([
            'user_id' => $this->pelanggan2->id,
            'court_id' => $this->court->id,
            'reservation_number' => 'RSV-OTHER-002',
            'status' => Reservation::STATUS_CONFIRMED,
        ]);

        Livewire::actingAs($this->pelanggan1)
            ->test(ReservationHistory::class)
            ->assertSee('RSV-OWN-001')
            ->assertDontSee('RSV-OTHER-002')
            ->call('openCancelModal', $own->id)
            ->set('cancelReason', 'Ada keperluan')
            ->call('confirmCancel')
            ->assertHasNoErrors();

        $this->assertSame(Reservation::STATUS_CANCELLATION_REQUESTED, $own->fresh()->status);
    }

    public function test_customer_cannot_access_admin_pages_and_admin_can(): void
    {
        $this->actingAs($this->pelanggan1)
            ->get(route('admin.courts.index'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.courts.index'))
            ->assertOk();
    }

    public function test_admin_can_create_toggle_court_and_update_reservation_status(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CourtManager::class)
            ->call('openCreateModal')
            ->set('code', 'CRT-99')
            ->set('name', 'Lapangan Padel Baru')
            ->set('courtType', 'covered')
            ->set('location', 'Zona Z')
            ->call('save')
            ->assertHasNoErrors();

        $newCourt = Court::query()->where('code', 'CRT-99')->firstOrFail();
        $this->assertTrue($newCourt->is_active);
        $this->assertSame(7, $newCourt->operatingHours()->count());

        Livewire::actingAs($this->admin)
            ->test(CourtManager::class)
            ->call('toggleStatus', $newCourt->id);

        $this->assertFalse($newCourt->fresh()->is_active);

        $reservation = Reservation::factory()->create([
            'user_id' => $this->pelanggan1->id,
            'court_id' => $this->court->id,
            'status' => Reservation::STATUS_PENDING,
        ]);

        Livewire::actingAs($this->admin)
            ->test(ReservationManager::class)
            ->call('changeStatus', $reservation->id, Reservation::STATUS_CONFIRMED);

        $this->assertSame(Reservation::STATUS_CONFIRMED, $reservation->fresh()->status);
    }
}
