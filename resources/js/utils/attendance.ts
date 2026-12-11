export type AttendanceStatus = 'sick' | 'permission' | 'leave';

export type AttendanceDurationMode =
    'full_day' | 'half_day_before_break' | 'half_day_after_break' | 'manual';

export interface Attendance {
    id: string;
    member_id: string;
    user_id: string | null;
    date: string;
    status: AttendanceStatus;
    start_time: string;
    end_time: string;
    duration: number | null;
    duration_mode: AttendanceDurationMode;
    note: string | null;
}

export const ATTENDANCE_STATUS_LABELS: Record<AttendanceStatus, string> = {
    sick: 'Sick',
    permission: 'Permission',
    leave: 'Leave',
};

export const ATTENDANCE_DURATION_MODE_LABELS: Record<AttendanceDurationMode, string> = {
    full_day: 'Full day',
    half_day_before_break: 'Half day (before break)',
    half_day_after_break: 'Half day (after break)',
    manual: 'Manual',
};

export const ATTENDANCE_PRESETS: Record<
    Exclude<AttendanceDurationMode, 'manual'>,
    { start: string; end: string; label: string }
> = {
    full_day: { start: '08:00', end: '17:00', label: 'Full day (08:00 - 17:00, 8h)' },
    half_day_before_break: {
        start: '08:00',
        end: '12:00',
        label: 'Half day before break (08:00 - 12:00)',
    },
    half_day_after_break: {
        start: '13:00',
        end: '17:00',
        label: 'Half day after break (13:00 - 17:00)',
    },
};

/**
 * Duration that counts as working time. A full day (08:00 - 17:00) counts as
 * 8 hours because of the one hour break, all other modes count as-is.
 */
export function effectiveDurationSeconds(attendance: Attendance): number {
    if (attendance.duration_mode === 'full_day') {
        return 8 * 3600;
    }

    return attendance.duration ?? 0;
}
