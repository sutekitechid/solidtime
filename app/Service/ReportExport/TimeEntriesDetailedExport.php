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
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use LogicException;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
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
class TimeEntriesDetailedExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithStyles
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
    }

    /**
     * @return Collection<int, TimeEntry|Attendance>
     */
    public function collection(): Collection
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, TimeEntry> $timeEntries */
        $timeEntries = $this->builder->get();

        /** @var Collection<int, TimeEntry|Attendance> $merged */
        $merged = $timeEntries->toBase()->merge($this->attendances);

        return $merged
            ->sortByDesc(fn (TimeEntry|Attendance $model): Carbon => $model instanceof Attendance ? $model->start_time : $model->start)
            ->values();
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        if ($this->exportFormat === ExportFormat::XLSX) {
            return [
                'F' => 'yyyy-mm-dd',
                'H' => 'yyyy-mm-dd hh:mm:ss',
                'I' => 'yyyy-mm-dd hh:mm:ss',
                'K' => NumberFormat::FORMAT_NUMBER_00,
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                'K' => NumberFormat::FORMAT_NUMBER_00,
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
        return [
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
                $model->start->timezone($this->timezone)->format('Y-m-d'),
                $this->attendanceLabel($model),
                Date::dateTimeToExcel($model->start->timezone($this->timezone)),
                $model->end !== null ? Date::dateTimeToExcel($model->end->timezone($this->timezone)) : null,
                $duration !== null ? $this->localizationService->formatInterval($duration) : null,
                $duration?->totalHours,
                $model->billable ? 'Yes' : 'No',
                $model->type === TimeEntryType::Break ? 'Yes' : 'No',
                $model->tagsRelation->pluck('name')->implode(', '),
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                $model->description,
                $model->task?->name,
                $model->project?->name,
                $model->client?->name,
                $model->user->name,
                $model->start->timezone($this->timezone)->format('Y-m-d'),
                $this->attendanceLabel($model),
                $model->start->timezone($this->timezone)->format('Y-m-d H:i:s'),
                $model->end?->timezone($this->timezone)?->format('Y-m-d H:i:s'),
                $duration !== null ? $this->localizationService->formatInterval($duration) : null,
                $duration?->totalHours,
                $model->billable ? 'Yes' : 'No',
                $model->type === TimeEntryType::Break ? 'Yes' : 'No',
                $model->tagsRelation->pluck('name')->implode(', '),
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
        $reportRow = app(AttendanceService::class)->toReportRow($attendance, $this->timezone);
        $duration = CarbonInterval::seconds($reportRow['duration_seconds']);

        if ($this->exportFormat === ExportFormat::XLSX) {
            return [
                $reportRow['description'],
                null,
                null,
                null,
                $reportRow['user'],
                $reportRow['date'],
                $reportRow['attendance'],
                Date::dateTimeToExcel($reportRow['start']),
                Date::dateTimeToExcel($reportRow['end']),
                $this->localizationService->formatInterval($duration),
                $duration->totalHours,
                '',
                'No',
                '',
            ];
        } elseif ($this->exportFormat === ExportFormat::ODS) {
            return [
                $reportRow['description'],
                null,
                null,
                null,
                $reportRow['user'],
                $reportRow['date'],
                $reportRow['attendance'],
                $reportRow['start']->format('Y-m-d H:i:s'),
                $reportRow['end']->format('Y-m-d H:i:s'),
                $this->localizationService->formatInterval($duration),
                $duration->totalHours,
                '',
                'No',
                '',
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
        $status = app(AttendanceLookup::class)->statusFor($model->member_id, $model->start->timezone($this->timezone)->format('Y-m-d'));

        return $status !== null ? __('attendance.'.$status) : '';
    }
}
