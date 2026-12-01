<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Jobs\DetectOfflineSensors;
use App\Jobs\ProcessReading;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sensor $sensor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo($this->minute(60));

        $this->tenant = Tenant::factory()->withApiKey('cck_key')->create();
        $this->sensor = $this->asTenant($this->tenant, fn () => Sensor::factory()->create(['external_id' => 'fridge-01']));
    }

    public function test_a_company_can_register_sign_in_and_ingest(): void
    {
        $registered = $this->postJson('api/auth/register', [
            'company_name' => 'North Pharmacy', 'name' => 'Nia', 'email' => 'nia@north.test',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])->assertCreated();

        $key = $registered->json('data.sensor_api_key');
        $this->assertDatabaseHas('tenants', ['api_key_hash' => hash('sha256', $key)]);

        $login = $this->postJson('api/auth/login', [
            'company' => $registered->json('data.tenant.slug'), 'email' => 'nia@north.test', 'password' => 'Password123!',
        ])->assertOk();

        $this->withToken($login->json('data.token'))
            ->getJson('api/sensors', ['X-Tenant-ID' => (string) $login->json('data.tenant.id')])
            ->assertOk();
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $user = User::factory()->for($this->tenant)->create();

        $this->postJson('api/auth/login', ['company' => $this->tenant->slug, 'email' => $user->email, 'password' => 'nope'])
            ->assertUnprocessable();
    }

    public function test_requests_without_credentials_are_unauthenticated(): void
    {
        $this->get('api/sensors')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->postJson('api/readings', [])->assertUnauthorized();
        $this->postJson('api/readings', [], ['X-Api-Key' => 'wrong'])->assertUnauthorized();
    }

    public function test_a_valid_reading_is_accepted_and_queued(): void
    {
        Queue::fake();

        $this->ingest(['timestamp' => '2026-11-26T19:05:00+07:00'])->assertAccepted();

        Queue::assertPushedOn('readings', ProcessReading::class, fn (ProcessReading $job) => $job->tenantId === $this->tenant->id
            && $job->recordedAt === '2026-11-26T12:05:00Z');
        $this->assertDatabaseEmpty('readings');
    }

    public function test_the_queued_job_stores_the_reading(): void
    {
        $this->ingest()->assertAccepted();
        $this->ingest()->assertAccepted();

        $this->assertDatabaseCount('readings', 1);
        $this->assertDatabaseHas('sensors', ['id' => $this->sensor->id, 'last_value' => 9.2]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidReadings')]
    public function test_invalid_readings_are_rejected(array $payload, string $field): void
    {
        Queue::fake();

        $this->ingest($payload)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => [$field]]]);

        Queue::assertNothingPushed();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReadings(): array
    {
        return [
            'too far in the future' => [['timestamp' => '2026-11-26T13:06:00Z'], 'timestamp'],
            'no time zone' => [['timestamp' => '2026-11-26 12:00:00'], 'timestamp'],
            'not a number' => [['value' => 'warm'], 'value'],
            'unknown sensor' => [['sensor_id' => 'ghost'], 'sensor_id'],
            'array sensor id' => [['sensor_id' => ['fridge-01']], 'sensor_id'],
        ];
    }

    public function test_a_timestamp_within_five_minutes_of_the_future_is_accepted(): void
    {
        Queue::fake();

        $this->ingest(['timestamp' => '2026-11-26T13:05:00Z'])->assertAccepted();
    }

    public function test_ingestion_is_rate_limited(): void
    {
        Queue::fake();
        config(['coldchain.rate_limits.readings' => 2]);

        $this->ingest()->assertAccepted();
        $this->ingest()->assertAccepted();
        $this->ingest()->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_staff_can_view_but_not_manage(): void
    {
        $this->actingInTenant($this->tenant, owner: false);

        $this->getJson('api/sensors')->assertOk();
        $this->getJson('api/sensors/status')->assertOk();
        $this->getJson("api/sensors/{$this->sensor->id}/readings")->assertOk();
        $this->getJson('api/alerts')->assertOk();

        $this->postJson('api/sensors', [])->assertForbidden();
        $this->patchJson("api/sensors/{$this->sensor->id}", [])->assertForbidden();
        $this->postJson("api/sensors/{$this->sensor->id}/rules", [])->assertForbidden();
        $this->getJson('api/webhook-endpoints')->assertForbidden();
        $this->postJson('api/webhook-endpoints', [])->assertForbidden();
        $this->getJson('api/users')->assertForbidden();
        $this->postJson('api/tenant/api-key')->assertForbidden();
    }

    public function test_an_owner_manages_sensors_and_rules(): void
    {
        $this->actingInTenant($this->tenant);

        $id = $this->postJson('api/sensors', [
            'sensor_id' => 'freezer-9', 'name' => 'Freezer', 'location' => 'Lab', 'offline_after_minutes' => 10,
        ])->assertCreated()->assertJsonPath('data.unit', '°C')->json('data.id');

        $rule = $this->postJson("api/sensors/{$id}/rules", ['operator' => '>', 'threshold' => 8, 'duration_minutes' => 10])
            ->assertCreated()->assertJsonPath('data.state', 'ok')->json('data.id');

        $this->patchJson("api/rules/{$rule}", ['threshold' => 9])->assertOk()->assertJsonPath('data.threshold', 9);
        $this->patchJson("api/sensors/{$id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
        $this->deleteJson("api/rules/{$rule}")->assertNoContent();
        $this->deleteJson("api/sensors/{$id}")->assertNoContent();
    }

    public function test_the_sensor_api_key_can_be_rotated(): void
    {
        Queue::fake();
        $this->actingInTenant($this->tenant);

        $key = $this->postJson('api/tenant/api-key')->assertCreated()->json('data.sensor_api_key');

        $this->ingest()->assertUnauthorized();
        $this->ingest(key: $key)->assertAccepted();
    }

    public function test_the_last_owner_cannot_be_removed(): void
    {
        $owner = $this->actingInTenant($this->tenant);

        $this->deleteJson("api/users/{$owner->id}")->assertConflict();
        $this->patchJson("api/users/{$owner->id}", ['role' => 'staff'])->assertConflict();
    }

    public function test_the_webhook_secret_is_returned_only_once_and_stored_encrypted(): void
    {
        $this->actingInTenant($this->tenant);

        $created = $this->postJson('api/webhook-endpoints', [
            'url' => 'https://hooks.example.com/a', 'events' => ['alert.triggered'],
        ])->assertCreated();

        $secret = $created->json('meta.secret');
        $this->assertNotEmpty($secret);
        $this->assertArrayNotHasKey('secret', $created->json('data'));
        $this->assertStringNotContainsString($secret, $this->getJson('api/webhook-endpoints')->getContent());
        $this->assertNotSame($secret, DB::table('webhook_endpoints')->value('secret'));
    }

    #[DataProvider('unsafeUrls')]
    public function test_unsafe_webhook_urls_are_rejected(string $url, string $resolvesTo): void
    {
        $this->fakeDns([$resolvesTo]);
        $this->actingInTenant($this->tenant);

        $this->postJson('api/webhook-endpoints', ['url' => $url, 'events' => ['alert.triggered']])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['url']]]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'localhost' => ['http://localhost/hook', '127.0.0.1'],
            'loopback ip' => ['http://127.0.0.1/hook', '127.0.0.1'],
            'private ip' => ['http://192.168.1.10/hook', '192.168.1.10'],
            'cloud metadata' => ['http://169.254.169.254/latest', '169.254.169.254'],
            'ipv6 loopback' => ['http://[::1]/hook', '::1'],
            'mapped ipv4' => ['http://[::ffff:127.0.0.1]/hook', '127.0.0.1'],
            'carrier grade nat' => ['http://100.64.0.1/hook', '100.64.0.1'],
            'name resolving privately' => ['https://internal.example.com/hook', '10.1.2.3'],
            'numeric host' => ['http://2130706433/hook', '127.0.0.1'],
            'other scheme' => ['ftp://example.com/hook', '93.184.215.14'],
            'credentials' => ['https://user:pass@example.com/hook', '93.184.215.14'],
        ];
    }

    public function test_private_targets_are_allowed_only_in_a_local_environment(): void
    {
        $this->fakeDns(['127.0.0.1']);
        config(['coldchain.webhooks.allow_private_targets' => true]);
        $this->actingInTenant($this->tenant);
        $payload = ['url' => 'http://127.0.0.1:9000/hook', 'events' => ['alert.triggered']];

        $this->postJson('api/webhook-endpoints', $payload)->assertCreated();

        $this->app['env'] = 'production';

        $this->postJson('api/webhook-endpoints', $payload)->assertUnprocessable();
    }

    public function test_an_offline_sensor_is_reported_once_per_outage(): void
    {
        $this->asTenant($this->tenant, fn () => WebhookEndpoint::factory()->create());
        Queue::fake([DeliverWebhook::class]);

        $this->recordAt($this->sensor, 60, 5);
        $this->artisan('sensors:check-offline');
        $this->assertDatabaseCount('webhook_events', 0);

        $this->travel(16)->minutes();
        $this->artisan('sensors:check-offline');
        $this->artisan('sensors:check-offline');
        $this->assertDatabaseCount('webhook_events', 1);

        // The sensor returns, then goes silent again: a second outage.
        $this->recordAt($this->sensor, 76, 5);
        $this->travel(16)->minutes();
        $this->artisan('sensors:check-offline');

        $this->asTenant($this->tenant, function (): void {
            $this->assertSame(2, WebhookEvent::where('type', 'sensor.offline')->count());
            $this->assertSame(2, WebhookDelivery::count());
        });
    }

    public function test_offline_detection_queues_one_job_per_tenant(): void
    {
        $this->travel(20)->minutes();
        Queue::fake();

        $this->artisan('sensors:check-offline');

        Queue::assertPushed(DetectOfflineSensors::class, fn (DetectOfflineSensors $job) => $job->tenantId === $this->tenant->id);
    }

    public function test_the_sensor_status_report(): void
    {
        $this->actingInTenant($this->tenant);
        $this->getJson('api/sensors/status')->assertJsonPath('data.0.status', 'offline')->assertJsonPath('data.0.latest_reading', null);

        $this->recordAt($this->sensor, 59, 4.5);

        $this->getJson('api/sensors/status?status=online')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.latest_reading.value', 4.5);
        $this->getJson('api/sensors/status?status=offline')->assertJsonCount(0, 'data');
    }

    public function test_alert_history_can_be_filtered(): void
    {
        $this->asTenant($this->tenant, fn () => AlertRule::factory()->for($this->sensor)->create(['duration_minutes' => 0]));
        $this->recordAt($this->sensor, 0, 9);
        $this->recordAt($this->sensor, 5, 7);
        $this->recordAt($this->sensor, 30, 9);
        $this->actingInTenant($this->tenant);

        $this->getJson('api/alerts')->assertJsonCount(2, 'data')->assertJsonStructure(['data', 'links', 'meta']);
        $this->getJson('api/alerts?state=resolved&sensor_id=fridge-01')->assertJsonCount(1, 'data');
        $this->getJson('api/alerts?from=2026-11-26T12:20:00Z')->assertJsonCount(1, 'data');
        $this->getJson('api/alerts?to=2026-11-26T12:20:00Z')->assertJsonCount(1, 'data');
        $this->getJson('api/alerts?state=ok')->assertUnprocessable();
    }

    /**
     * Lazy loading throws in tests, and the query count must not grow with rows.
     */
    public function test_list_endpoints_have_no_n_plus_one_queries(): void
    {
        Queue::fake();
        $this->asTenant($this->tenant, fn () => WebhookEndpoint::factory()->create());
        $this->actingInTenant($this->tenant);

        $addSensor = function (): void {
            $this->asTenant($this->tenant, function (): void {
                $sensor = Sensor::factory()->create();
                AlertRule::factory()->for($sensor)->create(['duration_minutes' => 0]);
                $this->recordAt($sensor, 1, 20);
            });
        };

        $count = function (string $path): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->getJson($path)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $paths = ['api/sensors', 'api/sensors/status', 'api/alerts', 'api/deliveries', 'api/delivery-logs'];

        $addSensor();
        $addSensor();
        $before = array_map($count, $paths);

        $addSensor();
        $addSensor();
        $addSensor();

        $this->assertSame($before, array_map($count, $paths));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ingest(array $payload = [], string $key = 'cck_key'): TestResponse
    {
        return $this->postJson(
            'api/readings',
            [...['sensor_id' => 'fridge-01', 'value' => 9.2, 'timestamp' => '2026-11-26T12:05:00Z'], ...$payload],
            ['X-Api-Key' => $key],
        );
    }
}
