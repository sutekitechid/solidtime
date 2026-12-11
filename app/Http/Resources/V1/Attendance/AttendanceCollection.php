<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Attendance;

use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @property \Illuminate\Database\Eloquent\Collection<int, \App\Models\Attendance> $resource
 */
class AttendanceCollection extends ResourceCollection
{
    public $collects = AttendanceResource::class;
}
