<?php

namespace Tests\Feature;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AlertEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sensor $sensor;

    private AlertRule $rule;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo($this->minute(120));

        $this->tenant = Tenant::factory()->create();

        $this->asTenant($this->tenant, function (): void {
            $this->sensor = Sensor::factory()->create();
            $this->rule = AlertRule::factory()->for($this->sensor)->create();
            WebhookEndpoint::factory()->create();
        });
    }

    public function test_it_triggers_only_after_the_full_duration(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 9, 9.1);

        $this->assertEvents([]);

        $this->recordAt($this->sensor, 10, 9.4);

        $this->assertEvents(['alert.triggered']);
        $this->assertAlerts([[0, 10, null]]);
    }

    public function test_more_bad_readings_send_no_more_webhooks(): void
    {
        foreach ([0, 10, 11, 12, 30] as $minute) {
            $this->recordAt($this->sensor, $minute, 9);
        }

        $this->assertEvents(['alert.triggered']);
    }

    public function test_it_resolves_on_the_first_normal_reading(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9);
        $this->recordAt($this->sensor, 15, 8);

        $this->assertEvents(['alert.triggered', 'alert.resolved']);
        $this->assertAlerts([[0, 10, 15]]);
        $this->assertSame(AlertState::Resolved, $this->state());
    }

    public function test_a_normal_reading_restarts_the_duration(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 5, 7);
        $this->recordAt($this->sensor, 8, 9);
        $this->recordAt($this->sensor, 15, 9);

        $this->assertEvents([]);

        $this->recordAt($this->sensor, 18, 9);

        $this->assertAlerts([[8, 18, null]]);
    }

    public function test_zero_duration_triggers_immediately(): void
    {
        $this->asTenant($this->tenant, fn () => $this->rule->update(['duration_minutes' => 0]));

        $this->recordAt($this->sensor, 0, 9);

        $this->assertEvents(['alert.triggered']);
    }

    public function test_the_less_than_condition(): void
    {
        $this->asTenant($this->tenant, fn () => $this->rule->update(['operator' => '<', 'threshold' => 2]));

        $this->recordAt($this->sensor, 0, 1);
        $this->recordAt($this->sensor, 10, 1.5);
        $this->recordAt($this->sensor, 11, 2);

        $this->assertEvents(['alert.triggered', 'alert.resolved']);
    }

    public function test_duplicate_readings_are_ignored(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9);
        $this->recordAt($this->sensor, 10, 9);
        $this->recordAt($this->sensor, 10, 2);

        $this->assertEvents(['alert.triggered']);
        $this->asTenant($this->tenant, fn () => $this->assertSame(2, Reading::count()));
    }

    /**
     * @param  list<int>  $order
     */
    #[DataProvider('arrivalOrders')]
    public function test_a_sustained_breach_is_found_in_any_arrival_order(array $order): void
    {
        foreach ($order as $minute) {
            $this->recordAt($this->sensor, $minute, 9);
        }

        $this->assertEvents(['alert.triggered']);
        $this->asTenant($this->tenant, fn () => $this->assertSame(1, Alert::count()));
    }

    /**
     * @return array<string, array{list<int>}>
     */
    public static function arrivalOrders(): array
    {
        return [
            'in order' => [[0, 5, 10]],
            'reversed' => [[10, 5, 0]],
            'start arrives last' => [[5, 10, 0]],
        ];
    }

    public function test_a_late_normal_reading_prevents_a_false_alert(): void
    {
        $this->recordAt($this->sensor, 5, 7);
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9);

        $this->assertEvents([]);
    }

    public function test_a_late_run_that_already_ended_is_reported_and_resolved(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 20, 7);
        $this->recordAt($this->sensor, 12, 9);

        $this->assertEvents(['alert.triggered', 'alert.resolved']);
        $this->assertAlerts([[0, 12, 20]]);
    }

    public function test_a_late_normal_reading_before_the_trigger_does_not_retract_the_alert(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9);
        $this->recordAt($this->sensor, 5, 7);

        $this->assertEvents(['alert.triggered']);
        $this->assertSame(AlertState::Alerting, $this->state());
    }

    public function test_a_late_recovery_replays_the_newer_readings(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9);
        $this->recordAt($this->sensor, 20, 9);
        $this->recordAt($this->sensor, 30, 9);
        $this->recordAt($this->sensor, 15, 7);

        $this->assertEvents(['alert.triggered', 'alert.resolved', 'alert.triggered']);
        $this->assertAlerts([[0, 10, 15], [20, 30, null]]);
    }

    public function test_readings_older_than_the_last_resolution_change_nothing(): void
    {
        $this->recordAt($this->sensor, 30, 9);
        $this->recordAt($this->sensor, 40, 9);
        $this->recordAt($this->sensor, 45, 7);

        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 15, 9);

        $this->assertEvents(['alert.triggered', 'alert.resolved']);
    }

    public function test_the_webhook_payload_describes_the_alert(): void
    {
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 10, 9.4);

        $payload = $this->asTenant($this->tenant, fn () => json_decode(WebhookEvent::sole()->payload, true));

        $this->assertStringStartsWith('evt_', $payload['id']);
        $this->assertSame('alert.triggered', $payload['type']);
        $this->assertSame($this->tenant->id, $payload['tenant_id']);
        $this->assertSame($this->sensor->external_id, $payload['data']['sensor_id']);
        $this->assertSame($this->rule->id, $payload['data']['rule_id']);
        $this->assertSame(9.4, $payload['data']['value']);
        $this->assertEquals(8, $payload['data']['threshold']);
    }

    /**
     * @param  list<string>  $types
     */
    private function assertEvents(array $types): void
    {
        $this->assertSame($types, $this->asTenant(
            $this->tenant,
            fn () => WebhookEvent::query()->orderBy('id')->get()->map(fn (WebhookEvent $event) => $event->type->value)->all(),
        ));
    }

    /**
     * @param  list<array{int, int, int|null}>  $expected  Start, trigger and end minutes.
     */
    private function assertAlerts(array $expected): void
    {
        $actual = $this->asTenant($this->tenant, fn () => Alert::query()->orderBy('started_at')->get()->map(fn (Alert $alert) => [
            (int) $this->minute(0)->diffInMinutes($alert->started_at),
            (int) $this->minute(0)->diffInMinutes($alert->triggered_at),
            $alert->ended_at === null ? null : (int) $this->minute(0)->diffInMinutes($alert->ended_at),
        ])->all());

        $this->assertSame($expected, $actual);
    }

    private function state(): AlertState
    {
        return $this->asTenant($this->tenant, fn () => $this->rule->refresh()->state);
    }
}
