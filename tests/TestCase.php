<?php

namespace Tests;

use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Readings\ReadingRecorder;
use App\Services\Webhooks\DnsResolver;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may touch the network or depend on real DNS.
        Http::preventStrayRequests();
        $this->fakeDns(['93.184.215.14']);
    }

    /**
     * @param  list<string>  $addresses
     */
    protected function fakeDns(array $addresses): void
    {
        $this->app->instance(DnsResolver::class, new class($addresses) extends DnsResolver
        {
            public function __construct(private readonly array $addresses) {}

            public function resolve(string $host): array
            {
                return $this->addresses;
            }
        });
    }

    protected function asTenant(Tenant $tenant, Closure $callback): mixed
    {
        return app(TenantContext::class)->run($tenant->id, $callback);
    }

    /**
     * Signs a new user in and sends the matching tenant header.
     */
    protected function actingInTenant(Tenant $tenant, bool $owner = true): User
    {
        $factory = User::factory()->for($tenant);
        $user = ($owner ? $factory : $factory->staff())->create();

        Sanctum::actingAs($user);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);

        return $user;
    }

    /**
     * Processes a reading taken the given number of minutes after 12:00.
     */
    protected function recordAt(Sensor $sensor, int $minute, float $value): void
    {
        $this->app->make(TenantContext::class)->run(
            $sensor->tenant_id,
            fn () => $this->app->make(ReadingRecorder::class)->record(
                $sensor->id,
                $value,
                $this->minute($minute),
            ),
        );
    }

    protected function minute(int $minute): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-11-26T12:00:00Z')->addMinutes($minute);
    }
}
