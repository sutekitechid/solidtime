<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Attendance;

use App\Http\Requests\V1\BaseFormRequest;
use App\Models\Member;
use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;

/**
 * @property Organization $organization Organization from model binding
 */
class AttendanceIndexRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<string|ValidationRule|Closure>>
     */
    public function rules(): array
    {
        return [
            // Filter by member ID; without it, members with view:all get every member, others get only their own markers
            'member_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Filter by multiple member IDs
            'member_ids' => [
                'nullable',
                'array',
                'min:1',
            ],
            'member_ids.*' => [
                'string',
                ExistsEloquent::make(Member::class, null, function (Builder $builder): Builder {
                    /** @var Builder<Member> $builder */
                    return $builder->whereBelongsTo($this->organization, 'organization');
                })->uuid(),
            ],
            // Filter by marker date on or after the given date (Y-m-d)
            'start' => [
                'nullable',
                'string',
                'date_format:Y-m-d',
            ],
            // Filter by marker date on or before the given date (Y-m-d)
            'end' => [
                'nullable',
                'string',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $start = $this->input('start');
                    if (is_string($value) && is_string($start) && $value < $start) {
                        $fail('The end date must be on or after the start date.');
                    }
                },
            ],
            // Pagination: page number (default: 1)
            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
            // Pagination: number of markers per page (default: 500, max: 500)
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:500',
            ],
        ];
    }

    public function getStartDate(): ?string
    {
        $start = $this->validated('start');

        return is_string($start) ? Carbon::parse($start)->toDateString() : null;
    }

    public function getEndDate(): ?string
    {
        $end = $this->validated('end');

        return is_string($end) ? Carbon::parse($end)->toDateString() : null;
    }

    public function getPerPage(): int
    {
        return $this->has('per_page') ? (int) $this->validated('per_page', 500) : 500;
    }

    /**
     * @return array<int, string>
     */
    public function getMemberIds(): array
    {
        $memberIds = $this->validated('member_ids');

        return is_array($memberIds) ? array_values($memberIds) : [];
    }
}
