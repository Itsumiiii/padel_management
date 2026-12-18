<?php

namespace Database\Factories;

use App\Models\Court;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $bookingDate = now()->addDay()->startOfDay();
        $startHour = fake()->numberBetween(8, 20);
        $startAt = $bookingDate->setTime($startHour, 0);
        $endAt = $startAt->addHour();

        return [
            'reservation_number' => Reservation::generateReservationNumber(),
            'user_id' => User::factory(),
            'court_id' => Court::factory(),
            'booking_date' => $bookingDate->toDateString(),
            'start_at' => $startAt,
            'end_at' => $endAt,
            'duration_minutes' => 60,
            'player_count' => 4,
            'status' => Reservation::STATUS_PENDING,
            'source' => 'pelanggan',
            'notes' => null,
            'confirmed_at' => null,
            'cancelled_at' => null,
        ];
    }

    /**
     * Indicate that the reservation is confirmed.
     */
    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Reservation::STATUS_CONFIRMED,
            'confirmed_at' => now(),
        ]);
    }

    /**
     * Indicate that the reservation is completed.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Reservation::STATUS_COMPLETED,
            'confirmed_at' => now()->subDay(),
        ]);
    }

    /**
     * Indicate that the reservation is cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Reservation::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);
    }
}
