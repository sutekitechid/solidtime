import { describe, expect, it } from 'vitest';
import type { Attendance } from '@/utils/attendance';
import { isTimeWithinAttendance } from './useTodayAttendance';

const attendance = {
    id: 'attendance-1',
    member_id: 'member-1',
    user_id: 'user-1',
    date: '2026-12-11',
    status: 'permission',
    start_time: '2026-12-11T01:00:00.000000Z',
    end_time: '2026-12-11T05:00:00.000000Z',
    duration: 4 * 3600,
    duration_mode: 'half_day_before_break',
    note: null,
} as Attendance;

describe('isTimeWithinAttendance', () => {
    it('returns true for a time inside the attendance period', () => {
        expect(isTimeWithinAttendance(attendance, '2026-12-11T03:00:00Z')).toBe(true);
    });

    it('returns true on the period boundaries', () => {
        expect(isTimeWithinAttendance(attendance, '2026-12-11T01:00:00Z')).toBe(true);
        expect(isTimeWithinAttendance(attendance, '2026-12-11T05:00:00Z')).toBe(true);
    });

    it('returns false before the attendance period', () => {
        expect(isTimeWithinAttendance(attendance, '2026-12-11T00:59:59Z')).toBe(false);
    });

    it('returns false after the attendance period', () => {
        expect(isTimeWithinAttendance(attendance, '2026-12-11T06:00:00Z')).toBe(false);
    });
});
