import { ref } from 'vue';
import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import { getCurrentOrganizationId, getCurrentMembershipId } from '@/utils/useUser';
import { fetchAttendances } from '@/utils/attendanceApi';
import type { Attendance } from '@/utils/attendance';

dayjs.extend(utc);

/**
 * Whether the given time (UTC ISO 8601) falls inside the attendance period.
 */
export function isTimeWithinAttendance(attendance: Attendance, time: string): boolean {
    const moment = dayjs.utc(time);

    return (
        !moment.isBefore(dayjs.utc(attendance.start_time)) &&
        !moment.isAfter(dayjs.utc(attendance.end_time))
    );
}

/**
 * Attendance marker for the current member's today (if any). Used to warn
 * before starting a timer on a day marked as sick / permission / leave.
 */
export function useTodayAttendance() {
    const todayAttendance = ref<Attendance | null>(null);
    const isLoading = ref(false);

    async function load() {
        const organizationId = getCurrentOrganizationId();
        const memberId = getCurrentMembershipId();
        if (!organizationId || !memberId) {
            todayAttendance.value = null;
            return;
        }
        isLoading.value = true;
        try {
            const today = dayjs().format('YYYY-MM-DD');
            const result = await fetchAttendances({
                organization: organizationId,
                member_id: memberId,
                start: today,
                end: today,
            });
            todayAttendance.value = result.data[0] ?? null;
        } catch {
            todayAttendance.value = null;
        } finally {
            isLoading.value = false;
        }
    }

    return { todayAttendance, isLoading, load };
}
