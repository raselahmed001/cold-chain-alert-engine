<?php

namespace App\Services\Sensors;

use App\Models\Sensor;
use App\Services\Alerts\AlertLifecycle;
use Illuminate\Support\Facades\DB;

/**
 * Takes the same sensor lock as reading processing, so a change never
 * interleaves with an evaluation.
 */
class SensorManager
{
    public function __construct(private readonly AlertLifecycle $lifecycle) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Sensor $sensor, array $attributes): Sensor
    {
        return DB::transaction(function () use ($sensor, $attributes): Sensor {
            $locked = Sensor::query()->lockForUpdate()->findOrFail($sensor->id);
            $locked->update($attributes);

            return $locked;
        }, attempts: 3);
    }

    public function delete(Sensor $sensor): void
    {
        DB::transaction(function () use ($sensor): void {
            $locked = Sensor::query()->lockForUpdate()->findOrFail($sensor->id);

            foreach ($locked->alertRules()->get() as $rule) {
                $this->lifecycle->discard($rule);
                $rule->delete();
            }

            $locked->delete();
        }, attempts: 3);
    }
}
