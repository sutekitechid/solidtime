<?php

declare(strict_types=1);

namespace App\Service;

use App\Models\Attendance;
use Illuminate\Support\Collection;

/**
 * In-memory lookup of attendance markers for exports, built from the
 * attendance collection that was already filtered for the report
 * (organization, date range and members). Building the map eagerly keeps
 * exports at O(1) per row without any extra query, and markers from other
 * organizations can never leak into an export.
 */
class AttendanceLookup
{
    /**
     * @var array<string, string>
     */
    private array $statusByMemberAndDate = [];

    /**
     * @param  Collection<int, Attendance>  $attendances
     */
    public function __construct(Collection $attendances)
    {
        foreach ($attendances as $attendance) {
            $key = $attendance->member_id.'|'.$attendance->date->format('Y-m-d');
            $this->statusByMemberAndDate[$key] = $attendance->status->value;
        }
    }

    public function statusFor(string $memberId, string $date): ?string
    {
        return $this->statusByMemberAndDate[$memberId.'|'.$date] ?? null;
    }
}
