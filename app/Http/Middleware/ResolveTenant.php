<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard API: the tenant comes from the X-Tenant-ID header and the signed-in
 * user must belong to it. Runs before route model binding.
 */
class ResolveTenant
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('X-Tenant-ID');

        abort_unless(ctype_digit($header), 400, 'A numeric X-Tenant-ID header is required.');

        // Same answer for a foreign and a non-existent tenant.
        abort_unless((int) $header === $request->user()->tenant_id, 404);

        return $this->tenant->run((int) $header, fn () => $next($request));
    }
}
