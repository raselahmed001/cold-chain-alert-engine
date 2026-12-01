<?php

namespace App\Console\Commands;

use App\Jobs\DetectOfflineSensors;
use App\Models\Sensor;
use App\Tenancy\TenantScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sensors:check-offline')]
#[Description('Queue offline detection for every tenant that has silent sensors')]
class CheckOfflineSensors extends Command
{
    public function handle(): int
    {
        // Deliberately cross-tenant: it only reads tenant ids, then hands each
        // tenant to a job that runs inside that tenant's context.
        $tenantIds = Sensor::query()
            ->withoutGlobalScope(TenantScope::class)
            ->dueForOffline()
            ->distinct()
            ->pluck('tenant_id');

        $tenantIds->each(fn (int $tenantId) => DetectOfflineSensors::dispatch($tenantId));

        $this->info("Queued offline detection for {$tenantIds->count()} tenant(s).");

        return self::SUCCESS;
    }
}
