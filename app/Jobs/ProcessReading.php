<?php

namespace App\Jobs;

use App\Services\Readings\ReadingRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

#[Tries(10)]
#[Backoff(5, 15, 60, 300)]
#[Timeout(60)]
class ProcessReading extends TenantJob
{
    public function __construct(
        int $tenantId,
        public readonly int $sensorId,
        public readonly float $value,
        public readonly string $recordedAt,
    ) {
        parent::__construct($tenantId);

        $this->onQueue(config('coldchain.queues.readings'));
    }

    public function handle(ReadingRecorder $recorder): void
    {
        $recorder->record($this->sensorId, $this->value, CarbonImmutable::parse($this->recordedAt)->utc());
    }
}
