<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Api\V1;

use App\Enums\AttendanceDurationMode;
use App\Enums\AttendanceStatus;
use App\Enums\Role;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\TimeEntry;
use App\Service\AttendanceService;
use Illuminate\Support\Carbon;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(AttendanceController::class)]
class AttendanceEndpointTest extends ApiEndpointTestAbstract
{
    private function upsertPayload(Member $member, string $date = '2026-12-01'): array
    {
        return [
            'member_id' => $member->getKey(),
            'date' => $date,
            'status' => AttendanceStatus::Sick->value,
            'duration_mode' => AttendanceDurationMode::FullDay->value,
        ];
    }

    public function test_member_can_set_own_attendance(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($data->member));

        // Assert
        $response->assertStatus(200);
        $this->assertDatabaseHas(Attendance::class, [
            'member_id' => $data->member->getKey(),
            'date' => '2026-12-01',
            'status' => AttendanceStatus::Sick->value,
        ]);
    }

    public function test_manager_can_set_attendance_of_employee(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $employee = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($employee));

        // Assert
        $response->assertStatus(200);
        $this->assertDatabaseHas(Attendance::class, [
            'member_id' => $employee->getKey(),
            'status' => AttendanceStatus::Sick->value,
        ]);
    }

    public function test_manager_cannot_set_attendance_of_admin(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $admin = Member::factory()->forOrganization($data->organization)->role(Role::Admin)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($admin));

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseMissing(Attendance::class, [
            'member_id' => $admin->getKey(),
        ]);
    }

    public function test_admin_cannot_set_attendance_of_owner(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Admin);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($data->ownerMember));

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseMissing(Attendance::class, [
            'member_id' => $data->ownerMember->getKey(),
        ]);
    }

    public function test_owner_can_set_attendance_of_any_member(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $employee = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($employee));

        // Assert
        $response->assertStatus(200);
        $this->assertDatabaseHas(Attendance::class, [
            'member_id' => $employee->getKey(),
        ]);
    }

    public function test_upsert_updates_existing_marker_for_same_day(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Attendance::factory()->forMember($data->member)->create([
            'date' => Carbon::parse('2026-12-01'),
            'status' => AttendanceStatus::Sick,
        ]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), [
            'member_id' => $data->member->getKey(),
            'date' => '2026-12-01',
            'status' => AttendanceStatus::Leave->value,
            'duration_mode' => AttendanceDurationMode::HalfDayBeforeBreak->value,
        ]);

        // Assert
        $response->assertStatus(200);
        $this->assertSame(1, Attendance::query()->where('member_id', $data->member->getKey())->count());
        $this->assertDatabaseHas(Attendance::class, [
            'member_id' => $data->member->getKey(),
            'status' => AttendanceStatus::Leave->value,
            'duration_mode' => AttendanceDurationMode::HalfDayBeforeBreak->value,
        ]);
    }

    public function test_full_day_preset_stores_eight_working_hours(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), $this->upsertPayload($data->member, '2026-12-01'));

        // Assert
        $response->assertStatus(200);
        /** @var Attendance $attendance */
        $attendance = Attendance::query()->where('member_id', $data->member->getKey())->firstOrFail();
        $this->assertSame(8 * 3600, app(AttendanceService::class)->effectiveSeconds($attendance));
    }

    public function test_manual_mode_requires_start_and_end(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), [
            'member_id' => $data->member->getKey(),
            'date' => '2026-12-01',
            'status' => AttendanceStatus::Permission->value,
            'duration_mode' => AttendanceDurationMode::Manual->value,
        ]);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_time', 'end_time']);
    }

    public function test_manual_mode_stores_requested_times(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), [
            'member_id' => $data->member->getKey(),
            'date' => '2026-12-01',
            'status' => AttendanceStatus::Permission->value,
            'duration_mode' => AttendanceDurationMode::Manual->value,
            'start_time' => '09:00',
            'end_time' => '11:30',
        ]);

        // Assert
        $response->assertStatus(200);
        /** @var Attendance $attendance */
        $attendance = Attendance::query()->where('member_id', $data->member->getKey())->firstOrFail();
        $this->assertSame(2.5 * 3600, (float) app(AttendanceService::class)->effectiveSeconds($attendance));
    }

    public function test_manual_end_before_start_is_rejected(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Passport::actingAs($data->user);

        // Act
        $response = $this->putJson(route('api.v1.attendances.store', [$data->organization->getKey()]), [
            'member_id' => $data->member->getKey(),
            'date' => '2026-12-01',
            'status' => AttendanceStatus::Permission->value,
            'duration_mode' => AttendanceDurationMode::Manual->value,
            'start_time' => '11:00',
            'end_time' => '09:00',
        ]);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_time']);
    }

    public function test_index_returns_own_attendance_only_for_employee(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        $other = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        Attendance::factory()->forMember($data->member)->create(['date' => Carbon::parse('2026-12-01')]);
        Attendance::factory()->forMember($other)->create(['date' => Carbon::parse('2026-12-01')]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]));

        // Assert
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('member_id')->all();
        $this->assertContains($data->member->getKey(), $ids);
        $this->assertNotContains($other->getKey(), $ids);
    }

    public function test_manager_can_list_all_attendance(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $other = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        Attendance::factory()->forMember($other)->create(['date' => Carbon::parse('2026-12-01')]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]));

        // Assert
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('member_id')->all();
        $this->assertContains($other->getKey(), $ids);
    }

    public function test_member_can_delete_own_attendance(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        $attendance = Attendance::factory()->forMember($data->member)->create();
        Passport::actingAs($data->user);

        // Act
        $response = $this->deleteJson(route('api.v1.attendances.destroy', [$data->organization->getKey(), $attendance->getKey()]));

        // Assert
        $response->assertStatus(204);
        $this->assertDatabaseMissing(Attendance::class, ['id' => $attendance->getKey()]);
    }

    public function test_index_includes_boundary_dates_and_validates_date_params(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        foreach (['2026-11-30', '2026-12-01', '2026-12-15', '2026-12-31', '2027-01-01'] as $date) {
            Attendance::factory()->forMember($data->member)->create(['date' => Carbon::parse($date)]);
        }
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]).'?start=2026-12-01&end=2026-12-31');

        // Assert
        $response->assertStatus(200);
        $dates = collect($response->json('data'))->pluck('date')->all();
        $this->assertEqualsCanonicalizing(['2026-12-01', '2026-12-15', '2026-12-31'], $dates);

        // Datetime values and invalid ranges are rejected instead of being compared as timestamps
        $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]).'?start=2026-12-01T09:49:00+07:00')->assertStatus(422);
        $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]).'?start=not-a-date')->assertStatus(422);
        $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]).'?start=2026-12-31&end=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end']);
    }

    public function test_manager_can_delete_employee_attendance_but_not_admin_attendance(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Manager);
        $employee = Member::factory()->forOrganization($data->organization)->role(Role::Employee)->create();
        $admin = Member::factory()->forOrganization($data->organization)->role(Role::Admin)->create();
        $employeeAttendance = Attendance::factory()->forMember($employee)->create();
        $adminAttendance = Attendance::factory()->forMember($admin)->create();
        Passport::actingAs($data->user);

        // Act & Assert
        $this->deleteJson(route('api.v1.attendances.destroy', [$data->organization->getKey(), $employeeAttendance->getKey()]))->assertStatus(204);
        $this->assertDatabaseMissing(Attendance::class, ['id' => $employeeAttendance->getKey()]);

        $this->deleteJson(route('api.v1.attendances.destroy', [$data->organization->getKey(), $adminAttendance->getKey()]))->assertForbidden();
        $this->assertDatabaseHas(Attendance::class, ['id' => $adminAttendance->getKey()]);
    }

    public function test_attendance_of_another_organization_is_not_listed_or_deletable(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Owner);
        $otherData = $this->createUserWithRole(Role::Owner);
        $ownAttendance = Attendance::factory()->forMember($data->member)->create();
        $otherAttendance = Attendance::factory()->forMember($otherData->member)->create();
        Passport::actingAs($data->user);

        // Assert: listing is scoped to the organization in the route
        $response = $this->getJson(route('api.v1.attendances.index', [$data->organization->getKey()]));
        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($ownAttendance->getKey(), $ids);
        $this->assertNotContains($otherAttendance->getKey(), $ids);

        // Assert: deleting via another organization's route is forbidden
        $this->deleteJson(route('api.v1.attendances.destroy', [$data->organization->getKey(), $otherAttendance->getKey()]))->assertForbidden();
        $this->assertDatabaseHas(Attendance::class, ['id' => $otherAttendance->getKey()]);
    }

    public function test_time_entry_on_attendance_day_still_works(): void
    {
        // Arrange
        $data = $this->createUserWithRole(Role::Employee);
        Attendance::factory()->forMember($data->member)->create(['date' => Carbon::parse('2026-12-01')]);
        Passport::actingAs($data->user);

        // Act
        $response = $this->postJson(route('api.v1.time-entries.store', [$data->organization->getKey()]), [
            'member_id' => $data->member->getKey(),
            'start' => '2026-12-01T09:00:00Z',
            'end' => '2026-12-01T10:00:00Z',
            'billable' => false,
        ]);

        // Assert
        $response->assertStatus(201);
        $this->assertDatabaseHas(TimeEntry::class, [
            'member_id' => $data->member->getKey(),
        ]);
    }
}
