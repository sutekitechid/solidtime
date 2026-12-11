<?php

declare(strict_types=1);

namespace App\Enums;

use Datomatic\LaravelEnumHelper\LaravelEnumHelper;

enum AttendanceDurationMode: string
{
    use LaravelEnumHelper;

    case FullDay = 'full_day';
    case HalfDayBeforeBreak = 'half_day_before_break';
    case HalfDayAfterBreak = 'half_day_after_break';
    case Manual = 'manual';
}
