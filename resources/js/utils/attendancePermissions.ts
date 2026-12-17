import dayjs from 'dayjs';
import { usePage } from '@inertiajs/vue3';

const page = usePage<{
    auth: {
        permissions: string[];
    };
}>();

function currentUserHasPermission(permission: string) {
    return Array.isArray(page.props.auth.permissions)
        ? page.props.auth.permissions.includes(permission)
        : false;
}

export function canViewAllAttendances() {
    return currentUserHasPermission('attendances:view:all');
}

export function canUpdateAllAttendances() {
    return currentUserHasPermission('attendances:update:all');
}

export function canManageOwnAttendance() {
    return currentUserHasPermission('attendances:update:own');
}

/**
 * Role hierarchy mirror of App\Enums\Role::canStopTimer() — the backend uses
 * the same hierarchy for setting attendance — used for deciding whether a
 * manager/admin may set another member's attendance. Parity with
 * STOP_TIMER_ALLOWED_TARGETS / canStopTimeEntryForRole is covered by
 * attendancePermissions.test.ts.
 */
export const ATTENDANCE_ALLOWED_TARGETS: Record<string, string[]> = {
    owner: ['owner', 'admin', 'manager', 'employee', 'placeholder'],
    admin: ['admin', 'manager', 'employee', 'placeholder'],
    manager: ['manager', 'employee', 'placeholder'],
};

export function canUpdateAttendanceForRole(
    actorRole: string | null | undefined,
    targetRole: string,
    hasUpdateAll: boolean
): boolean {
    if (!actorRole || !hasUpdateAll) {
        return false;
    }
    return ATTENDANCE_ALLOWED_TARGETS[actorRole]?.includes(targetRole) ?? false;
}

export function formatDateKey(date: string | Date): string {
    return dayjs(date).format('YYYY-MM-DD');
}

export const ATTENDANCE_STATUS_OPTIONS = [
    { value: 'sick', label: 'Sick' },
    { value: 'permission', label: 'Permission' },
    { value: 'leave', label: 'Leave' },
] as const;

export const ATTENDANCE_DURATION_OPTIONS = [
    { value: 'full_day', label: 'Full day' },
    { value: 'half_day_before_break', label: 'Half day (before break)' },
    { value: 'half_day_after_break', label: 'Half day (after break)' },
    { value: 'manual', label: 'Manual' },
] as const;
