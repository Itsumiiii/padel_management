<?php

namespace Database\Factories;

use App\Models\Court;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Court>
 */
class CourtFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CRT-'.strtoupper(fake()->unique()->bothify('##??')),
            'name' => 'Lapangan '.fake()->unique()->numberBetween(1, 99),
            'location' => 'Area Utama',
            'court_type' => fake()->randomElement(['indoor', 'outdoor', 'covered']),
            'weekday_price' => 150000,
            'weekend_percentage' => 33.3333,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(1, 10),
            'notes' => null,
        ];
    }

    /**
     * Indicate that the court is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
