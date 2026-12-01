<?php

namespace App\Services\Webhooks;

use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class WebhookSender
{
    public function __construct(
        private readonly UrlGuard $guard,
        private readonly WebhookSigner $signer,
    ) {}

    public function send(WebhookEndpoint $endpoint, WebhookEvent $event): SendResult
    {
        $startedAt = hrtime(true);
        $elapsed = fn (): int => intdiv(hrtime(true) - $startedAt, 1_000_000);

        try {
            // Checked again at send time, because DNS records can change.
            $target = $this->guard->inspect($endpoint->url);

            $response = Http::timeout(config('coldchain.webhooks.timeout'))
                ->connectTimeout(config('coldchain.webhooks.timeout'))
                ->withoutRedirecting()
                ->withOptions($target->httpOptions())
                ->withUserAgent('ColdChain-Webhooks/1.0')
                ->withHeaders([
                    'X-Signature' => $this->signer->sign($event->payload, $endpoint->secret),
                    'X-Event-Id' => $event->event_id,
                    'X-Timestamp' => (string) now()->getTimestamp(),
                ])
                ->withBody($event->payload, 'application/json')
                ->post($endpoint->url);

            return new SendResult(
                successful: $response->successful(),
                durationMs: $elapsed(),
                responseCode: $response->status(),
                error: $response->successful() ? null : 'non_2xx_response',
            );
        } catch (UnsafeUrlException) {
            return new SendResult(false, $elapsed(), error: 'blocked_url');
        } catch (ConnectionException) {
            return new SendResult(false, $elapsed(), error: 'connection_failed_or_timed_out');
        } catch (Throwable $exception) {
            report($exception);

            return new SendResult(false, $elapsed(), error: 'request_failed');
        }
    }
}
