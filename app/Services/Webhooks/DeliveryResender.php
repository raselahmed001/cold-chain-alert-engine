<?php

namespace App\Services\Webhooks;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeliveryResender
{
    public function __construct(private readonly DeliveryDispatcher $dispatcher) {}

    /**
     * Starts a new retry cycle for the same event id.
     */
    public function resend(WebhookDelivery $delivery): WebhookDelivery
    {
        return DB::transaction(function () use ($delivery): WebhookDelivery {
            $locked = WebhookDelivery::query()->with('endpoint')->lockForUpdate()->findOrFail($delivery->id);

            if ($locked->status === DeliveryStatus::Sending) {
                throw new ConflictHttpException('This delivery is being sent right now.');
            }

            if (! $locked->endpoint->canReceive()) {
                throw new ConflictHttpException('The webhook endpoint is inactive or deleted.');
            }

            $locked->update([
                'status' => DeliveryStatus::Pending,
                'cycle_attempts' => 0,
                'next_attempt_at' => now(),
                'delivered_at' => null,
            ]);

            $this->dispatcher->dispatch($locked, $locked->endpoint);

            return $locked->load('event');
        });
    }
}
