<?php

namespace Database\Seeders;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminRole = Role::findOrCreate('admin', 'web');
        $pelangganRole = Role::findOrCreate('pelanggan', 'web');

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@padel.test'],
            [
                'name' => 'Admin Padel',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );
        $admin->syncRoles([$adminRole]);

        $pelanggan1 = User::query()->updateOrCreate(
            ['email' => 'pelanggan1@padel.test'],
            [
                'name' => 'Budi Santoso',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );
        $pelanggan1->syncRoles([$pelangganRole]);

        $pelanggan2 = User::query()->updateOrCreate(
            ['email' => 'pelanggan2@padel.test'],
            [
                'name' => 'Siti Rahma',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );
        $pelanggan2->syncRoles([$pelangganRole]);

        $courts = $this->seedCourts();
        $this->seedSampleReservations($courts, $pelanggan1, $pelanggan2);
    }

    /**
     * Seed 3 padel courts along with daily operating hours (07:00 - 22:00).
     *
     * @return array<string, Court>
     */
    private function seedCourts(): array
    {
        $definitions = [
            [
                'code' => 'CRT-01',
                'name' => 'Lapangan Padel 1',
                'location' => 'Zona A (Indoor)',
                'court_type' => 'indoor',
                'sort_order' => 1,
                'notes' => 'Lapangan utama berpendingin ruangan dengan lantai rumput sintetis standar WPT.',
            ],
            [
                'code' => 'CRT-02',
                'name' => 'Lapangan Padel 2',
                'location' => 'Zona B (Semi-Outdoor)',
                'court_type' => 'covered',
                'sort_order' => 2,
                'notes' => 'Lapangan beratap kanopi dengan sirkulasi udara alami.',
            ],
            [
                'code' => 'CRT-03',
                'name' => 'Lapangan Padel 3',
                'location' => 'Zona C (Outdoor)',
                'court_type' => 'outdoor',
                'sort_order' => 3,
                'notes' => 'Lapangan terbuka dengan lampu sorot LED untuk sesi malam.',
            ],
        ];

        $courts = [];

        foreach ($definitions as $data) {
            $court = Court::query()->updateOrCreate(
                ['code' => $data['code']],
                [
                    'name' => $data['name'],
                    'location' => $data['location'],
                    'court_type' => $data['court_type'],
                    'weekday_price' => 150000,
                    'weekend_percentage' => 25,
                    'is_active' => true,
                    'sort_order' => $data['sort_order'],
                    'notes' => $data['notes'],
                ],
            );

            foreach (range(0, 6) as $dayOfWeek) {
                CourtOperatingHour::query()->updateOrCreate(
                    [
                        'court_id' => $court->id,
                        'day_of_week' => $dayOfWeek,
                    ],
                    [
                        'open_time' => '07:00:00',
                        'close_time' => '22:00:00',
                        'is_closed' => false,
                    ],
                );
            }

            $courts[$data['code']] = $court;
        }

        return $courts;
    }

    /**
     * Seed sample reservations including pending, confirmed, completed, and cancelled statuses.
     *
     * @param  array<string, Court>  $courts
     */
    private function seedSampleReservations(array $courts, User $pelanggan1, User $pelanggan2): void
    {
        $tomorrow = now()->addDay()->startOfDay();
        $yesterday = now()->subDay()->startOfDay();

        $samples = [
            [
                'reservation_number' => 'RSV-DEMO-0001',
                'user_id' => $pelanggan1->id,
                'court_id' => $courts['CRT-01']->id,
                'booking_date' => $tomorrow->toDateString(),
                'start_at' => $tomorrow->setTime(10, 0),
                'end_at' => $tomorrow->setTime(11, 0),
                'duration_minutes' => 60,
                'player_count' => 4,
                'status' => Reservation::STATUS_CONFIRMED,
                'source' => 'pelanggan',
                'notes' => 'Latihan rutin pagi.',
                'confirmed_at' => now(),
                'cancelled_at' => null,
            ],
            [
                'reservation_number' => 'RSV-DEMO-0002',
                'user_id' => $pelanggan2->id,
                'court_id' => $courts['CRT-01']->id,
                'booking_date' => $tomorrow->toDateString(),
                'start_at' => $tomorrow->setTime(14, 0),
                'end_at' => $tomorrow->setTime(15, 30),
                'duration_minutes' => 90,
                'player_count' => 4,
                'status' => Reservation::STATUS_PENDING,
                'source' => 'pelanggan',
                'notes' => 'Mohon disiapkan bola padel tambahan.',
                'confirmed_at' => null,
                'cancelled_at' => null,
            ],
            [
                'reservation_number' => 'RSV-DEMO-0003',
                'user_id' => $pelanggan1->id,
                'court_id' => $courts['CRT-02']->id,
                'booking_date' => $tomorrow->toDateString(),
                'start_at' => $tomorrow->setTime(10, 0),
                'end_at' => $tomorrow->setTime(11, 0),
                'duration_minutes' => 60,
                'player_count' => 2,
                'status' => Reservation::STATUS_CANCELLED,
                'source' => 'pelanggan',
                'notes' => 'Dibatalkan karena perubahan jadwal tim.',
                'confirmed_at' => null,
                'cancelled_at' => now(),
            ],
            [
                'reservation_number' => 'RSV-DEMO-0004',
                'user_id' => $pelanggan2->id,
                'court_id' => $courts['CRT-03']->id,
                'booking_date' => $yesterday->toDateString(),
                'start_at' => $yesterday->setTime(16, 0),
                'end_at' => $yesterday->setTime(17, 0),
                'duration_minutes' => 60,
                'player_count' => 4,
                'status' => Reservation::STATUS_COMPLETED,
                'source' => 'pelanggan',
                'notes' => 'Sesi sore selesai.',
                'confirmed_at' => now()->subDays(2),
                'cancelled_at' => null,
            ],
        ];

        foreach ($samples as $sample) {
            Reservation::query()->updateOrCreate(
                ['reservation_number' => $sample['reservation_number']],
                $sample,
            );
        }
    }
}
