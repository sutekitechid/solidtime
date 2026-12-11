<?php

declare(strict_types=1);

namespace App\Enums;

use Datomatic\LaravelEnumHelper\LaravelEnumHelper;

enum AttendanceStatus: string
{
    use LaravelEnumHelper;

    case Sick = 'sick';
    case Permission = 'permission';
    case Leave = 'leave';
}
