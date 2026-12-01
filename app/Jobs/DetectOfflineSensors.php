<?php

namespace App\Jobs;

use App\Models\Sensor;
use App\Services\Sensors\OfflineDetector;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

#[Tries(3)]
#[Timeout(60)]
#[UniqueFor(120)]
class DetectOfflineSensors extends TenantJob implements ShouldBeUnique
{
    public function __construct(int $tenantId)
    {
        parent::__construct($tenantId);

        $this->onQueue(config('coldchain.queues.maintenance'));
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(OfflineDetector $detector): void
    {
        Sensor::query()->dueForOffline()->select('id')->chunkById(200, function ($sensors) use ($detector): void {
            foreach ($sensors as $sensor) {
                $detector->markOffline($sensor->id);
            }
        });
    }
}
