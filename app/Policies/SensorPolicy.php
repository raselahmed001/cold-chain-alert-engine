<?php

namespace App\Policies;

class SensorPolicy extends TenantResourcePolicy
{
    use AllowsStaffToView;
}
