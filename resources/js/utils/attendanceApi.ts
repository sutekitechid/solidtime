import axios from 'axios';
import type { Attendance } from './attendance';

export async function fetchAttendances(params: {
    organization: string;
    member_id?: string;
    member_ids?: string[];
    start?: string;
    end?: string;
}): Promise<{ data: Attendance[]; meta: { total: number } }> {
    const response = await axios.get(`/api/v1/organizations/${params.organization}/attendances`, {
        params: {
            member_id: params.member_id,
            member_ids: params.member_ids,
            start: params.start,
            end: params.end,
        },
    });
    return response.data;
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
