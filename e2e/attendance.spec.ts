import { expect, test } from '../playwright/fixtures';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import type { Page } from '@playwright/test';

// Attendance markers are stored per member and day, so each test below marks
// a different day to stay independent of test execution order.
test.describe.configure({ timeout: 90000 });

function localDateKey(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

async function goToAttendancePage(page: Page) {
    await page.goto(PLAYWRIGHT_BASE_URL + '/attendance');
    await expect(page.getByTestId('attendance_view')).toBeVisible();
}

async function markAttendance(page: Page, status: string, date: string) {
    await page.getByRole('button', { name: 'Mark attendance' }).click();
    await page.getByLabel('Date', { exact: true }).fill(date);
    await page.getByLabel('Status').click();
    await page.getByRole('option', { name: status, exact: true }).click();
    await Promise.all([
        page.waitForResponse(
            (response) =>
                response.url().includes('/attendances') &&
                response.request().method() === 'PUT' &&
                response.status() === 200
        ),
        page.getByRole('button', { name: 'Save', exact: true }).click(),
    ]);
}

test('owner can mark own attendance as sick and see it in the table', async ({ page }) => {
    const today = localDateKey(new Date());
    await goToAttendancePage(page);
    await markAttendance(page, 'Sick', today);

    const row = page.getByTestId('attendance_table').getByRole('row').filter({ hasText: 'Sick' });
    await expect(row).toBeVisible();
});

test('owner can mark half day before break', async ({ page }) => {
    const yesterday = localDateKey(new Date(Date.now() - 24 * 60 * 60 * 1000));
    await goToAttendancePage(page);
    await markAttendance(page, 'Permission', yesterday);

    await expect(
        page.getByTestId('attendance_table').getByText('Permission').first()
    ).toBeVisible();
});

test('employee can see own attendance page', async ({ employee }) => {
    await goToAttendancePage(employee.page);
    await expect(employee.page.getByTestId('attendance_table')).toBeVisible();
});
