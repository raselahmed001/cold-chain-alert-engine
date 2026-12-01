<?php

namespace App\Jobs;

use App\Services\Webhooks\DeliveryProcessor;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * One delivery attempt. Retries are tracked in the database rather than by the
 * queue, so they survive a Redis restart and can be inspected through the API.
 */
#[Tries(1)]
#[Timeout(30)]
class DeliverWebhook extends TenantJob
{
    public function __construct(int $tenantId, public readonly int $deliveryId)
    {
        parent::__construct($tenantId);
    }

    public function handle(DeliveryProcessor $processor): void
    {
        $processor->process($this->deliveryId);
    }
}
