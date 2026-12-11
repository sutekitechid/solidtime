<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AttendanceDurationMode;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = Carbon::parse($this->faker->dateTimeBetween('-1 year', 'now'))->startOfDay();
        $start = $date->copy()->setTime(8, 0, 0);
        $end = $date->copy()->setTime(17, 0, 0);

        return [
            'organization_id' => Organization::factory(),
            'member_id' => Member::factory(),
            'date' => $date,
            'status' => AttendanceStatus::Sick,
            'start_time' => $start,
            'end_time' => $end,
            'duration_mode' => AttendanceDurationMode::FullDay,
            'note' => null,
        ];
    }

    public function forMember(Member $member): static
    {
        return $this->state(fn (array $attributes): array => [
            'member_id' => $member->getKey(),
            'organization_id' => $member->organization_id,
        ]);
    }

    public function forOrganization(Organization $organization): static
    {
        return $this->state(fn (array $attributes): array => [
            'organization_id' => $organization->getKey(),
        ]);
    }

    public function status(AttendanceStatus $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status->value,
        ]);
    }
}
