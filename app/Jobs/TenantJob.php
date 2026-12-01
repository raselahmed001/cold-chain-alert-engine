<?php

namespace App\Jobs;

use App\Jobs\Middleware\RestoreTenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Base class of every job that touches tenant data. The tenant id is part of
 * the serialised payload and restored before the job runs.
 */
abstract class TenantJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $tenantId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }
}
