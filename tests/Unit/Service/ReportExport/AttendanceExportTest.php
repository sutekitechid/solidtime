<?php

declare(strict_types=1);

namespace Tests\Unit\Service\ReportExport;

use App\Enums\AttendanceDurationMode;
use App\Enums\AttendanceStatus;
use App\Enums\ExportFormat;
use App\Models\Attendance;
use App\Models\TimeEntry;
use App\Service\AttendanceService;
use App\Service\LocalizationService;
use App\Service\ReportExport\TimeEntriesDetailedCsvExport;
use App\Service\ReportExport\TimeEntriesDetailedExport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCaseWithDatabase;

class AttendanceExportTest extends TestCaseWithDatabase
{
    public function test_csv_export_contains_attendance_column(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $date = Carbon::create(2026, 12, 1, 0, 0, 0, 'UTC');
        $timeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)
            ->startWithDuration($date->copy()->setTime(9, 0, 0), 3600)->create();
        Attendance::factory()->forMember($data->member)->create([
            'date' => $date->copy()->startOfDay(),
            'status' => AttendanceStatus::Sick,
            'start_time' => $date->copy()->setTime(8, 0, 0),
            'end_time' => $date->copy()->setTime(16, 0, 0),
            'duration_mode' => AttendanceDurationMode::FullDay,
        ]);
        Storage::fake(config('filesystems.private'));

        $attendances = app(AttendanceService::class)->getForReport(
            $data->organization,
            null,
            [],
            '2026-12-01',
            '2026-12-31'
        );
        $export = new TimeEntriesDetailedCsvExport(
            config('filesystems.private'),
            'exports',
            'test.csv',
            TimeEntry::query()->where('id', $timeEntry->getKey()),
            100,
            'UTC',
            $attendances
        );

        // Act
        $export->export();

        // Assert
        $csv = Storage::disk(config('filesystems.private'))->get('exports/test.csv');
        $this->assertIsString($csv);
        // Attendance columns are appended after the pre-existing columns
        $this->assertStringContainsString('Tags,Date,Attendance', $csv);
        $this->assertStringContainsString('Sick', $csv);
    }

    public function test_xlsx_export_contains_attendance_column(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $date = Carbon::create(2026, 12, 1, 0, 0, 0, 'UTC');
        $timeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)
            ->startWithDuration($date->copy()->setTime(9, 0, 0), 3600)->create();
        $secondTimeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)
            ->startWithDuration($date->copy()->setTime(10, 0, 0), 1800)->create();
        Attendance::factory()->forMember($data->member)->create([
            'date' => $date->copy()->startOfDay(),
            'status' => AttendanceStatus::Leave,
            'start_time' => $date->copy()->setTime(8, 0, 0),
            'end_time' => $date->copy()->setTime(12, 0, 0),
            'duration_mode' => AttendanceDurationMode::HalfDayBeforeBreak,
        ]);
        Storage::fake(config('filesystems.private'));

        $attendances = app(AttendanceService::class)->getForReport(
            $data->organization,
            null,
            [],
            '2026-12-01',
            '2026-12-31'
        );
        $export = new TimeEntriesDetailedExport(
            TimeEntry::query()
                ->whereIn('id', [$timeEntry->getKey(), $secondTimeEntry->getKey()])
                ->with(['task', 'client', 'project', 'user', 'tagsRelation'])
                ->orderBy('time_entries.start', 'desc')
                ->orderBy('time_entries.id'),
            ExportFormat::XLSX,
            'UTC',
            LocalizationService::forOrganization($data->organization),
            $attendances
        );

        // Act
        // The streamed export must eager load the relations it maps; with
        // lazy loading prevented, a builder that skips eager loads (such as
        // cursor()) would fail here instead of issuing per-row queries.
        Model::preventLazyLoading(true);
        try {
            $export->store('attendance.xlsx', config('filesystems.private'), ExportFormat::XLSX->getExportPackageType());
        } finally {
            Model::preventLazyLoading(false);
        }

        // Assert
        $path = Storage::disk(config('filesystems.private'))->path('attendance.xlsx');
        $this->assertFileExists($path);
        $spreadsheet = IOFactory::createReader('Xlsx')->load($path);
        $values = [];
        foreach ($spreadsheet->getActiveSheet()->toArray() as $row) {
            foreach ($row as $value) {
                if (is_scalar($value)) {
                    $values[] = (string) $value;
                }
            }
        }
        $this->assertContains('Leave', $values);
        $this->assertContains('Date', $values);
        $this->assertContains('Attendance', $values);
    }

    public function test_csv_export_contains_attendance_row_without_time_entry(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $date = Carbon::create(2026, 12, 1, 0, 0, 0, 'UTC');
        Attendance::factory()->forMember($data->member)->create([
            'date' => $date->copy()->startOfDay(),
            'status' => AttendanceStatus::Sick,
            'start_time' => $date->copy()->setTime(8, 0, 0),
            'end_time' => $date->copy()->setTime(17, 0, 0),
            'duration_mode' => AttendanceDurationMode::FullDay,
        ]);
        Storage::fake(config('filesystems.private'));

        $attendances = app(AttendanceService::class)->getForReport(
            $data->organization,
            null,
            [],
            '2026-12-01',
            '2026-12-31'
        );
        $export = new TimeEntriesDetailedCsvExport(
            config('filesystems.private'),
            'exports',
            'test.csv',
            TimeEntry::query()->where('id', '00000000-0000-0000-0000-000000000000'),
            100,
            'UTC',
            $attendances
        );

        // Act
        $export->export();

        // Assert
        $csv = Storage::disk(config('filesystems.private'))->get('exports/test.csv');
        $this->assertIsString($csv);
        $this->assertStringContainsString('Sick', $csv);
        $this->assertStringContainsString($data->member->user->name, $csv);
    }

    public function test_xlsx_export_contains_attendance_row_without_time_entry(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $date = Carbon::create(2026, 12, 1, 0, 0, 0, 'UTC');
        Attendance::factory()->forMember($data->member)->create([
            'date' => $date->copy()->startOfDay(),
            'status' => AttendanceStatus::Sick,
            'start_time' => $date->copy()->setTime(8, 0, 0),
            'end_time' => $date->copy()->setTime(17, 0, 0),
            'duration_mode' => AttendanceDurationMode::FullDay,
        ]);
        Storage::fake(config('filesystems.private'));

        $attendances = app(AttendanceService::class)->getForReport(
            $data->organization,
            null,
            [],
            '2026-12-01',
            '2026-12-31'
        );
        $export = new TimeEntriesDetailedExport(
            TimeEntry::query()->where('id', '00000000-0000-0000-0000-000000000000'),
            ExportFormat::XLSX,
            'UTC',
            LocalizationService::forOrganization($data->organization),
            $attendances
        );

        // Act
        $export->store('attendance.xlsx', config('filesystems.private'), ExportFormat::XLSX->getExportPackageType());

        // Assert
        $spreadsheet = IOFactory::createReader('Xlsx')->load(Storage::disk(config('filesystems.private'))->path('attendance.xlsx'));
        $values = [];
        foreach ($spreadsheet->getActiveSheet()->toArray() as $row) {
            foreach ($row as $value) {
                if (is_scalar($value)) {
                    $values[] = (string) $value;
                }
            }
        }
        $this->assertContains('Sick', $values);
        $this->assertContains($data->member->user->name, $values);
    }
}
