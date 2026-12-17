<?php

declare(strict_types=1);

namespace App\Service\ReportExport;

use App\Enums\TimeEntryType;
use App\Models\Attendance;
use App\Models\TimeEntry;
use App\Service\AttendanceLookup;
use App\Service\AttendanceService;
use App\Service\IntervalService;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @extends CsvExport<TimeEntry>
 */
class TimeEntriesDetailedCsvExport extends CsvExport
{
    // The attendance columns are appended at the end so the positions of the
    // pre-existing columns do not shift for consumers of this export.
    public const array HEADER = [
        'Description',
        'Task',
        'Project',
        'Client',
        'User',
        'Start',
        'End',
        'Duration',
        'Duration (decimal)',
        'Billable',
        'Break',
        'Tags',
        'Date',
        'Attendance',
    ];

    protected const string CARBON_FORMAT = 'Y-m-d H:i:s';

    private string $timezone;

    /**
     * @var Collection<int, Attendance>
     */
    private Collection $attendances;

    private AttendanceLookup $attendanceLookup;

    private IntervalService $intervalService;

    private AttendanceService $attendanceService;

    /**
     * @param  Builder<TimeEntry>  $builder
     * @param  Collection<int, Attendance>  $attendances
     */
    public function __construct(string $disk, string $folderPath, string $filename, Builder $builder, int $chunk, string $timezone, ?Collection $attendances = null)
    {
        parent::__construct($disk, $folderPath, $filename, $builder, $chunk);

        $this->timezone = $timezone;
        $this->attendances = $attendances ?? new Collection;
        $this->attendanceLookup = new AttendanceLookup($this->attendances);
        $this->intervalService = app(IntervalService::class);
        $this->attendanceService = app(AttendanceService::class);
    }

    /**
     * @param  TimeEntry  $model
     */
    protected function rowSortValue(Model $model): ?Carbon
    {
        return $model->start;
    }

    /**
     * @param  array<string, string|float|Carbon|null>  $row
     */
    protected function extraRowSortValue(array $row): ?Carbon
    {
        $start = $row['Start'] ?? null;

        return $start instanceof Carbon ? $start : null;
    }

    /**
     * @param  TimeEntry  $model
     */
    public function mapRow(Model $model): array
    {
        $duration = $model->getDuration();

        return [
            'Description' => $model->description,
            'Task' => $model->task?->name,
            'Project' => $model->project?->name,
            'Client' => $model->client?->name,
            'User' => $model->user->name,
            'Start' => $model->start->timezone($this->timezone),
            'End' => $model->end?->timezone($this->timezone),
            'Duration' => $duration !== null ? $this->intervalService->format($model->getDuration()) : null,
            'Duration (decimal)' => $duration?->totalHours,
            'Billable' => $model->billable ? 'Yes' : 'No',
            'Break' => $model->type === TimeEntryType::Break ? 'Yes' : 'No',
            'Tags' => $model->tagsRelation->pluck('name')->implode(', '),
            'Date' => $model->start->timezone($this->timezone)->format('Y-m-d'),
            'Attendance' => $this->attendanceLabel($model),
        ];
    }

    /**
     * @return array<int, array<string, string|float|Carbon|null>>
     */
    protected function extraRows(): array
    {
        $rows = [];

        foreach ($this->attendances as $attendance) {
            $reportRow = $this->attendanceService->toReportRow($attendance, $this->timezone);
            $duration = CarbonInterval::seconds($reportRow['duration_seconds']);

            $rows[] = [
                'Description' => $reportRow['description'],
                'Task' => null,
                'Project' => null,
                'Client' => null,
                'User' => $reportRow['user'],
                'Start' => $reportRow['start'],
                'End' => $reportRow['end'],
                'Duration' => $this->intervalService->format($duration),
                'Duration (decimal)' => $duration->totalHours,
                'Billable' => '',
                'Break' => 'No',
                'Tags' => '',
                'Date' => $reportRow['date'],
                'Attendance' => $reportRow['attendance'],
            ];
        }

        return $rows;
    }

    /**
     * @param  TimeEntry  $model
     */
    private function attendanceLabel($model): string
    {
        $status = $this->attendanceLookup->statusFor($model->member_id, $model->start->timezone($this->timezone)->format('Y-m-d'));

        return $status !== null ? __('attendance.'.$status) : '';
    }
}
