<?php

namespace App\Services\Webhooks;

use App\Enums\AttemptStatus;
use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Performs one attempt of a delivery and schedules the next one on failure.
 * Delivery is "at least once"; receivers remove duplicates by event id.
 */
class DeliveryProcessor
{
    public function __construct(
        private readonly WebhookSender $sender,
        private readonly DeliveryDispatcher $dispatcher,
    ) {}

    public function process(int $deliveryId): void
    {
        $delivery = WebhookDelivery::query()->with(['endpoint', 'event'])->find($deliveryId);

        if ($delivery === null || ! $this->isDue($delivery)) {
            return;
        }

        if (! $delivery->endpoint->canReceive()) {
            $delivery->update(['status' => DeliveryStatus::Cancelled, 'next_attempt_at' => null]);

            return;
        }

        Cache::funnel("webhook-endpoint:{$delivery->webhook_endpoint_id}")
            ->limit(config('coldchain.webhooks.endpoint_concurrency'))
            ->releaseAfter(config('coldchain.webhooks.timeout') * 3)
            ->block(0)
            ->then(
                fn () => $this->attempt($delivery),
                fn () => $this->postpone($delivery),
            );
    }

    private function isDue(WebhookDelivery $delivery): bool
    {
        return $delivery->status === DeliveryStatus::Pending
            && $delivery->next_attempt_at?->lessThanOrEqualTo(now());
    }

    private function attempt(WebhookDelivery $delivery): void
    {
        if (! $this->claim($delivery)) {
            return;
        }

        $result = $this->sender->send($delivery->endpoint, $delivery->event);

        DB::transaction(function () use ($delivery, $result): void {
            // Reload, so that a retry after a deadlock writes every change again.
            $delivery->refresh();

            $retryAt = $this->nextRetryAt($delivery, $result);

            $delivery->attemptLogs()->create([
                'webhook_endpoint_id' => $delivery->webhook_endpoint_id,
                'event_id' => $delivery->event->event_id,
                'attempt' => $delivery->attempts,
                'status' => $result->successful ? AttemptStatus::Succeeded : AttemptStatus::Failed,
                'response_code' => $result->responseCode,
                'error' => $result->error,
                'duration_ms' => $result->durationMs,
                'next_retry_at' => $retryAt,
            ]);

            $delivery->update([
                'status' => match (true) {
                    $result->successful => DeliveryStatus::Delivered,
                    $retryAt !== null => DeliveryStatus::Pending,
                    default => DeliveryStatus::Failed,
                },
                'next_attempt_at' => $retryAt,
                'locked_until' => null,
                'delivered_at' => $result->successful ? now() : null,
            ]);

            $endpoint = $this->recordHealth($delivery->endpoint, $result->successful);

            if ($retryAt !== null) {
                $this->dispatcher->dispatch($delivery, $endpoint);
            }
        }, attempts: 3);
    }

    /**
     * Atomically takes ownership, so two workers never send the same attempt.
     */
    private function claim(WebhookDelivery $delivery): bool
    {
        $claimed = WebhookDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', DeliveryStatus::Pending)
            ->where('next_attempt_at', '<=', now())
            ->incrementEach(['attempts' => 1, 'cycle_attempts' => 1], [
                'status' => DeliveryStatus::Sending,
                'locked_until' => now()->addSeconds(config('coldchain.webhooks.claim_seconds')),
            ]);

        if ($claimed === 0) {
            return false;
        }

        $delivery->refresh();

        return true;
    }

    private function nextRetryAt(WebhookDelivery $delivery, SendResult $result): ?CarbonInterface
    {
        if ($result->successful || $delivery->cycle_attempts >= config('coldchain.webhooks.max_attempts')) {
            return null;
        }

        $delay = config('coldchain.webhooks.retry_base_seconds') * 2 ** ($delivery->cycle_attempts - 1);

        return now()->addSeconds($delay);
    }

    private function recordHealth(WebhookEndpoint $endpoint, bool $successful): WebhookEndpoint
    {
        $query = WebhookEndpoint::withTrashed()->whereKey($endpoint->id);

        $successful
            ? $query->update(['consecutive_failures' => 0])
            : $query->increment('consecutive_failures');

        return $endpoint->refresh();
    }

    /**
     * The endpoint is busy. Try again later without counting an attempt.
     */
    private function postpone(WebhookDelivery $delivery): void
    {
        if (! $this->isDue($delivery)) {
            return;
        }

        $delivery->update([
            'next_attempt_at' => now()->addSeconds(config('coldchain.webhooks.saturated_delay_seconds')),
        ]);

        $this->dispatcher->dispatch($delivery, $delivery->endpoint, slow: true);
    }
}
