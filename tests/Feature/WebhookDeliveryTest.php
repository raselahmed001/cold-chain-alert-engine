<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\DeliveryProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private WebhookEndpoint $endpoint;

    private WebhookDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo($this->minute(60));

        $this->tenant = Tenant::factory()->create();

        $this->asTenant($this->tenant, function (): void {
            $sensor = Sensor::factory()->create();
            AlertRule::factory()->for($sensor)->create(['duration_minutes' => 0]);
            $this->endpoint = WebhookEndpoint::factory()->create();
            $this->recordAt($sensor, 0, 20);
            $this->delivery = WebhookDelivery::sole();
        });
    }

    public function test_a_state_change_queues_the_delivery_and_sends_nothing_inline(): void
    {
        Queue::assertPushedOn('webhooks', DeliverWebhook::class);
        Http::assertNothingSent();
    }

    public function test_the_request_is_signed(): void
    {
        Http::fake(['*' => Http::response()]);

        $this->process();

        Http::assertSent(function (Request $request): bool {
            $expected = hash_hmac('sha256', $request->body(), 'whsec_test_secret_value_1234567890');

            return $request->hasHeader('X-Signature', $expected)
                && $request->hasHeader('X-Event-Id', json_decode($request->body())->id)
                && $request->hasHeader('X-Timestamp', (string) now()->getTimestamp());
        });

        $this->assertSame(DeliveryStatus::Delivered, $this->fresh()->status);
    }

    public function test_failures_are_retried_with_exponential_backoff_and_the_same_event_id(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        foreach ([30, 60, 120, 240, 480, 960] as $delay) {
            $this->process();

            $delivery = $this->fresh();
            $this->assertSame(DeliveryStatus::Pending, $delivery->status);
            $this->assertEquals($delay, now()->diffInSeconds($delivery->next_attempt_at));

            $this->travel($delay)->seconds();
        }

        $this->process();

        $this->assertSame(DeliveryStatus::Failed, $this->fresh()->status);
        $this->assertNull($this->fresh()->next_attempt_at);
        Http::assertSentCount(7);
        $this->assertCount(1, Http::recorded()->map(fn (array $pair) => $pair[0]->header('X-Event-Id')[0])->unique());

        $this->asTenant($this->tenant, function (): void {
            $this->assertSame(range(1, 7), WebhookDeliveryAttempt::orderBy('id')->pluck('attempt')->all());
            $this->assertSame(500, WebhookDeliveryAttempt::first()->response_code);
        });
    }

    public function test_a_timeout_is_logged_and_retried(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->process();

        $attempt = $this->asTenant($this->tenant, fn () => WebhookDeliveryAttempt::sole());
        $this->assertNull($attempt->response_code);
        $this->assertSame('connection_failed_or_timed_out', $attempt->error);
        $this->assertNotNull($attempt->next_retry_at);
    }

    public function test_redirects_are_not_followed(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/'])]);

        $this->process();

        Http::assertSentCount(1);
        $this->assertSame(DeliveryStatus::Pending, $this->fresh()->status);
    }

    public function test_a_job_that_runs_twice_sends_once(): void
    {
        Http::fake(['*' => Http::response()]);

        $this->process();
        $this->process();

        Http::assertSentCount(1);
    }

    public function test_a_saturated_endpoint_is_postponed_without_using_an_attempt(): void
    {
        $locks = [
            Cache::lock("webhook-endpoint:{$this->endpoint->id}1", 60),
            Cache::lock("webhook-endpoint:{$this->endpoint->id}2", 60),
        ];
        array_walk($locks, fn ($lock) => $lock->get());

        $this->process();

        Http::assertNothingSent();
        $this->assertSame(0, $this->fresh()->attempts);
        Queue::assertPushedOn('webhooks-slow', DeliverWebhook::class);
    }

    public function test_a_failing_endpoint_moves_to_the_slow_queue(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        foreach ([30, 60, 120] as $delay) {
            $this->process();
            $this->travel($delay)->seconds();
        }

        Queue::assertPushedOn('webhooks-slow', DeliverWebhook::class);
    }

    public function test_an_inactive_endpoint_receives_nothing(): void
    {
        $this->asTenant($this->tenant, fn () => $this->endpoint->update(['is_active' => false]));

        $this->process();

        Http::assertNothingSent();
        $this->assertSame(DeliveryStatus::Cancelled, $this->fresh()->status);
    }

    public function test_a_private_address_is_blocked_at_send_time(): void
    {
        $this->fakeDns(['10.0.0.5']);

        $this->process();

        Http::assertNothingSent();
        $this->assertSame('blocked_url', $this->asTenant($this->tenant, fn () => WebhookDeliveryAttempt::sole())->error);
    }

    public function test_the_scheduler_recovers_a_lost_job(): void
    {
        $this->travel(5)->minutes();
        Queue::fake();

        $this->artisan('webhooks:dispatch-due')->assertSuccessful();

        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job) => $job->tenantId === $this->tenant->id
            && $job->deliveryId === $this->delivery->id);
    }

    public function test_the_scheduler_releases_an_abandoned_claim(): void
    {
        $this->asTenant($this->tenant, fn () => $this->delivery->update([
            'status' => DeliveryStatus::Sending,
            'locked_until' => now()->subSecond(),
        ]));

        $this->artisan('webhooks:dispatch-due')->assertSuccessful();

        $this->assertSame(DeliveryStatus::Pending, $this->fresh()->status);
    }

    public function test_an_owner_can_resend_with_the_same_event_id(): void
    {
        Http::fake(['*' => Http::response()]);
        $this->process();
        $this->actingInTenant($this->tenant);

        $this->postJson("api/deliveries/{$this->delivery->id}/resend")->assertAccepted();
        $this->process();

        Http::assertSentCount(2);
        $this->assertSame(2, $this->fresh()->attempts);
        $this->assertCount(1, Http::recorded()->map(fn (array $pair) => $pair[0]->header('X-Event-Id')[0])->unique());
    }

    public function test_staff_cannot_resend_but_can_read_the_log(): void
    {
        $this->actingInTenant($this->tenant, owner: false);

        $this->postJson("api/deliveries/{$this->delivery->id}/resend")->assertForbidden();
        $this->getJson('api/delivery-logs')->assertOk();
    }

    public function test_the_delivery_log_can_be_filtered(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->process();
        $this->actingInTenant($this->tenant);

        $this->getJson("api/delivery-logs?status=failed&endpoint_id={$this->endpoint->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.response_code', 500)
            ->assertJsonPath('data.0.attempt', 1);

        $this->getJson('api/delivery-logs?status=succeeded')->assertJsonCount(0, 'data');
    }

    private function process(): void
    {
        $this->asTenant($this->tenant, fn () => $this->app->make(DeliveryProcessor::class)->process($this->delivery->id));
    }

    private function fresh(): WebhookDelivery
    {
        return $this->asTenant($this->tenant, fn () => WebhookDelivery::findOrFail($this->delivery->id));
    }
}
