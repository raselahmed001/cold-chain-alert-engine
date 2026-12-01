<?php

namespace App\Services\Alerts;

use App\Models\AlertRule;
use App\Models\Sensor;
use Illuminate\Support\Facades\DB;

/**
 * Rule changes take the same sensor lock as reading processing, so they never
 * interleave with an evaluation.
 */
class AlertRuleManager
{
    public function __construct(private readonly AlertLifecycle $lifecycle) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(AlertRule $rule, array $attributes): AlertRule
    {
        return DB::transaction(function () use ($rule, $attributes): AlertRule {
            $this->lockSensor($rule->sensor_id);

            $rule->refresh()->update($attributes);

            return $rule;
        }, attempts: 3);
    }

    public function delete(AlertRule $rule): void
    {
        DB::transaction(function () use ($rule): void {
            $this->lockSensor($rule->sensor_id);

            $this->lifecycle->discard($rule->refresh());
            $rule->delete();
        }, attempts: 3);
    }

    private function lockSensor(int $sensorId): void
    {
        Sensor::query()->lockForUpdate()->findOrFail($sensorId);
    }
}
