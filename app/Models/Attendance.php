<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceDurationMode;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\CustomAuditable;
use App\Models\Concerns\HasUuids;
use Carbon\CarbonInterval;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Attendance marker for a member on a single day: sick, permission or leave.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $member_id
 * @property Carbon $date
 * @property AttendanceStatus $status
 * @property Carbon $start_time
 * @property Carbon $end_time
 * @property AttendanceDurationMode $duration_mode
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 * @property-read Member $member
 *
 * @method static AttendanceFactory factory()
 */
class Attendance extends Model implements AuditableContract
{
    use CustomAuditable;

    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'status' => AttendanceStatus::class,
        'duration_mode' => AttendanceDurationMode::class,
    ];

    public function getDuration(): CarbonInterval
    {
        return $this->start_time->diffAsCarbonInterval($this->end_time);
    }

    public function getMemberId(): string
    {
        return $this->member_id;
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
