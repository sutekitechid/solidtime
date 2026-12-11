<?php

declare(strict_types=1);

namespace App\Service;

use App\Enums\AttendanceDurationMode;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Organization;
use Carbon\CarbonTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class AttendanceService
{
    /**
     * Preset wall-clock times (in the member's timezone) for the fixed duration modes.
     * Full day covers 08:00-17:00 (9 calendar hours, counted as 8 working hours).
     */
    private const array PRESETS = [
        AttendanceDurationMode::FullDay->value => ['08:00', '17:00'],
        AttendanceDurationMode::HalfDayBeforeBreak->value => ['08:00', '12:00'],
        AttendanceDurationMode::HalfDayAfterBreak->value => ['13:00', '17:00'],
    ];

    /**
     * @return array{0: string, 1: string}|null
     */
    public static function presetTimes(AttendanceDurationMode $mode): ?array
    {
        return self::PRESETS[$mode->value] ?? null;
    }

    /**
     * Resolve the stored UTC start/end for an attendance on the given local date.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveTimes(string $date, AttendanceDurationMode $mode, CarbonTimeZone $timezone, ?string $manualStart = null, ?string $manualEnd = null): array
    {
        if ($mode === AttendanceDurationMode::Manual) {
            if ($manualStart === null || $manualEnd === null) {
                throw new \InvalidArgumentException('Manual duration mode requires start_time and end_time.');
            }

            return [
                $this->toUtc($date, $manualStart, $timezone),
                $this->toUtc($date, $manualEnd, $timezone),
            ];
        }

        [$startClock, $endClock] = self::presetTimes($mode);

        return [
            $this->toUtc($date, $startClock, $timezone),
            $this->toUtc($date, $endClock, $timezone),
        ];
    }

    private function toUtc(string $date, string $clock, CarbonTimeZone $timezone): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $date.' '.$clock, $timezone)->utc();
    }

    /**
     * Duration that counts as working time. Full day 08:00-17:00 is counted as
     * 8 hours (one hour break), manual and half days are counted as-is.
     */
    public function effectiveSeconds(Attendance $attendance): int
    {
        $seconds = (int) $attendance->getDuration()->totalSeconds;
        if ($attendance->duration_mode === AttendanceDurationMode::FullDay) {
            return 8 * 3600;
        }

        return $seconds;
    }

    /**
     * Attendance markers for the detailed report and exports, filtered the same way as time entries.
     *
     * @param  array<int, string>  $memberIds
     * @return Collection<int, Attendance>
     */
    public function getForReport(Organization $organization, ?Member $memberFilter, array $memberIds, string $startDate, string $endDate): Collection
    {
        $query = Attendance::query()
            ->where('organization_id', $organization->getKey())
            ->with(['member.user'])
            ->orderBy('date', 'desc')
            ->orderBy('id');

        if ($memberFilter !== null) {
            $query->where('member_id', $memberFilter->getKey());
        }
        if ($memberIds !== []) {
            $query->whereIn('member_id', $memberIds);
        }
        $query->where('date', '>=', $startDate);
        $query->where('date', '<=', $endDate);

        return $query->get();
    }

    /**
     * Raw report values for a single attendance marker.
     *
     * @return array{
     *     description: string,
     *     user: string,
     *     date: string,
     *     attendance: string,
     *     start: Carbon,
     *     end: Carbon,
     *     duration_seconds: int,
     * }
     */
    public function toReportRow(Attendance $attendance, string $timezone): array
    {
        $status = $attendance->status->value;

        return [
            'description' => __('attendance.'.$status),
            'user' => $attendance->member->user->name,
            'date' => $attendance->date->format('Y-m-d'),
            'attendance' => __('attendance.'.$status),
            'start' => $attendance->start_time->timezone($timezone),
            'end' => $attendance->end_time->timezone($timezone),
            'duration_seconds' => $this->effectiveSeconds($attendance),
        ];
    }
}
