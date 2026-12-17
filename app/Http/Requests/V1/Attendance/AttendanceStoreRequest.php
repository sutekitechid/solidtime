<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Attendance;

use App\Enums\AttendanceDurationMode;
use App\Enums\AttendanceStatus;
use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Member;
use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class AttendanceStoreRequest extends BaseFormRequest
{
    /**
     * @return array<string, array<string|Closure|ValidationRule|\Illuminate\Contracts\Validation\Rule>>
     */
    public function rules(): array
    {
        return [
            // ID of the organization member the marker belongs to
            'member_id' => [
                'required',
                'string',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Date of the marker in the member's timezone (Y-m-d)
            'date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'status' => [
                'required',
                Rule::enum(AttendanceStatus::class),
            ],
            'duration_mode' => [
                'required',
                Rule::enum(AttendanceDurationMode::class),
            ],
            // Manual mode only: wall-clock times in the member's timezone
            'start_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:duration_mode,'.AttendanceDurationMode::Manual->value,
            ],
            'end_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:duration_mode,'.AttendanceDurationMode::Manual->value,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $this->input('start_time') === null) {
                        return;
                    }
                    if ($value <= $this->input('start_time')) {
                        $fail('The end time must be after the start time.');
                    }
                },
            ],
            'note' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }
}
