<?php

namespace App\Policies;

class AlertPolicy extends TenantResourcePolicy
{
    use AllowsStaffToView;
}
