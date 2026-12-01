<?php

namespace App\Jobs\Middleware;

use App\Jobs\TenantJob;
use App\Tenancy\TenantContext;
use Closure;

class RestoreTenantContext
{
    public function handle(TenantJob $job, Closure $next): void
    {
        app(TenantContext::class)->run($job->tenantId, fn () => $next($job));
    }
}
