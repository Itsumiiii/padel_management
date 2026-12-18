<?php

namespace Database\Factories;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourtOperatingHour>
 */
class CourtOperatingHourFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'court_id' => Court::factory(),
            'day_of_week' => fake()->numberBetween(0, 6),
            'open_time' => '07:00:00',
            'close_time' => '22:00:00',
            'is_closed' => false,
        ];
    }

    /**
     * Indicate that the court is closed on this day.
     */
    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_closed' => true,
        ]);
    }
}
