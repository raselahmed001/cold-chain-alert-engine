<?php

namespace App\Enums;

enum AlertState: string
{
    case Ok = 'ok';
    case Alerting = 'alerting';
    case Resolved = 'resolved';
}
