<?php

declare(strict_types=1);

namespace App\Service\ReportExport;

use App\Enums\ExportFormat;
use App\Enums\TimeEntryType;
use App\Models\Attendance;
use App\Models\TimeEntry;
use App\Service\AttendanceLookup;
use App\Service\AttendanceService;
use App\Service\LocalizationService;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Iterator;
use LogicException;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromIterator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * @implements WithMapping<TimeEntry|Attendance>
 */
class TimeEntriesDetailedExport implements FromIterator, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    /**
     * @var Builder<TimeEntry>
     */
    private Builder $builder;

    private ExportFormat $exportFormat;

    private string $timezone;

    private LocalizationService $localizationService;

    /**
     * @var Collection<int, Attendance>
     */
    private Collection $attendances;

    private AttendanceLookup $attendanceLookup;

    private AttendanceService $attendanceService;

    /**
     * @param  Builder<TimeEntry>  $builder
     * @param  Collection<int, Attendance>  $attendances
     */
    public function __construct(Builder $builder, ExportFormat $exportFormat, string $timezone, LocalizationService $localizationService, ?Collection $attendances = null)
    {
        $this->builder = $builder;
        $this->exportFormat = $exportFormat;
        $this->timezone = $timezone;
        $this->localizationService = $localizationService;
        $this->attendances = $attendances ?? new Collection;
        $this->attendanceLookup = new AttendanceLookup($this->attendances);
        $this->attendanceService = app(AttendanceService::class);
    }

    /**
     * Stream time entries from the query (ordered by start desc) and merge
     * the attendance markers into the same descending order, instead of
     * loading every time entry into memory at once.
     *
     * lazy() fetches the query in chunks via get(), so the eager loads
     * configured on the builder apply per chunk. cursor() must not be used
     * here: it hydrates models one by one without eager loading relations.
     *
     * @return Iterator<TimeEntry|Attendance>
     */
    public function iterator(): Iterator
    {
        $attendances = $this->attendances
            ->sortByDesc(fn (Attendance $attendance) => $attendance->start_time)
            ->values()
            ->all();
        $attendanceIndex = 0;
        $attendanceCount = count($attendances);

        foreach ($this->builder->lazy(1000) as $timeEntry) {
            while ($attendanceIndex < $attendanceCount && $attendances[$attendanceIndex]->start_time >= $timeEntry->start) {
                yield $attendances[$attendanceIndex];
                $attendanceIndex++;
            }

            yield $timeEntry;
        }

        for (; $attendanceIndex < $attendanceCount; $attendanceIndex++) {
            yield $attendances[$attendanceIndex];
        }
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        if ($this->exportFormat === ExportFormat::XLSX) {
            return [
                'F' => 'yyyy-mm-dd hh:mm:ss',
                'G' => 'yyyy-mm-dd hh:mm:ss',
                'I' => NumberFormat::FORMAT_NUMBER_00,
                'M' => 'yyyy-mm-dd',
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                'I' => NumberFormat::FORMAT_NUMBER_00,
            ];
        } else {
            throw new LogicException('Unsupported export format.');
        }

    }

    /**
     * @return array<int|string, array<string, array<string, bool>>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            // Style the first row as bold text.
            1 => ['font' => ['bold' => true]],
        ];
    }

    /**
     * @return string[]
     */
    public function headings(): array
    {
        // The attendance columns are appended at the end so the positions of
        // the pre-existing columns do not shift for consumers of this export.
        return [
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
    }

    /**
     * @param  TimeEntry|Attendance  $model
     * @return array<int, string|float|null>
     */
    public function map($model): array
    {
        if ($model instanceof Attendance) {
            return $this->mapAttendance($model);
        }

        $duration = $model->getDuration();

        if ($this->exportFormat === ExportFormat::XLSX) {
            return [
                $model->description,
                $model->task?->name,
                $model->project?->name,
                $model->client?->name,
                $model->user->name,
                Date::dateTimeToExcel($model->start->timezone($this->timezone)),
                $model->end !== null ? Date::dateTimeToExcel($model->end->timezone($this->timezone)) : null,
                $duration !== null ? $this->localizationService->formatInterval($duration) : null,
                $duration?->totalHours,
                $model->billable ? 'Yes' : 'No',
                $model->type === TimeEntryType::Break ? 'Yes' : 'No',
                $model->tagsRelation->pluck('name')->implode(', '),
                $model->start->timezone($this->timezone)->format('Y-m-d'),
                $this->attendanceLabel($model),
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                $model->description,
                $model->task?->name,
                $model->project?->name,
                $model->client?->name,
                $model->user->name,
                $model->start->timezone($this->timezone)->format('Y-m-d H:i:s'),
                $model->end?->timezone($this->timezone)?->format('Y-m-d H:i:s'),
                $duration !== null ? $this->localizationService->formatInterval($duration) : null,
                $duration?->totalHours,
                $model->billable ? 'Yes' : 'No',
                $model->type === TimeEntryType::Break ? 'Yes' : 'No',
                $model->tagsRelation->pluck('name')->implode(', '),
                $model->start->timezone($this->timezone)->format('Y-m-d'),
                $this->attendanceLabel($model),
            ];
        } else {
            throw new LogicException('Unsupported export format.');
        }
    }

    /**
     * @return array<int, string|float|null>
     */
    private function mapAttendance(Attendance $attendance): array
    {
        $reportRow = $this->attendanceService->toReportRow($attendance, $this->timezone);
        $duration = CarbonInterval::seconds($reportRow['duration_seconds']);

        if ($this->exportFormat === ExportFormat::XLSX) {
            return [
                $reportRow['description'],
                null,
                null,
                null,
                $reportRow['user'],
                Date::dateTimeToExcel($reportRow['start']),
                Date::dateTimeToExcel($reportRow['end']),
                $this->localizationService->formatInterval($duration),
                $duration->totalHours,
                '',
                'No',
                '',
                $reportRow['date'],
                $reportRow['attendance'],
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                $reportRow['description'],
                null,
                null,
                null,
                $reportRow['user'],
                $reportRow['start']->format('Y-m-d H:i:s'),
                $reportRow['end']->format('Y-m-d H:i:s'),
                $this->localizationService->formatInterval($duration),
                $duration->totalHours,
                '',
                'No',
                '',
                $reportRow['date'],
                $reportRow['attendance'],
            ];
        } else {
            throw new LogicException('Unsupported export format.');
        }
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
