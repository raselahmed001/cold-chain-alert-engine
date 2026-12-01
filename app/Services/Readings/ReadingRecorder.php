<?php

namespace App\Services\Readings;

use App\Models\Reading;
use App\Models\Sensor;
use App\Services\Alerts\AlertEvaluator;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ReadingRecorder
{
    public function __construct(private readonly AlertEvaluator $evaluator) {}

    /**
     * Stores a reading and applies every rule of its sensor in one transaction.
     * Safe to run more than once for the same reading.
     */
    public function record(int $sensorId, float $value, CarbonInterface $recordedAt): void
    {
        DB::transaction(function () use ($sensorId, $value, $recordedAt): void {
            // Serialises all workers handling this sensor.
            $sensor = Sensor::query()->lockForUpdate()->find($sensorId);

            if ($sensor === null) {
                return;
            }

            try {
                $reading = Reading::create([
                    'sensor_id' => $sensor->id,
                    'value' => round($value, 3),
                    'recorded_at' => $recordedAt,
                ]);
            } catch (UniqueConstraintViolationException) {
                return;
            }

            $this->updateLatest($sensor, $reading);

            foreach ($sensor->alertRules()->orderBy('id')->get() as $rule) {
                $this->evaluator->evaluate($rule->setRelation('sensor', $sensor), $reading);
            }
        }, attempts: 3);
    }

    private function updateLatest(Sensor $sensor, Reading $reading): void
    {
        if ($sensor->last_reading_at?->greaterThanOrEqualTo($reading->recorded_at)) {
            return;
        }

        $sensor->forceFill([
            'last_reading_at' => $reading->recorded_at,
            'last_value' => $reading->value,
        ])->save();
    }
}
