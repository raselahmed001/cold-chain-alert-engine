<?php

namespace App\Services\Webhooks;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;

class DeliveryDispatcher
{
    /**
     * Queues a delivery for its next attempt, once the transaction has committed.
     * Failing endpoints use a separate queue so healthy ones are not delayed.
     */
    public function dispatch(WebhookDelivery $delivery, WebhookEndpoint $endpoint, bool $slow = false): void
    {
        $slow = $slow || $endpoint->consecutive_failures >= config('coldchain.webhooks.slow_after_failures');

        DeliverWebhook::dispatch($delivery->tenant_id, $delivery->id)
            ->onQueue(config($slow ? 'coldchain.queues.webhooks_slow' : 'coldchain.queues.webhooks'))
            ->delay($delivery->next_attempt_at)
            ->afterCommit();
    }
}
