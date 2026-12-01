<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\SensorApiKey;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensors are not users: the tenant is resolved from the X-Api-Key header.
 */
class AuthenticateSensorKey
{
    public function __construct(
        private readonly SensorApiKey $apiKeys,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('X-Api-Key');
        $tenant = $key === '' ? null : $this->apiKeys->findTenant($key);

        if ($tenant === null) {
            throw new AuthenticationException;
        }

        return $this->tenant->run($tenant->id, fn () => $next($request));
    }
}
