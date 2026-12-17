import { describe, expect, it } from 'vitest';
import { ATTENDANCE_ALLOWED_TARGETS, canUpdateAttendanceForRole } from './attendancePermissions';
import { STOP_TIMER_ALLOWED_TARGETS, canStopTimeEntryForRole } from './permissions';

// The attendance hierarchy must stay in sync with the stop-timer hierarchy
// (App\Enums\Role::canStopTimer(), covered by permissions.test.ts on the
// frontend and tests/Unit/Enums/RoleTest.php on the backend).
const cases: Array<[string | null | undefined, string, boolean]> = [
    ['owner', 'owner', true],
    ['owner', 'admin', true],
    ['owner', 'manager', true],
    ['owner', 'employee', true],
    ['owner', 'placeholder', true],
    ['admin', 'admin', true],
    ['admin', 'manager', true],
    ['admin', 'employee', true],
    ['admin', 'placeholder', true],
    ['admin', 'owner', false],
    ['manager', 'manager', true],
    ['manager', 'employee', true],
    ['manager', 'placeholder', true],
    ['manager', 'admin', false],
    ['manager', 'owner', false],
    ['employee', 'employee', false],
    ['placeholder', 'employee', false],
    ['owner', 'employee', false],
    ['admin', 'employee', false],
    ['manager', 'employee', false],
    ['custom-role', 'employee', true],
    ['manager', 'custom-role', true],
    ['manager', '', true],
    [undefined, 'employee', true],
    [null, 'employee', true],
];

describe('attendance role hierarchy parity', () => {
    it('matches the stop-timer allowed targets', () => {
        expect(ATTENDANCE_ALLOWED_TARGETS).toEqual(STOP_TIMER_ALLOWED_TARGETS);
    });

    it.each(cases)('actor=%s target=%s updateAll=%s', (actor, target, hasUpdateAll) => {
        expect(canUpdateAttendanceForRole(actor, target, hasUpdateAll)).toBe(
            canStopTimeEntryForRole(actor, target, hasUpdateAll)
        );
    });
});
