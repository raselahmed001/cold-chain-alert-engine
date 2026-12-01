<?php

namespace Database\Factories;

use App\Models\Sensor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sensor>
 */
class SensorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'external_id' => 'fridge-'.fake()->unique()->numberBetween(1, 1000000),
            'name' => 'Vaccine fridge',
            'location' => 'Main pharmacy',
            'offline_after_minutes' => 15,
        ];
    }
}
