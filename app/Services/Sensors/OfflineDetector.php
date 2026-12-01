<?php

namespace App\Services\Sensors;

use App\Enums\WebhookEventType;
use App\Models\Sensor;
use App\Services\Webhooks\WebhookPublisher;
use Illuminate\Support\Facades\DB;

class OfflineDetector
{
    public function __construct(private readonly WebhookPublisher $publisher) {}

    /**
     * Marks a silent sensor offline and publishes one event for the outage.
     */
    public function markOffline(int $sensorId): void
    {
        DB::transaction(function () use ($sensorId): void {
            // Re-checked under a lock, because a reading may have just arrived.
            $sensor = Sensor::query()->dueForOffline()->lockForUpdate()->find($sensorId);

            if ($sensor === null) {
                return;
            }

            $sensor->forceFill(['offline_since' => now()])->save();

            $this->publisher->publish(
                WebhookEventType::SensorOffline,
                "sensor:{$sensor->id}:offline:{$sensor->offline_due_at->getTimestamp()}",
                [
                    'sensor_id' => $sensor->external_id,
                    'last_reading_at' => $sensor->last_reading_at?->toIso8601ZuluString(),
                    'offline_after_minutes' => $sensor->offline_after_minutes,
                ],
            );
        }, attempts: 3);
    }
}
