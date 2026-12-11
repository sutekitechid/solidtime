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
    public const array HEADER = [
        'Description',
        'Task',
        'Project',
        'Client',
        'User',
        'Date',
        'Attendance',
        'Start',
        'End',
        'Duration',
        'Duration (decimal)',
        'Billable',
        'Break',
        'Tags',
    ];

    protected const string CARBON_FORMAT = 'Y-m-d H:i:s';

    private string $timezone;

    /**
     * @var Collection<int, Attendance>
     */
    private Collection $attendances;

    /**
     * @param  Builder<TimeEntry>  $builder
     * @param  Collection<int, Attendance>  $attendances
     */
    public function __construct(string $disk, string $folderPath, string $filename, Builder $builder, int $chunk, string $timezone, ?Collection $attendances = null)
    {
        parent::__construct($disk, $folderPath, $filename, $builder, $chunk);

        $this->timezone = $timezone;
        $this->attendances = $attendances ?? new Collection;
    }

    /**
     * @param  TimeEntry  $model
     */
    public function mapRow(Model $model): array
    {
        $interval = app(IntervalService::class);
        $duration = $model->getDuration();

        return [
            'Description' => $model->description,
            'Task' => $model->task?->name,
            'Project' => $model->project?->name,
            'Client' => $model->client?->name,
            'User' => $model->user->name,
            'Date' => $model->start->timezone($this->timezone)->format('Y-m-d'),
            'Attendance' => $this->attendanceLabel($model),
            'Start' => $model->start->timezone($this->timezone),
            'End' => $model->end->timezone($this->timezone),
            'Duration' => $duration !== null ? $interval->format($model->getDuration()) : null,
            'Duration (decimal)' => $duration?->totalHours,
            'Billable' => $model->billable ? 'Yes' : 'No',
            'Break' => $model->type === TimeEntryType::Break ? 'Yes' : 'No',
            'Tags' => $model->tagsRelation->pluck('name')->implode(', '),
        ];
    }

    /**
     * @return array<int, array<string, string|float|Carbon|null>>
     */
    protected function extraRows(): array
    {
        $interval = app(IntervalService::class);
        $attendanceService = app(AttendanceService::class);
        $rows = [];

        foreach ($this->attendances as $attendance) {
            $reportRow = $attendanceService->toReportRow($attendance, $this->timezone);
            $duration = CarbonInterval::seconds($reportRow['duration_seconds']);

            $rows[] = [
                'Description' => $reportRow['description'],
                'Task' => null,
                'Project' => null,
                'Client' => null,
                'User' => $reportRow['user'],
                'Date' => $reportRow['date'],
                'Attendance' => $reportRow['attendance'],
                'Start' => $reportRow['start'],
                'End' => $reportRow['end'],
                'Duration' => $interval->format($duration),
                'Duration (decimal)' => $duration->totalHours,
                'Billable' => '',
                'Break' => 'No',
                'Tags' => '',
            ];
        }

        return $rows;
    }

    /**
     * @param  TimeEntry  $model
     */
    private function attendanceLabel($model): string
    {
        $status = app(AttendanceLookup::class)->statusFor($model->member_id, $model->start->timezone($this->timezone)->format('Y-m-d'));

        return $status !== null ? __('attendance.'.$status) : '';
    }
}
