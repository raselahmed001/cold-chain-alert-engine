<?php

namespace App\Tenancy;

use RuntimeException;

final class MissingTenantContextException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tenant data was accessed without a tenant context.');
    }
}
