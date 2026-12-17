<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\AttendanceDurationMode;
use App\Enums\Role;
use App\Http\Requests\V1\Attendance\AttendanceIndexRequest;
use App\Http\Requests\V1\Attendance\AttendanceStoreRequest;
use App\Http\Resources\V1\Attendance\AttendanceCollection;
use App\Http\Resources\V1\Attendance\AttendanceResource;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Organization;
use App\Service\AttendanceService;
use App\Service\TimezoneService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?Attendance $attendance = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($attendance !== null && $attendance->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Attendance does not belong to organization');
        }
    }

    /**
     * List attendance markers in the organization
     *
     * @throws AuthorizationException
     *
     * @operationId getAttendances
     */
    public function index(Organization $organization, AttendanceIndexRequest $request): JsonResource
    {
        $member = $this->member($organization);
        /** @var Member|null $memberFilter */
        $memberFilter = $request->has('member_id') ? Member::query()->whereBelongsTo($organization, 'organization')->findOrFail($request->validated('member_id')) : null;

        $canViewAll = $this->hasPermission($organization, 'attendances:view:all');
        if ($memberFilter !== null && $memberFilter->getKey() === $member->getKey()) {
            $this->checkPermission($organization, 'attendances:view:own');
        } elseif ($canViewAll) {
            $this->checkPermission($organization, 'attendances:view:all');
        } else {
            // Members without view:all can only list their own markers
            $this->checkPermission($organization, 'attendances:view:own');
            $memberFilter = $member;
        }

        $query = Attendance::query()
            ->whereBelongsTo($organization, 'organization')
            ->with(['member'])
            ->orderBy('date', 'desc')
            ->orderBy('id');

        if ($memberFilter !== null) {
            $query->where('member_id', $memberFilter->getKey());
        }
        $memberIds = $request->getMemberIds();
        if ($memberIds !== []) {
            $query->whereIn('member_id', $memberIds);
        }
        if ($request->getStartDate() !== null) {
            $query->where('date', '>=', $request->getStartDate());
        }
        if ($request->getEndDate() !== null) {
            $query->where('date', '<=', $request->getEndDate());
        }

        return AttendanceCollection::make($query->paginate($request->getPerPage()));
    }

    /**
     * Create or update (upsert) an attendance marker for a member on a day
     *
     * @throws AuthorizationException
     *
     * @operationId upsertAttendance
     */
    public function store(Organization $organization, AttendanceStoreRequest $request, AttendanceService $attendanceService, TimezoneService $timezoneService): JsonResource|JsonResponse
    {
        $member = $this->member($organization);
        /** @var Member $targetMember */
        $targetMember = Member::query()->whereBelongsTo($organization, 'organization')->findOrFail($request->input('member_id'));

        if ($targetMember->getKey() === $member->getKey()) {
            $this->checkPermission($organization, 'attendances:update:own');
        } else {
            $this->checkPermission($organization, 'attendances:update:all');
            // Managers may only manage managers and employees, admins everyone
            // but owners. Mirrors the timer-stop hierarchy.
            if (! Role::canStopTimer($member->role, $targetMember->role)) {
                throw new AuthorizationException('You are not allowed to set the attendance of this member.');
            }
        }

        $mode = AttendanceDurationMode::from($request->input('duration_mode'));
        $timezone = $timezoneService->getTimezoneFromUser($targetMember->user);
        [$startTime, $endTime] = $attendanceService->resolveTimes(
            (string) $request->input('date'),
            $mode,
            $timezone,
            $request->input('start_time'),
            $request->input('end_time')
        );

        /** @var Attendance $attendance */
        $attendance = Attendance::query()->updateOrCreate(
            [
                'member_id' => $targetMember->getKey(),
                'date' => Carbon::parse($request->input('date'))->startOfDay(),
            ],
            [
                'organization_id' => $organization->getKey(),
                'status' => $request->input('status'),
                'start_time' => $startTime,
                'end_time' => $endTime,
                'duration_mode' => $mode,
                'note' => $request->input('note'),
            ]
        );

        return (new AttendanceResource($attendance->loadMissing('member')))->response()->setStatusCode(200);
    }

    /**
     * Delete an attendance marker
     *
     * @throws AuthorizationException
     *
     * @operationId deleteAttendance
     */
    public function destroy(Organization $organization, Attendance $attendance): JsonResponse
    {
        $member = $this->member($organization);
        if ($attendance->member_id === $member->getKey()) {
            $this->checkPermission($organization, 'attendances:update:own', $attendance);
        } else {
            $this->checkPermission($organization, 'attendances:update:all', $attendance);
            $target = $attendance->member;
            if ($target->organization_id !== $member->organization_id || ! Role::canStopTimer($member->role, $target->role)) {
                throw new AuthorizationException('You are not allowed to delete the attendance of this member.');
            }
        }

        $attendance->delete();

        return response()->json(null, 204);
    }
}
