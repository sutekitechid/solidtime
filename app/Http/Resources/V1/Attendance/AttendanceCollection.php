<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Attendance;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @property Collection<int, Attendance> $resource
 */
class AttendanceCollection extends ResourceCollection
{
    public $collects = AttendanceResource::class;
}
