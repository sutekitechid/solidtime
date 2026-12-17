<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Attendance;

use App\Http\Resources\V1\BaseResource;
use App\Models\Attendance;
use Illuminate\Http\Request;

/**
 * @property Attendance $resource
 */
class AttendanceResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null>
     */
    public function toArray(Request $request): array
    {
        return [
            /** ID of attendance marker */
            'id' => $this->resource->id,
            /** ID of the member */
            'member_id' => $this->resource->member_id,
            /** ID of the user */
            'user_id' => $this->resource->member->user_id,
            /** Date of the marker (Y-m-d) */
            'date' => $this->formatDate($this->resource->date),
            /** Status: sick, permission or leave */
            'status' => $this->resource->status->value,
            /** Start time (UTC ISO 8601) */
            'start_time' => $this->formatDateTime($this->resource->start_time),
            /** End time (UTC ISO 8601) */
            'end_time' => $this->formatDateTime($this->resource->end_time),
            /** Effective duration in seconds (a full day counts as 8 working hours, as in reports) */
            'duration' => $this->resource->getEffectiveDurationSeconds(),
            /** How the times were chosen */
            'duration_mode' => $this->resource->duration_mode->value,
            /** Optional note */
            'note' => $this->resource->note,
        ];
    }
}
