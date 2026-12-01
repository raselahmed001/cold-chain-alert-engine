<?php

namespace App\Enums;

enum AttemptStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
