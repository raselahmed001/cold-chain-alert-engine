<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Sensor API keys are long random strings, so a fast SHA-256 hash is safe and
 * allows an indexed lookup on every ingestion request.
 */
class SensorApiKey
{
    public function generate(): string
    {
        return 'cck_'.Str::random(48);
    }

    public function hash(#[SensitiveParameter] string $key): string
    {
        return hash('sha256', $key);
    }

    public function findTenant(#[SensitiveParameter] string $key): ?Tenant
    {
        return Tenant::query()->where('api_key_hash', $this->hash($key))->first();
    }

    /**
     * Stores the hash of the key on the tenant (without saving).
     */
    public function assign(Tenant $tenant, #[SensitiveParameter] string $key): void
    {
        $tenant->forceFill([
            'api_key_hash' => $this->hash($key),
            'api_key_last_four' => substr($key, -4),
        ]);
    }
}
