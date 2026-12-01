<?php

namespace App\Policies;

class ReadingPolicy extends TenantResourcePolicy
{
    use AllowsStaffToView;
}
