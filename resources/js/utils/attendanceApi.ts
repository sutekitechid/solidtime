import axios from 'axios';
import type { Attendance } from './attendance';

export type AttendanceListResponse = {
    data: Attendance[];
    meta: { total: number; current_page: number; last_page: number; per_page: number };
};

export async function fetchAttendances(params: {
    organization: string;
    member_id?: string;
    member_ids?: string[];
    start?: string;
    end?: string;
    per_page?: number;
}): Promise<AttendanceListResponse> {
    const perPage = params.per_page ?? 500;
    const collected: Attendance[] = [];
    let page = 1;
    let lastPage = 1;
    let total = 0;

    // The endpoint is paginated; follow last_page so results are never
    // silently truncated when more than per_page markers match.
    do {
        const response = await axios.get(
            `/api/v1/organizations/${params.organization}/attendances`,
            {
                params: {
                    member_id: params.member_id,
                    member_ids: params.member_ids,
                    start: params.start,
                    end: params.end,
                    page,
                    per_page: perPage,
                },
            }
        );
        const body = response.data as AttendanceListResponse;
        collected.push(...(body.data ?? []));
        total = body.meta?.total ?? collected.length;
        lastPage = body.meta?.last_page ?? page;
        page++;
    } while (page <= lastPage);

    return {
        data: collected,
        meta: { total, current_page: 1, last_page: lastPage, per_page: perPage },
    };
}

export async function upsertAttendance(params: {
    organization: string;
    member_id: string;
    date: string;
    status: Attendance['status'];
    duration_mode: Attendance['duration_mode'];
    start_time?: string;
    end_time?: string;
    note?: string;
}): Promise<{ data: Attendance }> {
    const response = await axios.put(`/api/v1/organizations/${params.organization}/attendances`, {
        member_id: params.member_id,
        date: params.date,
        status: params.status,
        duration_mode: params.duration_mode,
        start_time: params.start_time,
        end_time: params.end_time,
        note: params.note,
    });
    return response.data;
}

export async function deleteAttendance(organization: string, attendanceId: string): Promise<void> {
    await axios.delete(`/api/v1/organizations/${organization}/attendances/${attendanceId}`);
}
