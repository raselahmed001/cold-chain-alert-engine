<?php

namespace Tests\Feature;

use App\Jobs\ProcessReading;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Tenancy\MissingTenantContextException;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $mine;

    private Tenant $theirs;

    /** @var array<string, int> */
    private array $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo($this->minute(60));

        $this->mine = Tenant::factory()->withApiKey('cck_mine')->create();
        $this->theirs = Tenant::factory()->withApiKey('cck_theirs')->create();

        $this->foreign = $this->asTenant($this->theirs, function (): array {
            $sensor = Sensor::factory()->create(['external_id' => 'their-fridge']);
            $rule = AlertRule::factory()->for($sensor)->create(['duration_minutes' => 0]);
            $endpoint = WebhookEndpoint::factory()->create();
            $this->recordAt($sensor, 0, 20);

            return [
                'sensor' => $sensor->id,
                'rule' => $rule->id,
                'endpoint' => $endpoint->id,
                'alert' => $sensor->alerts()->sole()->id,
                'delivery' => WebhookDelivery::sole()->id,
                'user' => User::factory()->for($this->theirs)->create()->id,
            ];
        });
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function foreignResources(): array
    {
        $routes = [
            ['get', 'sensors/{sensor}'], ['patch', 'sensors/{sensor}'], ['delete', 'sensors/{sensor}'],
            ['get', 'sensors/{sensor}/readings'], ['get', 'sensors/{sensor}/rules'], ['post', 'sensors/{sensor}/rules'],
            ['get', 'rules/{rule}'], ['patch', 'rules/{rule}'], ['delete', 'rules/{rule}'],
            ['get', 'alerts/{alert}'],
            ['get', 'webhook-endpoints/{endpoint}'], ['patch', 'webhook-endpoints/{endpoint}'],
            ['delete', 'webhook-endpoints/{endpoint}'],
            ['get', 'deliveries/{delivery}'], ['post', 'deliveries/{delivery}/resend'],
            ['get', 'users/{user}'], ['patch', 'users/{user}'], ['delete', 'users/{user}'],
        ];

        $cases = [];

        foreach ($routes as [$method, $path]) {
            $cases["{$method} {$path}"] = [$method, $path];
        }

        return $cases;
    }

    #[DataProvider('foreignResources')]
    public function test_owners_get_404_for_another_tenants_resource(string $method, string $path): void
    {
        $this->actingInTenant($this->mine);

        $this->json($method, $this->url($path))->assertNotFound()->assertJsonPath('error.message', 'Resource not found.');
    }

    #[DataProvider('foreignResources')]
    public function test_staff_get_404_rather_than_403_for_another_tenants_resource(string $method, string $path): void
    {
        $this->actingInTenant($this->mine, owner: false);

        $this->json($method, $this->url($path))->assertNotFound();
    }

    public function test_lists_contain_no_foreign_rows(): void
    {
        $this->actingInTenant($this->mine);

        foreach (['sensors', 'sensors/status', 'alerts', 'webhook-endpoints', 'deliveries', 'delivery-logs'] as $path) {
            $this->getJson("api/{$path}")->assertOk()->assertJsonCount(0, 'data');
        }

        $this->getJson('api/users')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_filters_cannot_reach_foreign_rows(): void
    {
        $this->actingInTenant($this->mine);

        $this->getJson('api/alerts?sensor_id=their-fridge')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("api/deliveries?endpoint_id={$this->foreign['endpoint']}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_tenant_header_must_match_the_user(): void
    {
        $this->actingInTenant($this->mine);

        $this->getJson('api/sensors', ['X-Tenant-ID' => (string) $this->theirs->id])->assertNotFound();
        $this->getJson('api/sensors', ['X-Tenant-ID' => '999999'])->assertNotFound();
        $this->getJson('api/sensors', ['X-Tenant-ID' => 'abc'])->assertBadRequest();
    }

    public function test_the_tenant_header_is_required(): void
    {
        $this->actingInTenant($this->mine);
        $this->flushHeaders();

        $this->getJson('api/sensors')->assertBadRequest();
    }

    public function test_a_sensor_key_cannot_write_to_another_tenants_sensor(): void
    {
        $reading = ['sensor_id' => 'their-fridge', 'value' => 5, 'timestamp' => '2026-11-26T12:30:00Z'];

        $foreign = $this->postJson('api/readings', $reading, ['X-Api-Key' => 'cck_mine'])->assertUnprocessable();
        $unknown = $this->postJson('api/readings', [...$reading, 'sensor_id' => 'nothing'], ['X-Api-Key' => 'cck_mine']);

        // A foreign sensor looks exactly like a sensor that does not exist.
        $this->assertSame($unknown->json(), $foreign->json());
        Queue::assertNotPushed(ProcessReading::class);
    }

    public function test_two_tenants_may_use_the_same_sensor_id(): void
    {
        $this->actingInTenant($this->mine);

        $this->postJson('api/sensors', [
            'sensor_id' => 'their-fridge', 'name' => 'Mine', 'location' => 'Lab', 'offline_after_minutes' => 5,
        ])->assertCreated();
    }

    public function test_a_queued_job_cannot_touch_another_tenants_sensor(): void
    {
        config(['queue.default' => 'sync']);
        Queue::swap($this->app->make('queue'));

        dispatch_sync(new ProcessReading($this->mine->id, $this->foreign['sensor'], 30, '2026-11-26T12:30:00Z'));

        $this->assertSame(1, $this->asTenant($this->theirs, fn () => Reading::count()));
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_querying_without_a_tenant_fails_closed(): void
    {
        $this->expectException(MissingTenantContextException::class);

        Sensor::count();
    }

    public function test_the_database_rejects_cross_tenant_relations(): void
    {
        $this->expectException(QueryException::class);

        DB::table('readings')->insert([
            'tenant_id' => $this->mine->id,
            'sensor_id' => $this->foreign['sensor'],
            'value' => 1,
            'recorded_at' => now(),
            'created_at' => now(),
        ]);
    }

    private function url(string $path): string
    {
        return 'api/'.preg_replace_callback('/\{(\w+)\}/', fn (array $match) => (string) $this->foreign[$match[1]], $path);
    }
}
