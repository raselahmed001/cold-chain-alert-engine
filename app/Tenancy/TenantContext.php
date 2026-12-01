<?php

namespace App\Tenancy;

use Closure;

/**
 * Holds the tenant of the current request or queued job.
 */
final class TenantContext
{
    private ?int $tenantId = null;

    public function id(): int
    {
        return $this->tenantId ?? throw new MissingTenantContextException;
    }

    public function has(): bool
    {
        return $this->tenantId !== null;
    }

    public function set(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function forget(): void
    {
        $this->tenantId = null;
    }

    /**
     * Run a callback as the given tenant, then restore the previous context.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(int $tenantId, Closure $callback): mixed
    {
        $previous = $this->tenantId;
        $this->tenantId = $tenantId;

        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }
}
