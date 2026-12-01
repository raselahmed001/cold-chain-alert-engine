<?php

namespace Database\Factories;

use App\Enums\RuleOperator;
use App\Models\AlertRule;
use App\Models\Sensor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertRule>
 */
class AlertRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sensor_id' => Sensor::factory(),
            'operator' => RuleOperator::GreaterThan,
            'threshold' => 8,
            'duration_minutes' => 10,
        ];
    }
}
