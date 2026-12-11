import { useQuery, keepPreviousData } from '@tanstack/vue-query';
import { fetchAttendances } from '@/utils/attendanceApi';
import { getCurrentOrganizationId } from '@/utils/useUser';
import { computed, type Ref, type ComputedRef, unref } from 'vue';
import type { Attendance } from '@/utils/attendance';

export type AttendancesReportFilter = {
    member_id?: string;
    member_ids?: string[];
    start?: string;
    end?: string;
};

export function useAttendancesReportQuery(
    filterParams: Ref<AttendancesReportFilter> | ComputedRef<AttendancesReportFilter>
) {
    return useQuery<{ data: Attendance[]; meta: { total: number } }>({
        queryKey: computed(() => [
            'attendances',
            'detailed-report',
            getCurrentOrganizationId(),
            unref(filterParams),
        ]),
        enabled: computed(() => !!getCurrentOrganizationId()),
        queryFn: () => {
            const params = unref(filterParams);

            return fetchAttendances({
                organization: getCurrentOrganizationId() || '',
                member_id: params.member_id,
                member_ids: params.member_ids,
                start: params.start,
                end: params.end,
            });
        },
        placeholderData: keepPreviousData,
        staleTime: 1000 * 30, // 30 seconds
    });
}
